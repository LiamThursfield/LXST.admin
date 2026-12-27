<?php

use App\Enums\Api\ApiTokenAbility;
use App\Enums\Api\ContentScope;
use App\Enums\Dj\SongTagCategory;
use App\Enums\Dj\SongTagSource;
use App\Enums\TenantModule;
use App\Mcp\Servers\TenantDjServer;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\LibraryPlaylist;
use App\Models\Dj\LibraryTrack;
use App\Models\Dj\SongTag;
use App\Models\Dj\SongTagAssignment;
use App\Models\McpAuditLog;
use App\Services\Authorisation\Enums\DjPermission;
use App\Services\Authorisation\Enums\SettingsPermission;
use App\Services\Cms\Api\ContentVersion;
use App\Services\Dj\Tags\SongTagger;

require_once __DIR__.'/helpers.php';

beforeEach(function () {
    $this->user = mcpUser($this);
    $this->token = mcpToken($this->user, [ApiTokenAbility::McpDjTags, ApiTokenAbility::McpDjMatching]);
    $this->tagger = app(SongTagger::class);

    $this->tool = fn (string $tool, array $arguments = []): array => mcpCall($this, $this->token, $tool, $arguments, 'api.mcp.dj');
    $this->tag = fn (string $name, SongTagCategory $category = SongTagCategory::Genre): SongTag => SongTag::query()->where('category', $category)->where('name', $name)->sole();
    $this->tagsOf = fn (CanonicalTrack $song): array => $this->tagger->tagsFor($song->fresh())
        ->map(fn (SongTagAssignment $row) => "{$row->tag->name}: {$row->source->value}")
        ->all();

    /** A song in a library, with nothing tagged */
    $this->song = function (array $song = [], array $track = []): CanonicalTrack {
        $song = CanonicalTrack::factory()->create($song);
        LibraryTrack::factory()->create([...$track, 'canonical_track_id' => $song->id]);

        return $song;
    };
});

test('tagging has its own ability, and a viewer only gets the list tools', function () {
    $viewer = $this->createUserWithPermissions([SettingsPermission::ManageApiTokens, DjPermission::ViewLibrary]);

    expect(mcpToolNames($this, mcpToken($this->user, [ApiTokenAbility::McpDjTags]), 'api.mcp.dj'))
        ->toBe(['list_song_tags', 'list_songs_to_tag', 'remove_song_tags', 'tag_songs'])
        ->and(mcpToolNames($this, mcpToken($viewer, [ApiTokenAbility::McpDjTags]), 'api.mcp.dj'))
        ->toBe(['list_song_tags', 'list_songs_to_tag'])
        ->and(mcpToolNames($this, mcpToken($this->user, [ApiTokenAbility::McpDjMatching]), 'api.mcp.dj'))
        ->not->toContain('tag_songs');
});

test('the tagging tools need the DJ module', function () {
    tenant()->update(['modules' => [TenantModule::Cms]]);

    expect(mcpToolNames($this, $this->token, 'api.mcp.dj'))->toBe([]);
});

test('every DJ tool is listed on the first page', function () {
    $tools = (new ReflectionClass(TenantDjServer::class))->getDefaultProperties()['tools'];
    $response = mcpRequest($this, mcpToken($this->user, ApiTokenAbility::mcp()), 'tools/list', server: 'api.mcp.dj')->assertOk();

    expect($response->json('result.tools'))->toHaveCount(count($tools))
        ->and($response->json('result.nextCursor'))->toBeNull();
});

test('the list of tags leaves out hidden ones', function () {
    ($this->tag)('Reggae')->update(['is_hidden' => true]);

    $categories = collect(($this->tool)('list_song_tags')['structuredContent']['categories'])->pluck('tags', 'category');

    expect($categories->keys()->all())->toBe(['genre', 'mood', 'moment', 'setting', 'general', 'energy'])
        ->and($categories['genre'])->toContain('Afro House')->not->toContain('Reggae')
        ->and($categories['energy'])->toBe([1, 2, 3, 4, 5]);
});

test('songs missing a category are listed with what helps to tag them', function () {
    $song = ($this->song)(['title' => 'Glue', 'bpm' => 130, 'key' => '8A'], ['genre' => 'Breaks', 'year' => 2019]);
    $second = LibraryTrack::factory()->create(['canonical_track_id' => $song->id, 'genre' => 'Breaks', 'year' => 2017]);
    LibraryPlaylist::factory()->inFolders('Gigs')->withTracks($song->libraryTracks()->firstOrFail(), $second)->create(['name' => 'Festival']);
    LibraryPlaylist::factory()->withTracks($second)->create(['name' => 'Closers']);
    LibraryTrack::factory()->missing()->create(['canonical_track_id' => $song->id, 'genre' => 'Gone', 'year' => 1999]);
    $this->tagger->add($song, ($this->tag)('House'), SongTagSource::Manual);
    $this->tagger->add($song, ($this->tag)('4', SongTagCategory::Energy), SongTagSource::Rekordbox);

    // Tagged in every category but general, which is optional
    $done = ($this->song)();
    foreach (['genre' => 'House', 'mood' => 'Chill', 'moment' => 'Closing', 'setting' => 'Club', 'energy' => '2'] as $category => $name) {
        $this->tagger->add($done, ($this->tag)($name, SongTagCategory::from($category)), SongTagSource::Ai);
    }

    // No longer in any library
    CanonicalTrack::factory()->create();

    $result = ($this->tool)('list_songs_to_tag')['structuredContent'];

    expect($result['total'])->toBe(1)
        ->and($result['next_cursor'])->toBeNull()
        ->and($result['songs'][0])->toBe([
            'id' => $song->id,
            'title' => 'Glue',
            'artist' => $song->artist?->name,
            'year' => 2017,
            'rekordbox_genres' => ['Breaks'],
            'playlists' => ['Festival', 'Closers'],
            'bpm' => 130,
            'key' => '8A',
            'energy' => 4,
            'tags' => ['genre' => ['House']],
        ])
        ->and(array_column(($this->tool)('list_songs_to_tag', ['categories' => ['general']])['structuredContent']['songs'], 'id'))->toBe([$song->id, $done->id])
        ->and(($this->tool)('list_songs_to_tag', ['categories' => ['genre']])['structuredContent']['songs'])->toBe([]);
});

test('a tag taken off by hand leaves its category missing', function () {
    $song = ($this->song)();
    $this->tagger->add($song, ($this->tag)('House'), SongTagSource::Rekordbox);
    $this->tagger->removeByHand($song, ($this->tag)('House'));

    expect(($this->tool)('list_songs_to_tag', ['categories' => ['genre']])['structuredContent']['total'])->toBe(1);
});

test('a category with every tag hidden is not missing from songs', function () {
    $song = ($this->song)();
    SongTag::query()->where('category', SongTagCategory::Setting)->update(['is_hidden' => true]);
    foreach (['genre' => 'House', 'mood' => 'Chill', 'moment' => 'Closing', 'energy' => '2'] as $category => $name) {
        $this->tagger->add($song, ($this->tag)($name, SongTagCategory::from($category)), SongTagSource::Ai);
    }

    expect(($this->tool)('list_songs_to_tag')['structuredContent']['total'])->toBe(0);
});

test('the cursor moves past songs that were skipped', function () {
    $songs = [($this->song)(), ($this->song)(), ($this->song)()];
    $ids = array_map(fn (CanonicalTrack $song) => $song->id, $songs);

    $first = ($this->tool)('list_songs_to_tag', ['limit' => 2])['structuredContent'];
    $second = ($this->tool)('list_songs_to_tag', ['limit' => 2, 'cursor' => $first['next_cursor']])['structuredContent'];

    expect(array_column($first['songs'], 'id'))->toBe([$ids[0], $ids[1]])
        ->and(array_column($second['songs'], 'id'))->toBe([$ids[2]])
        ->and($second['next_cursor'])->toBeNull();
});

test('songs are tagged as from AI, logged and refreshing the DJ API', function () {
    $song = ($this->song)();
    $other = ($this->song)();
    $version = ContentVersion::for(ContentScope::Dj)->current();

    $result = ($this->tool)('tag_songs', ['songs' => [
        ['id' => $song->id, 'genre' => ['afro-house', 'R&B'], 'mood' => ['Chill'], 'energy' => 3],
        ['id' => $other->id, 'setting' => ['Beach Club']],
        ['id' => 999_999, 'energy' => 1],
    ]])['structuredContent'];

    expect($result)->toBe(['tagged' => 2, 'unknown_tags' => [], 'kept_by_dj' => [], 'not_found' => [999_999]])
        ->and(($this->tagsOf)($song))->toBe(['Afro House: ai', 'R&B: ai', 'Chill: ai', '3: ai'])
        ->and(($this->tagsOf)($other))->toBe(['Beach Club: ai'])
        ->and(ContentVersion::for(ContentScope::Dj)->current())->not->toBe($version)
        ->and(McpAuditLog::query()->latest('id')->first()->changes["songs.{$song->id}"]['after'])->toBe(['Afro House', 'R&B', 'Chill', 'Energy 3']);

    // A new level replaces AI's last one; other tags are added to
    ($this->tool)('tag_songs', ['songs' => [['id' => $song->id, 'mood' => ['Dark'], 'energy' => 5]]]);

    expect(($this->tagsOf)($song))->toBe(['Afro House: ai', 'R&B: ai', 'Chill: ai', 'Dark: ai', '5: ai']);
});

test('names not on the list are refused with the closest, and the rest are saved', function () {
    ($this->tag)('Reggae')->update(['is_hidden' => true]);
    $song = ($this->song)();
    $other = ($this->song)();

    $unknown = ($this->tool)('tag_songs', ['songs' => [
        ['id' => $song->id, 'genre' => ['Afro Hause', 'Techno', 'Reggae'], 'mood' => ['Peak Time']],
        ['id' => $other->id, 'genre' => ['Afro Hause', 'Zydeco']],
    ]])['structuredContent']['unknown_tags'];

    expect(($this->tagsOf)($song))->toBe(['Techno: ai'])
        ->and(array_column($unknown, 'name'))->toBe(['Afro Hause', 'Reggae', 'Peak Time', 'Zydeco'])
        ->and($unknown[0]['closest'][0])->toBe(['category' => 'genre', 'name' => 'Afro House'])
        ->and($unknown[0]['song_ids'])->toBe([$song->id, $other->id])
        ->and(array_column($unknown[1]['closest'], 'name'))->not->toContain('Reggae')
        // Right name, wrong category
        ->and($unknown[2]['closest'][0])->toBe(['category' => 'moment', 'name' => 'Peak Time'])
        ->and($unknown[3]['closest'])->toBe([]);
});

test('what the DJ has done by hand, or accepted, is kept', function () {
    $song = ($this->song)();
    $this->tagger->add($song, ($this->tag)('House'), SongTagSource::Manual);
    $this->tagger->add($song, ($this->tag)('Dark', SongTagCategory::Mood), SongTagSource::Rekordbox);
    $this->tagger->removeByHand($song, ($this->tag)('Dark', SongTagCategory::Mood));
    SongTagAssignment::factory()->reviewed()->create(['canonical_track_id' => $song->id, 'song_tag_id' => ($this->tag)('2', SongTagCategory::Energy)->id]);

    $result = ($this->tool)('tag_songs', ['songs' => [['id' => $song->id, 'genre' => ['Techno'], 'mood' => ['Dark', 'Chill'], 'energy' => 5]]])['structuredContent'];

    expect($result['kept_by_dj'])->toBe([
        ['song_id' => $song->id, 'category' => 'genre', 'name' => 'Techno'],
        ['song_id' => $song->id, 'category' => 'mood', 'name' => 'Dark'],
        ['song_id' => $song->id, 'category' => 'energy', 'name' => '5'],
    ])
        ->and(($this->tagsOf)($song))->toBe(['House: manual', 'Chill: ai', '2: ai']);
});

test('only AI tags that were not accepted can be taken off', function () {
    $song = ($this->song)();
    $this->tagger->add($song, ($this->tag)('House'), SongTagSource::Rekordbox);
    $this->tagger->add($song, ($this->tag)('House'), SongTagSource::Ai);
    $this->tagger->add($song, ($this->tag)('Chill', SongTagCategory::Mood), SongTagSource::Ai);
    $this->tagger->add($song, ($this->tag)('Closing', SongTagCategory::Moment), SongTagSource::Ai);
    SongTagAssignment::factory()->reviewed()->create(['canonical_track_id' => $song->id, 'song_tag_id' => ($this->tag)('Club', SongTagCategory::Setting)->id]);
    $this->tagger->add($song, ($this->tag)('Vocal', SongTagCategory::General), SongTagSource::Manual);

    $one = ($this->tool)('remove_song_tags', ['songs' => [['id' => $song->id, 'mood' => ['Chill'], 'general' => ['Vocal'], 'setting' => ['Club']]]])['structuredContent'];

    expect($one['removed'])->toBe(1)
        ->and(($this->tagsOf)($song))->toBe(['House: rekordbox', 'Closing: ai', 'Club: ai', 'Vocal: manual']);

    // Only its id: every AI tag
    $all = ($this->tool)('remove_song_tags', ['songs' => [['id' => $song->id]]])['structuredContent'];

    expect($all['removed'])->toBe(2)
        ->and(($this->tagsOf)($song))->toBe(['House: rekordbox', 'Club: ai', 'Vocal: manual']);
});

test('nothing is taken off when only unknown or empty tags are sent', function (array $tags) {
    $song = ($this->song)();
    $this->tagger->add($song, ($this->tag)('House'), SongTagSource::Ai);

    expect(($this->tool)('remove_song_tags', ['songs' => [['id' => $song->id, ...$tags]]])['structuredContent']['removed'])->toBe(0);
})->with([
    'unknown' => [['genre' => ['Zydeco']]],
    'empty' => [['genre' => []]],
]);

test('songs to tag are validated', function (Closure $songs) {
    expect(($this->tool)('tag_songs', ['songs' => $songs()])['isError'])->toBeTrue()
        ->and(SongTagAssignment::query()->exists())->toBeFalse();
})->with([
    'none' => [fn () => []],
    'too many' => [fn () => array_map(fn (int $id) => ['id' => $id, 'energy' => 1], range(1, 101))],
    'an energy level there isn\'t' => [fn () => [['id' => CanonicalTrack::factory()->create()->id, 'energy' => 6]]],
    'a category there isn\'t' => [fn () => [['id' => CanonicalTrack::factory()->create()->id, 'vibe' => ['Chill']]]],
    'a song twice' => [fn () => [['id' => 1, 'energy' => 1], ['id' => 1, 'energy' => 2]]],
]);

test('song search gives each song\'s sound and tags, and filters by them', function () {
    $slow = ($this->song)(['title' => 'Slow', 'duration' => 150, 'bpm' => 90, 'key' => '8A']);
    $fast = ($this->song)(['title' => 'Fast', 'duration' => 360, 'bpm' => 128, 'key' => '9A']);
    foreach ([[$slow, 'R&B', '2'], [$fast, 'House', '4']] as [$song, $genre, $energy]) {
        $this->tagger->add($song, ($this->tag)($genre), SongTagSource::Ai);
        $this->tagger->add($song, ($this->tag)($energy, SongTagCategory::Energy), SongTagSource::Ai);
        $this->tagger->add($song, ($this->tag)('Chill', SongTagCategory::Mood), SongTagSource::Manual);
    }

    $titles = fn (array $filters): array => array_column(($this->tool)('search_songs', $filters)['structuredContent']['songs'], 'title');
    $song = ($this->tool)('search_songs', ['search' => 'Slow'])['structuredContent']['songs'][0];

    expect([$song['bpm'], $song['key'], $song['energy'], $song['tags']])->toBe([90, '8A', 2, ['genre' => ['R&B'], 'mood' => ['Chill']]])
        ->and($titles(['tags' => ['chill']]))->toBe(['Fast', 'Slow'])
        ->and($titles(['tags' => ['Chill', 'House']]))->toBe(['Fast'])
        ->and($titles(['energy' => [1, 2]]))->toBe(['Slow'])
        ->and($titles(['bpm_min' => 100]))->toBe(['Fast'])
        ->and($titles(['bpm_max' => 100]))->toBe(['Slow'])
        ->and($song['duration'])->toBe('2:30')
        ->and($titles(['duration_min' => 2.5, 'duration_max' => 5]))->toBe(['Slow'])
        ->and($titles(['duration_min' => 5]))->toBe(['Fast'])
        ->and($titles(['keys' => ['9A', '10A']]))->toBe(['Fast'])
        ->and($titles(['search' => 'fast', 'bpm_min' => 100]))->toBe(['Fast'])
        ->and($titles(['search' => 'fast', 'bpm_max' => 100]))->toBe([])
        ->and(($this->tool)('get_song', ['id' => $slow->id])['structuredContent']['song']['energy'])->toBe(2);

    $unknown = ($this->tool)('search_songs', ['tags' => ['Hause']]);

    expect($unknown['isError'])->toBeTrue()
        ->and($unknown['content'][0]['text'])->toContain('House');
});
