<?php

use App\Enums\Dj\LibrarySource;
use App\Enums\Dj\SongTagCategory;
use App\Enums\Dj\SongTagSource;
use App\Enums\TenantModule;
use App\Jobs\Dj\ImportLibrary;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\Library;
use App\Models\Dj\LibraryImport;
use App\Models\Dj\LibraryTag;
use App\Models\Dj\LibraryTrack;
use App\Models\Dj\SongTag;
use App\Models\Dj\SongTagAssignment;
use App\Models\Dj\SongTagName;
use App\Services\Authorisation\Enums\DjPermission;
use App\Services\Dj\Import\RekordboxXml;
use App\Services\Dj\Matching\CanonicalAssigner;
use App\Services\Dj\Matching\CanonicalMerger;
use App\Services\Dj\Matching\CanonicalRematcher;
use App\Services\Dj\Tags\RekordboxTagger;
use App\Services\Dj\Tags\SongTagger;
use App\Services\Dj\Tags\SongTagList;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Traits\BuildsRekordboxDatabasesTrait;

uses(BuildsRekordboxDatabasesTrait::class);

beforeEach(function () {
    Storage::fake(config('dj.imports.disk'));
    $this->user = $this->createUserWithPermissions([DjPermission::ViewLibrary, DjPermission::ManageLibrary]);
    $this->actingAs($this->user);
    $this->library = Library::factory()->source(LibrarySource::RekordboxXml)->create();
    $this->tagger = app(SongTagger::class);

    $this->tag = fn (string $name, SongTagCategory $category = SongTagCategory::Genre): SongTag => SongTag::query()->where('category', $category)->where('name', $name)->sole();

    /** The song's tags as "name: source" */
    $this->tagsOf = fn (CanonicalTrack $song): array => $this->tagger->tagsFor($song->fresh())
        ->map(fn (SongTagAssignment $row) => "{$row->tag->name}: {$row->source->value}")
        ->all();

    /** Imports an XML export of these titles, each with its genre and comments, into the library */
    $this->import = function (array $tracks): LibraryImport {
        $path = 'dj-imports/'.uniqid().'.xml';
        $rows = [];

        foreach ($tracks as $title => [$genre, $comments]) {
            $rows[] = ['TrackID' => (string) crc32($title), 'Name' => $title, 'Artist' => 'Bicep', 'Genre' => $genre, 'Comments' => $comments];
        }

        Storage::disk(config('dj.imports.disk'))->put($path, (string) file_get_contents($this->makeRekordboxXml($rows)));
        $import = LibraryImport::factory()->for($this->library)->create(['source' => LibrarySource::RekordboxXml, 'file_path' => $path]);
        ImportLibrary::dispatchSync($import);

        return $import->fresh();
    };

    $this->song = fn (string $title): CanonicalTrack => CanonicalTrack::query()->where('title', $title)->sole();

    /** A song with a track in the library, as if imported, but not tagged */
    $this->track = fn (?string $genre, ?CanonicalTrack $song = null): LibraryTrack => LibraryTrack::factory()->for($this->library)->create([
        'genre' => $genre,
        'canonical_track_id' => ($song ?? CanonicalTrack::factory()->create())->id,
    ]);

    $this->nameRow = fn (string $name): ?array => collect($this->get(route('admin.dj.song-tags.index'))->inertiaProps('names'))->firstWhere('name', $name);
});

test('My Tags are read from a comment', function (?string $comments, array $names) {
    expect(array_values(RekordboxXml::myTags($comments)))->toBe($names);
})->with([
    'none' => [null, []],
    'no tags' => ['Great / tune', []],
    'several' => ['/* Mid Set / Peak Time */', ['Mid Set', 'Peak Time']],
    'after other text' => ["https://example.com/a/b\n /* Local Files / Beach Club / Local Files */", ['Local Files', 'Beach Club']],
    'a slash in a name' => ['/* R/B / House - Vocals */', ['R/B', 'House - Vocals']],
    'an empty list' => ['/*  */', []],
]);

test('an XML import tags songs from their My Tags and genres, however they are spelt', function () {
    $import = ($this->import)([
        'Glue' => ['Afrohouse', '/* Mid Set / Peak Time / hip hop club */'],
        'Apricots' => ['', ''],
    ]);

    expect($import->counts['tags'])->toBe(3)
        ->and(($this->tagsOf)(($this->song)('Glue')))->toBe(['Afro House: rekordbox', 'Mid Set: rekordbox', 'Peak Time: rekordbox', 'Hip-Hop Club: rekordbox'])
        ->and(($this->tagsOf)(($this->song)('Apricots')))->toBe([]);
});

test('a master.db import tags songs too', function () {
    $data = $this->sampleRekordboxLibrary();
    $data['tags'][1]['Name'] = 'Peak time';
    $path = 'dj-imports/library.db';
    Storage::disk(config('dj.imports.disk'))->put($path, (string) file_get_contents($this->makeRekordboxDatabase($data)));
    $library = Library::factory()->source(LibrarySource::RekordboxDb)->create();

    ImportLibrary::dispatchSync(LibraryImport::factory()->for($library)->create(['file_path' => $path]));

    expect(($this->tagsOf)(($this->song)('Marea')))->toBe(['House: rekordbox', 'Peak Time: rekordbox']);
});

test('a re-import replaces only Rekordbox tags', function () {
    ($this->import)(['Glue' => ['House', '/* Chill / Dark */']]);
    $song = ($this->song)('Glue');
    $this->tagger->add($song, ($this->tag)('Techno'), SongTagSource::Manual);
    $this->tagger->add($song, ($this->tag)('5', SongTagCategory::Energy), SongTagSource::Ai);
    $this->tagger->removeByHand($song, ($this->tag)('Dark', SongTagCategory::Mood));

    ($this->import)(['Glue' => ['Disco', '/* Dark */']]);

    // Dark was taken off by hand, so it stays off
    expect(($this->tagsOf)($song))->toBe(['Techno: manual', 'Disco: rekordbox', '5: ai']);
});

test('a song has the tags of every track still in a library', function () {
    $song = CanonicalTrack::factory()->create();
    ($this->track)('House', $song);
    $disco = ($this->track)('Disco', $song);
    $disco->update(['library_id' => Library::factory()->create()->id]);
    ($this->track)('Techno', $song)->update(['missing_since' => now()]);

    app(RekordboxTagger::class)->sync([$song->id]);
    expect(($this->tagsOf)($song))->toBe(['House: rekordbox', 'Disco: rekordbox']);

    // A track the next import leaves out no longer counts
    ($this->import)(['Glue' => ['Pop', '']]);
    expect(($this->tagsOf)($song))->toBe(['Disco: rekordbox']);

    // Nor do those of a deleted library
    $this->delete(route('admin.dj.libraries.destroy', $disco->library_id))->assertSessionHasNoErrors();
    expect(($this->tagsOf)($song))->toBe([]);
});

test('names can mean several tags or be ignored, and those are used by imports', function () {
    SongTagName::factory()->meaning(($this->tag)('House'), ($this->tag)('Vocal', SongTagCategory::General))->create(['name' => 'House - Vocals']);
    // A tag with the ignored name doesn't matter
    SongTag::factory()->create(['name' => 'Other']);

    ($this->import)(['Glue' => ['Other', '/* house / house - vocals / Local Files / Next Gig To Play */']]);

    expect(($this->tagsOf)(($this->song)('Glue')))->toBe(['House: rekordbox', 'Vocal: rekordbox']);
});

test('energy levels only come from names pointed at them, and the highest wins', function () {
    SongTagName::factory()->meaning(($this->tag)('2', SongTagCategory::Energy))->create(['name' => 'Low']);
    SongTagName::factory()->meaning(($this->tag)('4', SongTagCategory::Energy))->create(['name' => 'High']);

    ($this->import)(['Glue' => ['5', '/* High / Low */'], 'Apricots' => ['5', '']]);

    expect(($this->tagsOf)(($this->song)('Glue')))->toBe(['4: rekordbox'])
        ->and(($this->tagsOf)(($this->song)('Apricots')))->toBe([]);
});

test('a hidden tag stays on songs that have it, but is not given to others until shown again', function () {
    $house = ($this->tag)('House');
    ($this->import)(['Glue' => ['House', '']]);
    $this->patch(route('admin.dj.song-tags.update', $house), ['is_hidden' => true])->assertSessionHasNoErrors();

    ($this->import)(['Glue' => ['House', ''], 'Apricots' => ['House', '']]);

    expect(($this->tagsOf)(($this->song)('Glue')))->toBe(['House: rekordbox'])
        ->and(($this->tagsOf)(($this->song)('Apricots')))->toBe([]);

    $this->patch(route('admin.dj.song-tags.update', $house), ['is_hidden' => false])->assertSessionHasNoErrors();

    expect(($this->tagsOf)(($this->song)('Apricots')))->toBe(['House: rekordbox']);
});

test('splitting or reassigning a track works out both songs\' Rekordbox tags again', function (Closure $move) {
    $song = CanonicalTrack::factory()->create();
    ($this->track)('House', $song);
    $track = ($this->track)('Disco', $song);
    app(RekordboxTagger::class)->syncAll();
    $this->tagger->add($song, ($this->tag)('Pop'), SongTagSource::Manual);

    $new = $move($track, new Collection([$track]));

    expect(($this->tagsOf)($song))->toBe(['House: rekordbox', 'Pop: manual'])
        ->and(($this->tagsOf)($new))->toBe(['Disco: rekordbox']);
})->with([
    'split' => [fn (LibraryTrack $track) => app(CanonicalMerger::class)->splitTrack($track)],
    'reassigned' => [fn (LibraryTrack $track, Collection $tracks) => app(CanonicalAssigner::class)->assignTracks($tracks, CanonicalTrack::factory()->create())],
]);

test('a track linked to a song by a re-match gives it its tags', function () {
    $track = ($this->track)('House');
    $track->update(['canonical_track_id' => null]);

    app(CanonicalRematcher::class)->run();

    expect(($this->tagsOf)($track->fresh()->canonicalTrack))->toBe(['House: rekordbox']);
});

test('names are listed with their songs and what they mean', function () {
    $song = CanonicalTrack::factory()->create();
    ($this->track)('Blues', $song);
    ($this->track)('blues', $song);
    ($this->track)('Blues');
    ($this->track)('Afrohouse');
    ($this->track)('Other');
    // Not in the latest import, and a My Tag on nothing
    ($this->track)('Grime')->update(['missing_since' => now()]);
    LibraryTag::factory()->for($this->library)->create(['name' => 'Piano']);

    $this->get(route('admin.dj.song-tags.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('names', 3)
        ->where('names.0', ['key' => 'blues', 'name' => 'Blues', 'status' => 'unmatched', 'songs_count' => 2, 'is_saved' => false, 'tag_ids' => []])
        ->where('names.1', ['key' => 'afrohouse', 'name' => 'Afrohouse', 'status' => 'matched', 'songs_count' => 1, 'is_saved' => false, 'tag_ids' => [($this->tag)('Afro House')->id]])
        ->where('names.2.status', 'ignored')
        ->where('names.2.is_saved', true));
});

test('a name can be pointed at tags, ignored, or put back, and its songs follow', function () {
    $song = ($this->track)('RnB')->canonicalTrack;
    $names = route('admin.dj.song-tags.names.update');

    $this->put($names, ['name' => 'RnB', 'song_tag_ids' => [($this->tag)('R&B')->id, ($this->tag)('Pop')->id]])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'Saved, and 1 song updated.');
    expect(($this->tagsOf)($song))->toBe(['R&B: rekordbox', 'Pop: rekordbox']);

    $this->put($names, ['name' => 'rnb', 'is_ignored' => true])->assertSessionHasNoErrors();
    expect(($this->tagsOf)($song))->toBe([])
        ->and(SongTagName::query()->where('match_key', 'rnb')->sole()->tags)->toBeEmpty()
        ->and(($this->nameRow)('RnB')['status'])->toBe('ignored');

    $this->delete(route('admin.dj.song-tags.names.destroy'), ['name' => 'RnB'])->assertSessionHasNoErrors();
    expect(($this->nameRow)('RnB')['status'])->toBe('unmatched');
});

test('a new tag can be made for a name', function () {
    $song = ($this->track)('BLUES')->canonicalTrack;

    $this->put(route('admin.dj.song-tags.names.update'), ['name' => 'BLUES', 'new_tag' => ['category' => 'genre', 'name' => 'Blues']])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', __('dj.song_tags.flash.added'));

    expect(($this->tagsOf)($song))->toBe(['Blues: rekordbox']);
});

test('what a name means must be one valid choice', function (Closure $data, string $error) {
    $this->put(route('admin.dj.song-tags.names.update'), $data->call($this))->assertSessionHasErrors($error);

    expect(SongTagName::query()->where('is_ignored', false)->exists())->toBeFalse();
})->with([
    'nothing chosen' => [fn () => ['name' => 'RnB'], 'song_tag_ids'],
    'no tags' => [fn () => ['name' => 'RnB', 'song_tag_ids' => []], 'song_tag_ids'],
    'an unknown tag' => [fn () => ['name' => 'RnB', 'song_tag_ids' => [0]], 'song_tag_ids.0'],
    'two choices' => [fn () => ['name' => 'RnB', 'song_tag_ids' => [($this->tag)('R&B')->id], 'is_ignored' => true], 'song_tag_ids'],
    'a new tag that exists' => [fn () => ['name' => 'RnB', 'new_tag' => ['category' => 'genre', 'name' => 'r&b']], 'new_tag.name'],
    'a new energy level' => [fn () => ['name' => 'RnB', 'new_tag' => ['category' => 'energy', 'name' => '6']], 'new_tag.category'],
    'no letters or numbers' => [fn () => ['name' => '!!', 'is_ignored' => true], 'name'],
]);

test('names keep meaning a tag that is renamed or merged away', function () {
    $song = ($this->track)('Dance')->canonicalTrack;
    app(RekordboxTagger::class)->syncAll();
    $list = app(SongTagList::class);
    $dance = ($this->tag)('Dance');

    $list->rename($dance, 'Club Classics');
    app(RekordboxTagger::class)->syncAll();
    expect(($this->tagsOf)($song))->toBe(['Club Classics: rekordbox']);

    $list->merge($dance, ($this->tag)('House'));
    app(RekordboxTagger::class)->syncAll();
    expect(($this->tagsOf)($song))->toBe(['House: rekordbox'])
        ->and(($this->nameRow)('Dance')['tag_ids'])->toBe([($this->tag)('House')->id]);
});

test('adding a tag, or renaming one, gives it to songs with that name, even one ignored before', function () {
    $other = ($this->track)('Other')->canonicalTrack;
    $blues = ($this->track)('Blues')->canonicalTrack;

    $this->post(route('admin.dj.song-tags.store'), ['category' => 'general', 'name' => 'Other'])->assertSessionHasNoErrors();
    $this->patch(route('admin.dj.song-tags.update', ($this->tag)('Reggae')), ['name' => 'Blues'])->assertSessionHasNoErrors();

    expect(($this->tagsOf)($other))->toBe(['Other: rekordbox'])
        ->and(($this->tagsOf)($blues))->toBe(['Blues: rekordbox']);
});

test('the command tags songs from libraries already imported, reading XML comments again', function () {
    $xml = ($this->track)('House');
    $xml->update(['comments' => 'Nice /* Peak Time / Local Files */']);
    // A master.db has its own My Tags, so its comments aren't read
    $db = ($this->track)('Disco');
    $db->update(['comments' => '/* Peak Time */', 'library_id' => Library::factory()->source(LibrarySource::RekordboxDb)->create()->id]);

    foreach (range(1, 2) as $_) {
        $this->artisan('dj:tag-from-rekordbox', ['--tenant' => tenant()->getTenantKey()])->assertSuccessful();

        expect($xml->tags()->pluck('name')->all())->toEqualCanonicalizing(['Peak Time', 'Local Files'])
            ->and(($this->tagsOf)($xml->canonicalTrack))->toBe(['House: rekordbox', 'Peak Time: rekordbox'])
            ->and(($this->tagsOf)($db->canonicalTrack))->toBe(['Disco: rekordbox']);
    }
});

test('users who can only view the library see names but cannot change them', function () {
    ($this->track)('RnB');
    $this->actingAs($this->createUserWithPermissions([DjPermission::ViewLibrary]));

    $this->get(route('admin.dj.song-tags.index'))->assertInertia(fn (Assert $page) => $page->has('names', 1)->where('canManage', false));
    $this->put(route('admin.dj.song-tags.names.update'), ['name' => 'RnB', 'is_ignored' => true])->assertForbidden();
    $this->delete(route('admin.dj.song-tags.names.destroy'), ['name' => 'Other'])->assertForbidden();
});

test('names are not found without the DJ module', function () {
    tenant()->update(['modules' => [TenantModule::Cms]]);

    $this->put(route('admin.dj.song-tags.names.update'), ['name' => 'RnB', 'is_ignored' => true])->assertNotFound();
});
