<?php

use App\Enums\Api\ApiTokenAbility;
use App\Enums\Dj\RequestStatus;
use App\Enums\Dj\SetlistSongType;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\Gig;
use App\Models\Dj\SongList;
use App\Models\Dj\SongListItem;
use App\Models\Dj\SongListItemVote;
use App\Services\Authorisation\Enums\DjPermission;
use App\Services\Authorisation\Enums\SettingsPermission;
use Carbon\CarbonImmutable;

require_once __DIR__.'/helpers.php';

beforeEach(function () {
    $this->user = mcpUser($this);
    $this->token = mcpToken($this->user, [ApiTokenAbility::McpDjRequests]);
});

/**
 * Calls a request tool on the DJ server with the test's token
 *
 * @param  array<string, mixed>  $arguments
 * @return array<string, mixed>
 */
function requestCall(mixed $test, string $tool, array $arguments = [], ?string $token = null): array
{
    return mcpCall($test, $token ?? $test->token, $tool, $arguments, 'api.mcp.dj');
}

/**
 * A song request at the gig, with votes
 *
 * @param  array<string, mixed>  $attributes
 */
function gigRequest(Gig $gig, array $attributes = [], int $votes = 0): SongListItem
{
    $list = $gig->requestsList ?? SongList::factory()->requests()->forGig($gig)->create();
    $gig->unsetRelation('requestsList');
    $item = SongListItem::factory()->for($list)->create(['type' => null, 'status' => RequestStatus::Pending, ...$attributes]);
    SongListItemVote::factory()->count($votes)->for($item, 'item')->create();

    return $item;
}

test('the request tools are listed for the requests ability and a user who can see the queue', function () {
    $noQueue = $this->createUserWithPermissions([SettingsPermission::ManageApiTokens, DjPermission::ViewGigs]);

    expect(mcpToolNames($this, $this->token, 'api.mcp.dj'))->toBe(['get_request_stats', 'list_gig_requests'])
        ->and(mcpToolNames($this, mcpToken($noQueue, [ApiTokenAbility::McpDjRequests]), 'api.mcp.dj'))->toBe([]);
});

test('a gig\'s requests are listed by status, with votes and setlist types, but not requesters\' names', function () {
    $gig = Gig::factory()->between(CarbonImmutable::now()->subDays(3), CarbonImmutable::now()->subDays(3)->addHours(4))->create();
    $song = CanonicalTrack::factory()->create(['title' => 'Mr. Brightside']);
    SongListItem::factory()->for(SongList::factory()->forGig($gig))->create(['canonical_track_id' => $song->id, 'type' => SetlistSongType::MustPlay]);
    $popular = gigRequest($gig, ['canonical_track_id' => $song->id, 'requester_name' => 'Sam', 'message' => 'For the birthday girl'], votes: 3);
    $quiet = gigRequest($gig, ['canonical_track_id' => null, 'custom_artist' => 'Chappell Roan', 'custom_title' => 'Pink Pony Club'], votes: 1);
    gigRequest($gig, ['status' => RequestStatus::Played, 'played_at' => now()->subDays(3)]);

    $result = requestCall($this, 'list_gig_requests', ['gig_id' => $gig->id])['structuredContent'];

    expect($result['gig']['id'])->toBe($gig->id)
        ->and($result['counts'])->toMatchArray(['pending' => 2, 'played' => 1])
        ->and(array_slice(array_column($result['requests'], 'id'), 0, 2))->toBe([$popular->id, $quiet->id])
        ->and($result['requests'][0])->toMatchArray(['votes' => 3, 'song_id' => $song->id, 'in_library' => true, 'message' => 'For the birthday girl', 'setlist_types' => ['must_play']])
        ->and($result['requests'][0])->not->toHaveKey('requester_name')
        ->and($result['requests'][1])->toMatchArray(['title' => 'Pink Pony Club', 'artist' => 'Chappell Roan', 'in_library' => false])
        ->and(requestCall($this, 'list_gig_requests', ['gig_id' => $gig->id, 'status' => 'played'])['structuredContent']['requests'])->toHaveCount(1);
});

test('without a gig, requests are for the latest gig that has started', function () {
    $older = Gig::factory()->between(CarbonImmutable::now()->subDays(10), CarbonImmutable::now()->subDays(10)->addHours(4))->create();
    $latest = Gig::factory()->between(CarbonImmutable::now()->subDays(2), CarbonImmutable::now()->subDays(2)->addHours(4))->create();
    Gig::factory()->between(CarbonImmutable::now()->addDays(5), CarbonImmutable::now()->addDays(5)->addHours(4))->create();
    gigRequest($older);

    expect(requestCall($this, 'list_gig_requests')['structuredContent']['gig']['id'])->toBe($latest->id)
        ->and(requestCall($this, 'list_gig_requests', ['gig_id' => 999_999])['isError'])->toBeTrue();
});

test('request stats count the same song once across gigs in the range', function () {
    $first = Gig::factory()->between(CarbonImmutable::parse('2026-11-07 20:00'), CarbonImmutable::parse('2026-11-08 00:00'))->create();
    $second = Gig::factory()->between(CarbonImmutable::parse('2026-11-14 20:00'), CarbonImmutable::parse('2026-11-15 00:00'))->create();
    $outside = Gig::factory()->between(CarbonImmutable::parse('2026-12-05 20:00'), CarbonImmutable::parse('2026-12-06 00:00'))->create();
    $song = CanonicalTrack::factory()->create();

    gigRequest($first, ['canonical_track_id' => $song->id, 'status' => RequestStatus::Played], votes: 2);
    gigRequest($second, ['canonical_track_id' => $song->id], votes: 1);
    gigRequest($first, ['canonical_track_id' => null, 'custom_artist' => 'Chappell Roan', 'custom_title' => 'Pink Pony Club']);
    gigRequest($second, ['canonical_track_id' => null, 'custom_artist' => 'chappell roan', 'custom_title' => 'Pink Pony Club.', 'status' => RequestStatus::Declined]);
    gigRequest($outside, ['canonical_track_id' => $song->id]);

    $stats = requestCall($this, 'get_request_stats', ['from' => '2026-11-01', 'to' => '2026-11-30'])['structuredContent'];

    expect($stats)->toMatchArray(['gigs' => 2, 'received' => 4, 'votes' => 3])
        ->and($stats['most_requested'][0])->toMatchArray(['song_id' => $song->id, 'requests' => 2, 'votes' => 3, 'gigs' => 2, 'played' => 1])
        ->and($stats['not_in_library'])->toHaveCount(1)
        ->and($stats['not_in_library'][0])->toMatchArray(['artist' => 'Chappell Roan', 'requests' => 2, 'gigs' => 2])
        ->and($stats['most_declined'][0])->toMatchArray(['title' => 'Pink Pony Club', 'declined' => 1])
        ->and(requestCall($this, 'get_request_stats', ['from' => '2026-11-30', 'to' => '2026-11-01'])['isError'])->toBeTrue();
});
