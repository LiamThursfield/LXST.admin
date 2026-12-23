<?php

use App\Enums\Dj\SongTagCategory;
use App\Enums\Dj\SongTagSource;
use App\Enums\TenantModule;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\Library;
use App\Models\Dj\LibraryPlaylist;
use App\Models\Dj\LibraryTrack;
use App\Models\Dj\SongTag;
use App\Models\Dj\SongTagAssignment;
use App\Services\Authorisation\Enums\DjPermission;
use App\Services\Dj\Import\LibraryImporter;
use App\Services\Dj\Import\RekordboxDatabase;
use App\Services\Dj\Tags\RekordboxTagger;
use App\Services\Dj\Tags\SongTagger;
use App\Services\Dj\Tags\SongTagList;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Traits\BuildsRekordboxDatabasesTrait;

uses(BuildsRekordboxDatabasesTrait::class);

beforeEach(function () {
    $this->actingAs($this->createUserWithPermissions([DjPermission::ViewLibrary, DjPermission::ManageLibrary]));
    $this->library = Library::factory()->create();
    $this->tagger = app(SongTagger::class);

    $this->tag = fn (string $name, SongTagCategory $category = SongTagCategory::Genre): SongTag => SongTag::query()->where('category', $category)->where('name', $name)->sole();
    $this->tagsOf = fn (CanonicalTrack $song): array => $this->tagger->tagsFor($song->fresh())
        ->map(fn (SongTagAssignment $row) => "{$row->tag->name}: {$row->source->value}")
        ->all();
    $this->track = fn (?string $genre = null): LibraryTrack => LibraryTrack::factory()->for($this->library)->create([
        'genre' => $genre,
        'canonical_track_id' => CanonicalTrack::factory()->create()->id,
    ]);
    $this->link = fn (LibraryPlaylist $playlist, SongTag ...$tags) => $this->put(
        route('admin.dj.playlists.tags.update', $playlist),
        ['song_tag_ids' => array_map(fn (SongTag $tag) => $tag->id, $tags)],
    );
});

test('linking a playlist gives its songs the tags, and unlinking takes them off', function () {
    [$in, $alsoHouse, $out] = [($this->track)(), ($this->track)('House'), ($this->track)()];
    $playlist = LibraryPlaylist::factory()->for($this->library)->withTracks($in, $alsoHouse, $in)->create();

    ($this->link)($playlist, ($this->tag)('House'), ($this->tag)('Chill', SongTagCategory::Mood))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'Saved, and 2 songs updated.');

    expect(($this->tagsOf)($in->canonicalTrack))->toBe(['House: rekordbox', 'Chill: rekordbox'])
        ->and(($this->tagsOf)($out->canonicalTrack))->toBe([]);

    ($this->link)($playlist)->assertSessionHasNoErrors();

    // One is still House by its genre
    expect(($this->tagsOf)($in->canonicalTrack))->toBe([])
        ->and(($this->tagsOf)($alsoHouse->canonicalTrack))->toBe(['House: rekordbox']);
});

test('a playlist tags nothing until it is linked, even one named after a tag', function () {
    $track = ($this->track)();
    LibraryPlaylist::factory()->for($this->library)->withTracks($track)->create(['name' => 'House']);

    app(RekordboxTagger::class)->syncAll();

    expect(($this->tagsOf)($track->canonicalTrack))->toBe([]);
});

test('playlists never change what was done by hand', function () {
    $track = ($this->track)();
    $song = $track->canonicalTrack;
    $this->tagger->add($song, ($this->tag)('2', SongTagCategory::Energy), SongTagSource::Manual);
    $playlist = LibraryPlaylist::factory()->for($this->library)->withTracks($track)->create();
    $tags = [($this->tag)('House'), ($this->tag)('5', SongTagCategory::Energy)];

    ($this->link)($playlist, ...$tags);
    expect(($this->tagsOf)($song))->toBe(['House: rekordbox', '2: manual']);

    // Stays off, even once unlinked and linked again
    $this->tagger->removeByHand($song, $tags[0]);
    ($this->link)($playlist);
    ($this->link)($playlist, ...$tags);
    expect(($this->tagsOf)($song))->toBe(['2: manual']);
});

test('a re-import works out linked playlists\' tags again', function () {
    $import = fn (array $playlists, array $trackIds) => app(LibraryImporter::class)->import($this->library, new RekordboxDatabase($this->makeRekordboxDatabase([
        ...$this->sampleRekordboxLibrary(),
        'playlists' => $playlists,
        'playlist_tracks' => array_map(fn (string $id) => ['ID' => $id, 'PlaylistID' => '1', 'ContentID' => $id, 'TrackNo' => 1], $trackIds),
    ])), 500);
    $playlist = [['ID' => '1', 'Seq' => 1, 'Name' => 'Party', 'Attribute' => 0, 'ParentID' => 'root']];
    $import($playlist, ['101']);
    ($this->link)($this->library->playlists()->sole(), ($this->tag)('Techno'));

    [$marea, $glue] = array_map(fn (string $title) => CanonicalTrack::query()->where('title', $title)->sole(), ['Marea', 'Glue']);
    $isTechno = fn (CanonicalTrack $song): bool => in_array('Techno: rekordbox', ($this->tagsOf)($song), true);
    expect([$isTechno($marea), $isTechno($glue)])->toBe([true, false]);

    // Swapped, then the playlist deleted
    $import($playlist, ['102']);
    expect([$isTechno($marea), $isTechno($glue)])->toBe([false, true]);

    $import([], []);
    expect([$isTechno($marea), $isTechno($glue)])->toBe([false, false]);
});

test('links follow a tag merged into another, and wait for a hidden one to be shown', function () {
    $list = app(SongTagList::class);
    $track = ($this->track)();
    $playlist = LibraryPlaylist::factory()->for($this->library)->withTracks($track)->linkedTo(($this->tag)('House'), ($this->tag)('Techno'))->create();
    $list->setHidden(($this->tag)('Techno'), true);
    app(RekordboxTagger::class)->syncAll();
    expect(($this->tagsOf)($track->canonicalTrack))->toBe(['House: rekordbox']);

    $list->merge(($this->tag)('House'), ($this->tag)('Afro House'));
    $list->setHidden(($this->tag)('Techno'), false);

    expect(collect(($this->tagsOf)($track->canonicalTrack))->sort()->values()->all())->toBe(['Afro House: rekordbox', 'Techno: rekordbox'])
        ->and($playlist->songTags()->pluck('name')->sort()->values()->all())->toBe(['Afro House', 'Techno']);
});

test('playlists are listed with their tags, and a song page says which gave it a tag', function () {
    $track = ($this->track)('Techno');
    $playlist = LibraryPlaylist::factory()->for($this->library)->inFolders('Gigs')->withTracks($track, $track)->create(['name' => 'Bangers']);
    ($this->link)($playlist, ($this->tag)('House'));

    $this->get(route('admin.dj.song-tags.index'))->assertInertia(fn (Assert $page) => $page->where('playlists', [[
        'id' => $playlist->id,
        'name' => 'Bangers',
        'folders' => ['Gigs'],
        'library' => $this->library->name,
        'songs_count' => 1,
        'songs_url' => route('admin.dj.songs.index', ['filter' => ['playlist' => $playlist->id]]),
        'tag_ids' => [($this->tag)('House')->id],
    ]]));

    $tags = collect($this->get(route('admin.dj.songs.show', $track->canonicalTrack))->inertiaProps('tagCategories'))->flatMap(fn (array $category) => $category['tags']);
    expect($tags->pluck('playlists', 'name')->all())->toBe(['House' => ['Bangers'], 'Techno' => []]);
});

test('the tags to link are validated, so leaving them out unlinks nothing', function (array $data, string $error) {
    $playlist = LibraryPlaylist::factory()->linkedTo(($this->tag)('House'))->create();

    $this->put(route('admin.dj.playlists.tags.update', $playlist), $data)->assertSessionHasErrors($error);

    expect($playlist->songTags()->count())->toBe(1);
})->with([
    'left out' => [[], 'song_tag_ids'],
    'not a list' => [['song_tag_ids' => 'House'], 'song_tag_ids'],
    'a tag there isn\'t' => [['song_tag_ids' => [0]], 'song_tag_ids.0'],
]);

test('linking needs the manage permission and the DJ module', function () {
    $playlist = LibraryPlaylist::factory()->create();
    $this->actingAs($this->createUserWithPermissions([DjPermission::ViewLibrary]));

    ($this->link)($playlist, ($this->tag)('House'))->assertForbidden();
    tenant()->update(['modules' => [TenantModule::Cms]]);
    ($this->link)($playlist, ($this->tag)('House'))->assertNotFound();
});
