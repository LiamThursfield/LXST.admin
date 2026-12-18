<?php

use App\Enums\Api\ApiTokenAbility;
use App\Enums\Api\ContentScope;
use App\Enums\Api\McpOutcome;
use App\Enums\Dj\CanonicalRecord;
use App\Enums\Dj\MergeAction;
use App\Models\Dj\CanonicalArtist;
use App\Models\Dj\CanonicalMerge;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\LibraryTrack;
use App\Models\Dj\MatchDismissal;
use App\Models\McpAuditLog;
use App\Services\Authorisation\Enums\DjPermission;
use App\Services\Authorisation\Enums\SettingsPermission;
use App\Services\Cms\Api\ContentVersion;

require_once __DIR__.'/helpers.php';

beforeEach(function () {
    $this->user = mcpUser($this);
    $this->token = mcpToken($this->user, [ApiTokenAbility::McpDjMatching, ApiTokenAbility::McpDjMerge]);
});

/**
 * Calls a tool on the DJ server with the test's token
 *
 * @param  array<string, mixed>  $arguments
 * @return array<string, mixed>
 */
function matchingCall(mixed $test, string $tool, array $arguments = [], ?string $token = null): array
{
    return mcpCall($test, $token ?? $test->token, $tool, $arguments, 'api.mcp.dj');
}

/**
 * Two songs by one artist with alike titles, each with a library track, as matching leaves a typo
 *
 * @return array{0: CanonicalTrack, 1: CanonicalTrack}
 */
function songTypo(): array
{
    $artist = CanonicalArtist::factory()->create(['name' => 'Justin Timberlake', 'match_key' => 'justin timberlake']);
    $right = CanonicalTrack::factory()->for($artist, 'artist')->create(['title' => 'Mirrors', 'match_key' => 'mirrors']);
    $typo = CanonicalTrack::factory()->for($artist, 'artist')->create(['title' => 'Mirors', 'match_key' => 'mirors']);
    LibraryTrack::factory()->create(['canonical_track_id' => $right->id, 'title' => 'Mirrors']);
    LibraryTrack::factory()->create(['canonical_track_id' => $typo->id, 'title' => 'Mirors']);

    return [$right, $typo];
}

test('merging has its own ability, apart from reviewing matches', function () {
    $reviewer = mcpToken($this->user, [ApiTokenAbility::McpDjMatching]);

    expect(mcpToolNames($this, $reviewer, 'api.mcp.dj'))->toBe([
        'dismiss_match', 'get_artist', 'get_song', 'list_match_suggestions', 'search_artists',
        'search_songs', 'split_library_track', 'update_artist', 'update_song',
    ])
        ->and(mcpToolNames($this, mcpToken($this->user, [ApiTokenAbility::McpDjMerge]), 'api.mcp.dj'))->toBe(['merge_artists', 'merge_songs'])
        ->and(matchingCall($this, 'merge_songs', ['target_id' => 1, 'source_id' => 2], $reviewer))->toHaveKey('error');
});

test('a user who can only view the library gets the read tools', function () {
    $viewer = $this->createUserWithPermissions([SettingsPermission::ManageApiTokens, DjPermission::ViewLibrary]);

    expect(mcpToolNames($this, mcpToken($viewer, [ApiTokenAbility::McpDjMatching, ApiTokenAbility::McpDjMerge]), 'api.mcp.dj'))->toBe([
        'get_artist', 'get_song', 'list_match_suggestions', 'search_artists', 'search_songs',
    ]);
});

test('a suggested song typo is merged into the right song, logged and refreshing the DJ API', function () {
    [$right, $typo] = songTypo();
    $version = ContentVersion::for(ContentScope::Dj)->current();

    $pair = matchingCall($this, 'list_match_suggestions', ['record' => 'song'])['structuredContent']['suggestions'][0];

    expect([$pair['first']['id'], $pair['second']['id']])->toEqualCanonicalizing([$right->id, $typo->id])
        ->and($pair['first']['artist']['name'])->toBe('Justin Timberlake');

    $merged = matchingCall($this, 'merge_songs', ['target_id' => $right->id, 'source_id' => $typo->id]);

    expect($merged['isError'])->toBeFalse()
        ->and($typo->fresh())->toBeNull()
        ->and($right->libraryTracks()->count())->toBe(2)
        ->and($merged['structuredContent']['song']['library_tracks'])->toHaveCount(2)
        ->and(CanonicalMerge::sole())->user_id->toBe($this->user->id)->action->toBe(MergeAction::Merge)
        ->and(ContentVersion::for(ContentScope::Dj)->current())->not->toBe($version)
        ->and(matchingCall($this, 'list_match_suggestions', ['record' => 'song'])['structuredContent']['suggestions'])->toBe([]);

    $log = McpAuditLog::query()->where('tool', 'merge_songs')->sole();
    expect($log->target_type)->toBe('song')
        ->and($log->changes['library_tracks_count'])->toEqual(['before' => 1, 'after' => 2]);
});

test('artists are merged, moving their songs', function () {
    $right = CanonicalArtist::factory()->verified()->create(['name' => 'Beyoncé']);
    $typo = CanonicalArtist::factory()->create(['name' => 'Beyonce']);
    $song = CanonicalTrack::factory()->for($typo, 'artist')->create();

    expect(matchingCall($this, 'merge_artists', ['target_id' => $right->id, 'source_id' => $typo->id])['isError'])->toBeFalse()
        ->and($typo->fresh())->toBeNull()
        ->and($song->fresh()->canonical_artist_id)->toBe($right->id);
});

test('a song can\'t be merged into itself or a missing song, and nothing changes', function () {
    [$right] = songTypo();

    expect(matchingCall($this, 'merge_songs', ['target_id' => $right->id, 'source_id' => $right->id])['isError'])->toBeTrue()
        ->and(matchingCall($this, 'merge_songs', ['target_id' => $right->id, 'source_id' => 999_999])['isError'])->toBeTrue()
        ->and($right->fresh())->not->toBeNull()
        ->and(CanonicalMerge::count())->toBe(0)
        ->and(McpAuditLog::query()->where('outcome', McpOutcome::Invalid)->count())->toBe(2);
});

test('a pair that isn\'t the same is dismissed, and no longer suggested', function () {
    [$right, $typo] = songTypo();

    expect(matchingCall($this, 'dismiss_match', ['record' => 'song', 'first_id' => $typo->id, 'second_id' => $right->id])['isError'])->toBeFalse()
        ->and(MatchDismissal::sole())->record->toBe(CanonicalRecord::Track)->first_id->toBe(min($right->id, $typo->id))
        ->and(matchingCall($this, 'list_match_suggestions', ['record' => 'song'])['structuredContent']['suggestions'])->toBe([]);
});

test('a library track matched to the wrong song is split off into a verified song of its own', function () {
    [$right] = songTypo();
    $wrong = LibraryTrack::factory()->create(['canonical_track_id' => $right->id, 'title' => 'Mirrors (Remix)']);

    $song = matchingCall($this, 'get_song', ['id' => $right->id])['structuredContent']['song'];
    expect(array_column($song['library_tracks'], 'id'))->toContain($wrong->id);

    $split = matchingCall($this, 'split_library_track', ['library_track_id' => $wrong->id])['structuredContent']['song'];

    expect($split['title'])->toBe('Mirrors (Remix)')
        ->and($split['is_verified'])->toBeTrue()
        ->and($wrong->fresh()->canonical_track_id)->toBe($split['id'])
        ->and($right->libraryTracks()->count())->toBe(1);
});

test('a song is corrected with only what\'s sent, and verified', function () {
    [$right] = songTypo();
    $right->update(['bpm' => 120, 'duration' => 484]);

    $updated = matchingCall($this, 'update_song', ['id' => $right->id, 'title' => 'Mirrors (feat. Nobody)', 'key' => '8A']);

    expect($updated['isError'])->toBeFalse()
        ->and($right->fresh())
        ->title->toBe('Mirrors (feat. Nobody)')
        ->match_key->toBe('mirrors')
        ->duration->toBe(484)
        ->key->value->toBe('8A')
        ->and($right->fresh()->isVerified())->toBeTrue()
        ->and((float) $right->fresh()->bpm)->toBe(120.0);

    expect(matchingCall($this, 'update_song', ['id' => $right->id, 'duration' => '8 minutes'])['isError'])->toBeTrue()
        ->and($right->fresh()->duration)->toBe(484);
});

test('an artist is renamed and verified, and can be found by search', function () {
    $artist = CanonicalArtist::factory()->create(['name' => 'jay z']);

    expect(matchingCall($this, 'update_artist', ['id' => $artist->id, 'name' => 'JAY-Z'])['isError'])->toBeFalse()
        ->and($artist->fresh())->name->toBe('JAY-Z')->match_key->toBe('jay z')
        ->and($artist->fresh()->isVerified())->toBeTrue()
        ->and(matchingCall($this, 'search_artists', ['search' => 'JAY', 'verified' => true])['structuredContent']['artists'][0]['id'])->toBe($artist->id)
        ->and(matchingCall($this, 'get_artist', ['id' => 999_999])['isError'])->toBeTrue();
});

test('songs are searched by title or artist', function () {
    [$right, $typo] = songTypo();
    CanonicalTrack::factory()->create(['title' => 'Something Else']);

    $byArtist = matchingCall($this, 'search_songs', ['search' => 'Timberlake'])['structuredContent']['songs'];

    expect(array_column($byArtist, 'id'))->toBe([$typo->id, $right->id])
        ->and(matchingCall($this, 'search_songs', ['search' => 'Mirrors'])['structuredContent']['songs'])->toHaveCount(1);
});
