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
        'add_to_setlist', 'check_setlist', 'create_setlist', 'duplicate_setlist', 'get_setlist', 'list_setlists',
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
