<?php

use App\Enums\Api\ApiTokenAbility;
use App\Enums\Api\ContentScope;
use App\Enums\Dj\HistorySource;
use App\Enums\Dj\SetlistSongType;
use App\Enums\Dj\SongListVisibility;
use App\Models\Dj\CanonicalArtist;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\Gig;
use App\Models\Dj\GuestPass;
use App\Models\Dj\HistoryPlay;
use App\Models\Dj\HistorySession;
use App\Models\Dj\LibraryTrack;
use App\Models\Dj\SongList;
use App\Models\Dj\SongListItem;
use App\Models\McpAuditLog;
use App\Services\Authorisation\Enums\DjPermission;
use App\Services\Authorisation\Enums\SettingsPermission;
use App\Services\Cms\Api\ContentVersion;

require_once __DIR__.'/helpers.php';

beforeEach(function () {
    $this->user = mcpUser($this);
    $this->token = mcpToken($this->user, [ApiTokenAbility::McpDjSetlists, ApiTokenAbility::McpDjHistory]);
});

/**
 * Calls a tool on the DJ server with the test's token
 *
 * @param  array<string, mixed>  $arguments
 * @return array<string, mixed>
 */
function setlistCall(mixed $test, string $tool, array $arguments = [], ?string $token = null): array
{
    return mcpCall($test, $token ?? $test->token, $tool, $arguments, 'api.mcp.dj');
}

test('the setlist tools need their own ability, and managing setlists to change them', function () {
    $setlistTools = [
        'add_to_setlist', 'build_setlist', 'check_setlist', 'create_setlist', 'duplicate_setlist', 'get_setlist', 'list_setlists',
        'remove_from_setlist', 'reorder_setlist', 'update_setlist', 'update_setlist_item',
    ];
    $viewer = $this->createUserWithPermissions([SettingsPermission::ManageApiTokens, DjPermission::ViewGigs]);

    expect(mcpToolNames($this, mcpToken($this->user, [ApiTokenAbility::McpDjSetlists]), 'api.mcp.dj'))->toBe($setlistTools)
        ->and(mcpToolNames($this, mcpToken($viewer, [ApiTokenAbility::McpDjSetlists]), 'api.mcp.dj'))->toBe(['check_setlist', 'get_setlist', 'list_setlists']);
});

test('a wedding setlist is planned for a gig: created private, with library and custom songs, in order', function () {
    $gig = Gig::factory()->create(['name' => 'Smith Wedding']);
    $song = CanonicalTrack::factory()->for(CanonicalArtist::factory()->state(['name' => 'Etta James']), 'artist')->create(['title' => 'At Last']);
    $version = ContentVersion::for(ContentScope::Dj)->current();

    $created = setlistCall($this, 'create_setlist', ['name' => 'Smith Wedding', 'gig_id' => $gig->id, 'visibility' => 'public']);
    $setlist = SongList::sole();

    expect($created['isError'])->toBeFalse()
        ->and($setlist->visibility)->toBe(SongListVisibility::Private)
        ->and($setlist->gig_id)->toBe($gig->id);

    setlistCall($this, 'add_to_setlist', ['setlist_id' => $setlist->id, 'song_id' => $song->id, 'type' => 'must_play', 'note' => 'First dance']);
    $added = setlistCall($this, 'add_to_setlist', ['setlist_id' => $setlist->id, 'custom_artist' => 'Oasis', 'custom_title' => 'Wonderwall', 'type' => 'do_not_play']);

    $songs = $added['structuredContent']['setlist']['songs'];
    expect(array_column($songs, 'title'))->toBe(['At Last', 'Wonderwall'])
        ->and($songs[0]['note'])->toBe('First dance')
        ->and($songs[1]['is_custom'])->toBeTrue()
        ->and($added['structuredContent']['setlist']['counts'])->toMatchArray(['must_play' => 1, 'do_not_play' => 1])
        ->and(SongListItem::query()->where('added_by_user_id', $this->user->id)->count())->toBe(2)
        ->and(ContentVersion::for(ContentScope::Dj)->current())->not->toBe($version);

    $reordered = setlistCall($this, 'reorder_setlist', ['setlist_id' => $setlist->id, 'item_ids' => [$songs[1]['id'], $songs[0]['id']]]);
    expect(array_column($reordered['structuredContent']['setlist']['songs'], 'title'))->toBe(['Wonderwall', 'At Last']);

    $fetched = setlistCall($this, 'list_setlists', ['gig_id' => $gig->id])['structuredContent']['setlists'];
    expect($fetched)->toHaveCount(1)->and($fetched[0]['gig']['name'])->toBe('Smith Wedding');
});

test('a song needs a library song or a custom artist, and a known type', function () {
    $setlist = SongList::factory()->create();

    expect(setlistCall($this, 'add_to_setlist', ['setlist_id' => $setlist->id, 'type' => 'must_play'])['isError'])->toBeTrue()
        ->and(setlistCall($this, 'add_to_setlist', ['setlist_id' => $setlist->id, 'custom_artist' => 'Oasis', 'type' => 'banger'])['isError'])->toBeTrue()
        ->and($setlist->items()->count())->toBe(0);
});

test('a setlist is renamed without changing who can see it, and its songs\' types changed', function () {
    $setlist = SongList::factory()->create(['name' => 'Draft', 'visibility' => SongListVisibility::Public]);
    $item = SongListItem::factory()->for($setlist)->create(['type' => SetlistSongType::Maybe]);

    setlistCall($this, 'update_setlist', ['id' => $setlist->id, 'name' => 'Final']);
    setlistCall($this, 'update_setlist_item', ['setlist_id' => $setlist->id, 'item_id' => $item->id, 'type' => 'must_play']);

    expect($setlist->fresh())->name->toBe('Final')->visibility->toBe(SongListVisibility::Public)
        ->and($item->fresh()->type)->toBe(SetlistSongType::MustPlay)
        ->and(McpAuditLog::query()->where('tool', 'update_setlist')->sole()->changes['name'])->toEqual(['before' => 'Draft', 'after' => 'Final']);
});

test('a setlist\'s transitions are checked, and again once its mixing rules change', function () {
    $setlist = SongList::factory()->create(['name' => 'Warm up']);
    $songs = CanonicalTrack::factory()->count(3)->sequence(
        ['title' => 'First', 'bpm' => 120, 'key' => '8A'],
        ['title' => 'Second', 'bpm' => 122, 'key' => '9B'],
        ['title' => 'Third', 'bpm' => 140, 'key' => '9B'],
    )->create();
    $songs->each(fn (CanonicalTrack $song, int $index) => SongListItem::factory()->for($setlist)->create(['canonical_track_id' => $song->id, 'position' => $index + 1]));

    $checked = setlistCall($this, 'check_setlist', ['id' => $setlist->id])['structuredContent'];

    expect($checked['counts'])->toEqual(['good' => 1, 'ok' => 0, 'clash' => 1, 'unknown' => 0])
        ->and($checked['transitions'][0]['from']['title'])->toBe('First')
        ->and($checked['transitions'][0]['to']['title'])->toBe('Second')
        ->and($checked['transitions'][1])->toMatchArray(['rating' => 'clash', 'bpm_change' => 14.8, 'key_match' => 'same']);

    $updated = setlistCall($this, 'update_setlist', ['id' => $setlist->id, 'mixing_rules' => ['key_rule' => 'harmonic', 'max_bpm_change' => 15]]);

    expect($updated['structuredContent']['setlist']['mixing_rules'])->toMatchArray(['key_rule' => 'harmonic', 'max_bpm_change' => 15, 'allow_half_time' => true])
        ->and($setlist->fresh()->name)->toBe('Warm up')
        ->and(setlistCall($this, 'check_setlist', ['id' => $setlist->id])['structuredContent']['counts'])->toEqual(['good' => 1, 'ok' => 1, 'clash' => 0, 'unknown' => 0])
        ->and(setlistCall($this, 'update_setlist', ['id' => $setlist->id, 'mixing_rules' => ['key_shift' => 5]])['isError'])->toBeTrue()
        ->and($setlist->fresh()->mixingRules()->key_shift)->toBe(0);
});

test('songs are removed, but not ones a guest added, or another setlist\'s', function () {
    $setlist = SongList::factory()->create();
    $mine = SongListItem::factory()->for($setlist)->create();
    $guests = SongListItem::factory()->for($setlist)->create(['guest_pass_id' => GuestPass::factory()->create(['song_list_id' => $setlist->id])->id]);
    $other = SongListItem::factory()->create();

    expect(setlistCall($this, 'remove_from_setlist', ['setlist_id' => $setlist->id, 'item_id' => $mine->id])['isError'])->toBeFalse()
        ->and(setlistCall($this, 'remove_from_setlist', ['setlist_id' => $setlist->id, 'item_id' => $guests->id])['isError'])->toBeTrue()
        ->and(setlistCall($this, 'remove_from_setlist', ['setlist_id' => $setlist->id, 'item_id' => $other->id])['isError'])->toBeTrue()
        ->and($mine->fresh())->toBeNull()
        ->and($guests->fresh())->not->toBeNull()
        ->and($other->fresh())->not->toBeNull();
});

test('a gig\'s requests list is not a setlist', function () {
    $requests = SongList::factory()->requests()->forGig()->create();

    expect(setlistCall($this, 'get_setlist', ['id' => $requests->id])['isError'])->toBeTrue()
        ->and(setlistCall($this, 'list_setlists')['structuredContent']['setlists'])->toBe([]);
});

test('a public setlist is duplicated as a private one for another gig', function () {
    $setlist = SongList::factory()->create(['visibility' => SongListVisibility::Public]);
    SongListItem::factory()->for($setlist)->count(2)->create();
    $gig = Gig::factory()->create();

    $copy = setlistCall($this, 'duplicate_setlist', ['id' => $setlist->id, 'name' => 'Repeat booking', 'gig_id' => $gig->id])['structuredContent']['setlist'];

    expect($copy['songs'])->toHaveCount(2)
        ->and($copy['visibility'])->toBe('private')
        ->and($copy['gig']['id'])->toBe($gig->id);
});

test('a gig shows what it played, and songs added by hand can be removed again, but not imported ones', function () {
    $gig = Gig::factory()->create(['starts_at' => '2026-08-01 19:00', 'ends_at' => '2026-08-01 23:00', 'timezone' => 'Europe/London']);
    $song = CanonicalTrack::factory()->create(['title' => 'Mr. Brightside']);
    $imported = HistoryPlay::factory()->for(HistorySession::factory()->state(['gig_id' => $gig->id]), 'session')->create(['played_at' => '2026-08-01 20:00']);

    $added = setlistCall($this, 'add_manual_play', ['gig_id' => $gig->id, 'song_id' => $song->id, 'played_at' => '2026-08-01T22:30']);
    $played = setlistCall($this, 'get_gig', ['id' => $gig->id])['structuredContent']['gig']['played'];
    $manual = HistoryPlay::query()->whereHas('session', fn ($sessions) => $sessions->where('source', HistorySource::Manual))->sole();

    expect($added['isError'])->toBeFalse()
        ->and($manual->played_at->toDateTimeString())->toBe('2026-08-01 21:30:00')
        ->and(array_column($played, 'id'))->toBe([$imported->id, $manual->id])
        ->and(setlistCall($this, 'remove_manual_play', ['gig_id' => $gig->id, 'play_id' => $imported->id])['isError'])->toBeTrue()
        ->and(setlistCall($this, 'remove_manual_play', ['gig_id' => $gig->id, 'play_id' => $manual->id])['isError'])->toBeFalse()
        ->and($manual->fresh())->toBeNull()
        ->and($imported->fresh())->not->toBeNull();
});

test('stats need the stats permission, and give a gig\'s stats and the most played between two days', function () {
    $gig = Gig::factory()->create(['starts_at' => '2026-08-01 19:00', 'ends_at' => '2026-08-01 23:00']);
    $song = CanonicalTrack::factory()->create(['title' => 'Mr. Brightside']);
    setlistCall($this, 'add_manual_play', ['gig_id' => $gig->id, 'song_id' => $song->id, 'played_at' => '2026-08-01T21:00']);

    $stats = setlistCall($this, 'get_gig_stats', ['id' => $gig->id])['structuredContent']['stats'];
    $top = setlistCall($this, 'get_top_played', ['from' => '2026-08-01', 'to' => '2026-08-31'])['structuredContent'];

    expect($stats['plays']['count'])->toBe(1)
        ->and($stats['bpm'])->not->toHaveKey('series')
        ->and($top['top_tracks'][0])->toMatchArray(['title' => 'Mr. Brightside', 'plays' => 1]);

    $noStats = $this->createUserWithPermissions([SettingsPermission::ManageApiTokens, DjPermission::ViewGigs]);
    expect(mcpToolNames($this, mcpToken($noStats, [ApiTokenAbility::McpDjHistory]), 'api.mcp.dj'))->not->toContain('get_gig_stats', 'get_top_played');
});

test('several songs are added at once in order, or none if one is wrong', function () {
    $setlist = SongList::factory()->create();
    SongListItem::factory()->for($setlist)->create(['position' => 1]);
    $song = CanonicalTrack::factory()->create(['title' => 'At Last']);
    $songs = [
        ['song_id' => $song->id, 'type' => 'must_play', 'note' => 'First dance'],
        ['custom_artist' => 'ABBA', 'custom_title' => 'Dancing Queen', 'type' => 'maybe'],
    ];

    $refused = setlistCall($this, 'add_to_setlist', ['setlist_id' => $setlist->id, 'songs' => [...$songs, ['song_id' => 999999, 'type' => 'maybe']]]);

    expect($refused['isError'])->toBeTrue()
        ->and($refused['content'][0]['text'])->toContain('songs.2')
        ->and($setlist->items()->count())->toBe(1);

    $added = setlistCall($this, 'add_to_setlist', ['setlist_id' => $setlist->id, 'songs' => $songs]);

    expect(array_slice(array_column($added['structuredContent']['setlist']['songs'], 'title'), 1))->toBe(['At Last', 'Dancing Queen'])
        ->and($setlist->items()->pluck('position')->all())->toBe([1, 2, 3]);
});

test('a set is tried without saving, then saved in one go as a private setlist', function () {
    $gig = Gig::factory()->create();
    $songs = CanonicalTrack::factory()->count(12)->sequence(fn ($sequence) => ['bpm' => 120 + $sequence->index, 'key' => '8A', 'duration' => 200])->create();
    $brief = [
        'must_play' => [$songs[5]->id],
        'start_song_id' => $songs[0]->id,
        'end_song_id' => $songs[11]->id,
        'candidates' => $songs->modelKeys(),
        'minutes' => 13,
        'mixing_rules' => ['max_bpm_change' => 5],
    ];

    $tried = setlistCall($this, 'build_setlist', $brief)['structuredContent'];

    // 65% of 200 seconds is 2:10 a song, so 6 songs fill 13 minutes
    expect($tried['saved_as'])->toBeNull()
        ->and($tried['song_count'])->toBe(6)
        ->and($tried['length_minutes'])->toEqual(13)
        ->and($tried['warnings'])->toBe([])
        ->and($tried['counts'])->toEqual(['good' => 5, 'ok' => 0, 'clash' => 0, 'unknown' => 0])
        ->and($tried['songs'][0])->toMatchArray(['song_id' => $songs[0]->id, 'must_play' => true, 'starts_at' => '0:00', 'plays_for' => '2:10', 'mix_in' => null])
        ->and($tried['songs'][1]['starts_at'])->toBe('2:10')
        ->and($tried['songs'][5]['song_id'])->toBe($songs[11]->id)
        ->and(SongList::query()->exists())->toBeFalse();

    $saved = setlistCall($this, 'build_setlist', [...$brief, 'save_as' => ['name' => 'Sunset', 'gig_id' => $gig->id]])['structuredContent'];
    $setlist = SongList::sole();

    expect($saved['saved_as'])->toMatchArray(['id' => $setlist->id, 'name' => 'Sunset', 'visibility' => 'private'])
        ->and($saved['songs'])->toBe($tried['songs'])
        ->and($setlist->gig_id)->toBe($gig->id)
        ->and($setlist->mixingRules()->max_bpm_change)->toBe(5.0)
        ->and($setlist->items()->pluck('canonical_track_id')->all())->toBe(array_column($tried['songs'], 'song_id'))
        ->and($setlist->items()->where('type', SetlistSongType::MustPlay)->pluck('canonical_track_id')->all())->toEqualCanonicalizing([$songs[0]->id, $songs[5]->id, $songs[11]->id])
        ->and($setlist->items()->where('added_by_user_id', $this->user->id)->count())->toBe(6)
        ->and(McpAuditLog::query()->where('tool', 'build_setlist')->whereNotNull('changes')->sole()->changes['name']['after'])->toBe('Sunset');
});

test('songs and past gigs can be left out of a set, but never its must plays', function () {
    $songs = CanonicalTrack::factory()->count(6)->create(['bpm' => 120, 'key' => '8A']);
    $gig = Gig::factory()->create(['starts_at' => '2026-08-01 19:00', 'ends_at' => '2026-08-01 23:00']);
    setlistCall($this, 'add_manual_play', ['gig_id' => $gig->id, 'song_id' => $songs[0]->id, 'played_at' => '2026-08-01T21:00']);
    setlistCall($this, 'add_manual_play', ['gig_id' => $gig->id, 'song_id' => $songs[1]->id, 'played_at' => '2026-08-01T21:05']);
    $brief = ['must_play' => [$songs[0]->id], 'candidates' => $songs->modelKeys(), 'song_count' => 6];

    $everything = setlistCall($this, 'build_setlist', $brief)['structuredContent'];
    $without = setlistCall($this, 'build_setlist', [...$brief, 'exclude_gig_ids' => [$gig->id], 'exclude_song_ids' => [$songs[2]->id]])['structuredContent'];

    expect($everything['song_count'])->toBe(6)
        ->and(array_column($without['songs'], 'song_id'))->toEqualCanonicalizing([$songs[0]->id, $songs[3]->id, $songs[4]->id, $songs[5]->id])
        ->and($without['warnings'])->toBe([__('mcp.build_setlist.short')]);
});

test('a set of one artist is made from their songs, with collaborations', function () {
    $byArtist = fn (string $name, int $count = 1, array $attributes = []) => CanonicalTrack::factory()->count($count)
        ->for(CanonicalArtist::factory()->state(['name' => $name]), 'artist')
        ->has(LibraryTrack::factory())
        ->create(['bpm' => 90, 'key' => '8A', ...$attributes]);
    $own = $byArtist('J. Cole', 3);
    $featured = $byArtist('Tee Grizzley ft. J. Cole');
    $byArtist('James Cole');
    $byArtist('Drake', 3);
    $byArtist('J. Cole', 1, ['title' => 'Intro', 'hidden_from_requests_at' => now()]);
    CanonicalTrack::factory()->for($own[0]->artist, 'artist')->create(['title' => 'No longer in a library']);
    HistoryPlay::factory()->count(2)->create(['library_track_id' => $featured[0]->libraryTracks()->sole()->id]);

    $set = setlistCall($this, 'build_setlist', ['artists' => ['j cole'], 'song_count' => 4, 'save_as' => ['name' => 'J. Cole Only']])['structuredContent'];
    $played = setlistCall($this, 'build_setlist', ['artists' => ['J. Cole'], 'song_count' => 2])['structuredContent'];
    $limited = setlistCall($this, 'build_setlist', ['artists' => ['J. Cole'], 'song_count' => 4, 'max_same_artist_in_a_row' => 2])['structuredContent'];
    $unknown = setlistCall($this, 'build_setlist', ['artists' => ['J. Coal'], 'song_count' => 4]);

    expect(array_column($set['songs'], 'song_id'))->toEqualCanonicalizing([...$own->modelKeys(), $featured[0]->id])
        ->and($set['warnings'])->toBe([])
        ->and($set['saved_as']['name'])->toBe('J. Cole Only')
        // The most played is first in line
        ->and(array_column($played['songs'], 'song_id'))->toContain($featured[0]->id)
        ->and($limited['warnings'])->toBe([__('mcp.build_setlist.artist_run', ['count' => 4])])
        ->and($unknown['isError'])->toBeTrue()
        ->and($unknown['content'][0]['text'])->toContain('J. Coal');
});

test('how many times in a row an artist can play is up to the DJ', function () {
    $cole = CanonicalTrack::factory()->count(3)->for(CanonicalArtist::factory()->state(['name' => 'J. Cole']), 'artist')->create(['bpm' => 90, 'key' => '8A']);
    $drake = CanonicalTrack::factory()->count(3)->for(CanonicalArtist::factory()->state(['name' => 'Drake']), 'artist')->create(['bpm' => 95, 'key' => '8A']);
    $brief = ['must_play' => [...$cole->modelKeys(), ...$drake->modelKeys()], 'song_count' => 6];
    $order = fn (array $change) => array_column(setlistCall($this, 'build_setlist', [...$brief, ...$change])['structuredContent']['songs'], 'artist');

    $never = $order(['max_same_artist_in_a_row' => 1]);
    $runs = $order(['max_same_artist_in_a_row' => 3]);

    expect($never)->toBeIn([['J. Cole', 'Drake', 'J. Cole', 'Drake', 'J. Cole', 'Drake'], ['Drake', 'J. Cole', 'Drake', 'J. Cole', 'Drake', 'J. Cole']])
        ->and($runs)->toBeIn([['J. Cole', 'J. Cole', 'J. Cole', 'Drake', 'Drake', 'Drake'], ['Drake', 'Drake', 'Drake', 'J. Cole', 'J. Cole', 'J. Cole']])
        ->and($order(['max_same_artist_in_a_row' => null]))->toBe($runs)
        // Two in a row unless asked, so neither artist's three stay together
        ->and($order([]))->not->toBe($runs)->toContain('J. Cole', 'Drake')
        ->and(implode(' ', $order([])))->toContain('J. Cole J. Cole')->not->toContain('J. Cole J. Cole J. Cole')->not->toContain('Drake Drake Drake');
});

test('a set needs known songs and one length', function (array $change) {
    $song = CanonicalTrack::factory()->create();

    $result = setlistCall($this, 'build_setlist', ['candidates' => [$song->id], 'minutes' => 30, 'save_as' => ['name' => 'Set'], ...$change]);

    expect($result['isError'])->toBeTrue()->and(SongList::query()->exists())->toBeFalse();
})->with([
    'an unknown song' => [['must_play' => [999999]]],
    'no songs' => [['candidates' => []]],
    'a time and a number of songs' => [['song_count' => 10]],
    'no length' => [['minutes' => null]],
    'an unknown gig to leave out' => [['exclude_gig_ids' => [999999]]],
    'a mixing rule out of range' => [['mixing_rules' => ['play_percent' => 5]]],
    'no name to save it as' => [['save_as' => ['description' => 'No name']]],
]);

test('asking for a share of each song replaces a set play time', function () {
    $setlist = SongList::factory()->create();

    setlistCall($this, 'update_setlist', ['id' => $setlist->id, 'mixing_rules' => ['play_seconds' => 60]]);
    expect($setlist->fresh()->mixingRules())->play_seconds->toBe(60)->play_percent->toBe(65);

    setlistCall($this, 'update_setlist', ['id' => $setlist->id, 'mixing_rules' => ['play_percent' => 50]]);
    expect($setlist->fresh()->mixingRules())->play_seconds->toBeNull()->play_percent->toBe(50);
});

test('an assistant chooses which copy of a song a setlist uses', function () {
    $song = CanonicalTrack::factory()->create(['title' => 'Humble']);
    $original = LibraryTrack::factory()->streamed()->create(['canonical_track_id' => $song->id, 'title' => 'Humble', 'play_count' => 2]);
    $intro = LibraryTrack::factory()->create(['library_id' => $original->library_id, 'canonical_track_id' => $song->id, 'title' => 'Humble (Intro)', 'play_count' => 9]);
    $other = LibraryTrack::factory()->for(CanonicalTrack::factory(), 'canonicalTrack')->create();
    $matching = mcpToken($this->user, [ApiTokenAbility::McpDjMatching]);

    $found = setlistCall($this, 'search_songs', ['search' => 'Humble'], $matching)['structuredContent']['songs'][0];
    expect($found['play_count'])->toBe(11)
        ->and(array_column($found['copies'], 'id'))->toBe([$intro->id, $original->id])
        ->and(array_column($found['copies'], 'service'))->toBe([null, 'Tidal']);

    $build = ['must_play' => [$song->id], 'song_count' => 2, 'save_as' => ['name' => 'Copies']];
    $refused = setlistCall($this, 'build_setlist', [...$build, 'copies' => [['song_id' => $song->id, 'library_track_id' => $other->id]]]);
    expect($refused['isError'])->toBeTrue()->and(SongList::query()->exists())->toBeFalse();

    $built = setlistCall($this, 'build_setlist', [...$build, 'copies' => [['song_id' => $song->id, 'library_track_id' => $original->id]]]);
    $item = SongListItem::query()->sole();
    expect($built['structuredContent']['songs'][0]['library_track_id'])->toBe($original->id)
        ->and($item->library_track_id)->toBe($original->id);

    $change = ['setlist_id' => $item->song_list_id, 'item_id' => $item->id];
    expect(setlistCall($this, 'update_setlist_item', [...$change, 'library_track_id' => $other->id])['isError'])->toBeTrue();
    $changed = setlistCall($this, 'update_setlist_item', [...$change, 'library_track_id' => $intro->id]);
    expect($changed['structuredContent']['setlist']['songs'][0]['library_track_id'])->toBe($intro->id);

    setlistCall($this, 'add_to_setlist', ['setlist_id' => $item->song_list_id, 'song_id' => $song->id, 'library_track_id' => $original->id, 'type' => 'maybe']);
    expect(SongListItem::query()->latest('id')->first()->library_track_id)->toBe($original->id);
});
