<?php

use App\Enums\Api\ApiTokenAbility;
use App\Enums\Api\ContentScope;
use App\Enums\Api\McpOutcome;
use App\Enums\TenantModule;
use App\Models\Dj\Gig;
use App\Models\Dj\HistoryPlay;
use App\Models\Dj\HistorySession;
use App\Models\Dj\TagSet;
use App\Models\McpAuditLog;
use App\Models\Settings\DjSettings;
use App\Services\Authorisation\Enums\DjPermission;
use App\Services\Authorisation\Enums\SettingsPermission;
use App\Services\Cms\Api\ContentVersion;
use Carbon\CarbonImmutable;

require_once __DIR__.'/helpers.php';

beforeEach(function () {
    config(['dj.history.gig_gap_minutes' => 60]);
    $settings = app(DjSettings::class);
    $settings->default_timezone = 'Europe/London';
    $settings->save();

    $this->user = mcpUser($this);
    $this->token = mcpToken($this->user, [ApiTokenAbility::McpDjHistory]);
});

/**
 * A session running for the given minutes from the given time (UTC)
 *
 * @param  array<string, mixed>  $attributes
 */
function mcpHistorySession(string $startedAt, int $minutes = 60, array $attributes = []): HistorySession
{
    $start = CarbonImmutable::parse($startedAt, 'UTC');

    return HistorySession::factory()->create(['started_at' => $start, 'ended_at' => $start->addMinutes($minutes), ...$attributes]);
}

/**
 * Calls a tool on the DJ server
 *
 * @param  array<string, mixed>  $arguments
 * @return array<string, mixed>
 */
function djCall(mixed $test, string $tool, array $arguments = []): array
{
    return mcpCall($test, $test->token, $tool, $arguments, 'api.mcp.dj');
}

test('the DJ server lists the history tools for a token with the ability, and the content server doesn\'t', function () {
    expect(mcpToolNames($this, $this->token, 'api.mcp.dj'))->toBe([
        'add_manual_play', 'create_gig', 'create_gig_from_sessions', 'get_gig', 'get_gig_stats', 'get_history_session', 'get_top_played',
        'link_sessions', 'list_gigs', 'list_history_sessions', 'remove_manual_play', 'set_sessions_in_stats',
        'suggest_gig_links', 'suggest_new_gigs', 'unlink_sessions', 'update_gig',
    ])
        ->and(mcpToolNames($this, $this->token))->toBe([])
        ->and(mcpToolNames($this, mcpToken($this->user, [ApiTokenAbility::McpCmsRead]), 'api.mcp.dj'))->toBe([]);
});

test('a user who can only view gigs gets the read tools, and none without the DJ module', function () {
    $viewer = $this->createUserWithPermissions([SettingsPermission::ManageApiTokens, DjPermission::ViewGigs]);

    expect(mcpToolNames($this, mcpToken($viewer, [ApiTokenAbility::McpDjHistory]), 'api.mcp.dj'))->toBe([
        'get_gig', 'get_history_session', 'list_gigs', 'list_history_sessions', 'suggest_gig_links', 'suggest_new_gigs',
    ]);

    tenant()->update(['modules' => [TenantModule::Cms]]);

    expect(mcpToolNames($this, $this->token, 'api.mcp.dj'))->toBe([]);
});

test('sessions close together are suggested as a new gig, which is created from them and refreshes the DJ API', function () {
    $first = mcpHistorySession('2026-08-01 20:00', 180);
    $relaunch = mcpHistorySession('2026-08-01 23:30', 60);
    $version = ContentVersion::for(ContentScope::Dj)->current();

    $suggestion = djCall($this, 'suggest_new_gigs')['structuredContent']['suggestions'][0];

    expect($suggestion['session_ids'])->toBe([$first->id, $relaunch->id]);

    $result = djCall($this, 'create_gig_from_sessions', ['session_ids' => $suggestion['session_ids'], 'name' => 'Warehouse Party']);

    $gig = Gig::sole();
    expect($result['isError'])->toBeFalse()
        ->and($gig->name)->toBe('Warehouse Party')
        ->and($gig->starts_at->equalTo($first->started_at))->toBeTrue()
        ->and($gig->ends_at->equalTo($relaunch->ended_at))->toBeTrue()
        ->and($gig->timezone)->toBe('Europe/London')
        ->and($gig->historySessions()->pluck('id')->sort()->values()->all())->toBe([$first->id, $relaunch->id])
        ->and(ContentVersion::for(ContentScope::Dj)->current())->not->toBe($version)
        ->and(djCall($this, 'suggest_new_gigs')['structuredContent']['suggestions'])->toBe([]);

    $log = McpAuditLog::query()->where('tool', 'create_gig_from_sessions')->sole();
    expect($log->outcome)->toBe(McpOutcome::Success)
        ->and($log->target_type)->toBe('gig')
        ->and($log->changes["gig_id.{$first->id}"])->toEqual(['before' => null, 'after' => $gig->id]);
});

test('a session played during a gig is suggested as a link, and can be linked and unlinked', function () {
    $gig = Gig::factory()->create(['starts_at' => '2026-08-05 19:00', 'ends_at' => '2026-08-05 23:00']);
    $during = mcpHistorySession('2026-08-05 20:00');

    $suggestion = djCall($this, 'suggest_gig_links')['structuredContent']['suggestions'][0];

    expect($suggestion['session']['id'])->toBe($during->id)
        ->and($suggestion['gig']['id'])->toBe($gig->id);

    expect(djCall($this, 'link_sessions', ['session_ids' => [$during->id], 'gig_id' => $gig->id])['isError'])->toBeFalse()
        ->and($during->fresh()->gig_id)->toBe($gig->id);

    expect(djCall($this, 'unlink_sessions', ['session_ids' => [$during->id]])['isError'])->toBeFalse()
        ->and($during->fresh()->gig_id)->toBeNull();
});

test('sessions left out of stats are no longer suggested', function () {
    $practice = mcpHistorySession('2026-08-01 20:00');

    djCall($this, 'set_sessions_in_stats', ['session_ids' => [$practice->id], 'include_in_stats' => false]);

    expect($practice->fresh()->include_in_stats)->toBeFalse()
        ->and(djCall($this, 'suggest_new_gigs')['structuredContent']['suggestions'])->toBe([]);
});

test('sessions are listed by link and day in the DJ\'s timezone, and a session shows its plays', function () {
    $gig = Gig::factory()->create(['starts_at' => '2026-07-01 19:00', 'ends_at' => '2026-07-01 23:00']);
    mcpHistorySession('2026-07-01 20:00', attributes: ['gig_id' => $gig->id]);
    // 00:30 in London on 2 August
    $afterMidnight = mcpHistorySession('2026-08-01 23:30');
    mcpHistorySession('2026-07-20 20:00');
    HistoryPlay::factory()->for($afterMidnight, 'session')->create(['position' => 1, 'played_at' => '2026-08-01 23:31']);

    $listed = djCall($this, 'list_history_sessions', ['linked' => 'unlinked', 'from' => '2026-08-02'])['structuredContent'];

    expect($listed['timezone'])->toBe('Europe/London')
        ->and(array_column($listed['sessions'], 'id'))->toBe([$afterMidnight->id])
        ->and(array_column(djCall($this, 'list_history_sessions', ['gig_id' => $gig->id])['structuredContent']['sessions'], 'gig'))->toHaveCount(1);

    $session = djCall($this, 'get_history_session', ['id' => $afterMidnight->id])['structuredContent'];

    expect($session['session']['plays_count'])->toBe(1)
        ->and($session['plays'])->toHaveCount(1)
        ->and(djCall($this, 'get_history_session', ['id' => 999_999])['isError'])->toBeTrue();
});

test('linking validates like the admin, and changes nothing when it fails', function () {
    $session = mcpHistorySession('2026-08-01 20:00');

    $missingGig = djCall($this, 'link_sessions', ['session_ids' => [$session->id]]);
    $unknownSession = djCall($this, 'link_sessions', ['session_ids' => [999_999], 'gig_id' => Gig::factory()->create()->id]);

    expect($missingGig['isError'])->toBeTrue()
        ->and($unknownSession['isError'])->toBeTrue()
        ->and($session->fresh()->gig_id)->toBeNull()
        ->and(McpAuditLog::query()->where('outcome', McpOutcome::Invalid)->count())->toBe(2);
});

test('a user who can only view gigs can\'t call the linking tools', function () {
    $viewer = $this->createUserWithPermissions([SettingsPermission::ManageApiTokens, DjPermission::ViewGigs]);
    $session = mcpHistorySession('2026-08-01 20:00');

    $result = mcpCall($this, mcpToken($viewer, [ApiTokenAbility::McpDjHistory]), 'create_gig_from_sessions', ['session_ids' => [$session->id]], 'api.mcp.dj');

    expect($result)->toHaveKey('error')
        ->and(Gig::count())->toBe(0);
});

test('a gig\'s details are filled in, keeping its times, request settings and website details, even when its timezone changes', function () {
    $gig = Gig::factory()->withWebsiteDetails()->create([
        'name' => 'Set on 1 Aug 2026',
        'venue' => null,
        'starts_at' => '2026-08-01 20:00',
        'ends_at' => '2026-08-02 01:00',
        'timezone' => 'Europe/London',
        'request_settings' => ['allow_upvotes' => false],
    ]);

    $result = djCall($this, 'update_gig', ['id' => $gig->id, 'name' => 'Warehouse Party', 'venue' => 'The Warehouse', 'timezone' => 'Europe/Berlin']);

    $gig->refresh();
    expect($result['isError'])->toBeFalse()
        ->and($gig->name)->toBe('Warehouse Party')
        ->and($gig->venue)->toBe('The Warehouse')
        ->and($gig->timezone)->toBe('Europe/Berlin')
        ->and($gig->starts_at->equalTo(CarbonImmutable::parse('2026-08-01 20:00', 'UTC')))->toBeTrue()
        ->and($gig->ends_at->equalTo(CarbonImmutable::parse('2026-08-02 01:00', 'UTC')))->toBeTrue()
        ->and($gig->request_settings->allow_upvotes)->toBeFalse()
        ->and($gig->is_listed)->toBeTrue()
        ->and($gig->tags)->toBe(['Afro House', 'R&B', 'Hip-Hop'])
        ->and($gig->end_time_label)->toBe('Late')
        ->and(McpAuditLog::query()->where('tool', 'update_gig')->sole()->changes)->toHaveKeys(['name', 'venue', 'timezone']);

    $invalid = djCall($this, 'update_gig', ['id' => $gig->id, 'name' => '', 'timezone' => 'Mars/Olympus']);

    expect($invalid['isError'])->toBeTrue()
        ->and($gig->fresh()->name)->toBe('Warehouse Party');
});

test('a gig is created on its own clock, listed with the default tag set\'s tags, and refreshes the DJ API', function () {
    TagSet::factory()->default()->create(['tags' => ['Afro House', 'R&B']]);
    $same = Gig::factory()->between(CarbonImmutable::parse('2026-12-19 19:00', 'UTC'), CarbonImmutable::parse('2026-12-19 22:00', 'UTC'))->create(['name' => 'Already added']);
    $version = ContentVersion::for(ContentScope::Dj)->current();

    $result = djCall($this, 'create_gig', [
        'name' => 'Moss & Field x Blame Frida',
        'venue' => 'Blame Frida',
        'starts_at' => '2026-12-19T18:30',
        'ends_at' => '2026-12-20T01:00',
        'end_time_label' => 'Late',
    ]);

    $gig = Gig::query()->whereKeyNot($same->id)->sole();
    expect($result['isError'])->toBeFalse()
        ->and($gig->timezone)->toBe('Europe/London')
        ->and($gig->starts_at->toIso8601String())->toBe('2026-12-19T18:30:00+00:00')
        ->and($gig->is_listed)->toBeTrue()
        ->and($gig->tags)->toBe(['Afro House', 'R&B'])
        ->and($gig->end_time_label)->toBe('Late')
        ->and($gig->request_settings)->toBeNull()
        ->and($result['structuredContent']['overlaps'])->toBe([['id' => $same->id, 'name' => 'Already added', 'starts_at' => '2026-12-19T19:00:00+00:00']])
        ->and(ContentVersion::for(ContentScope::Dj)->current())->not->toBe($version)
        ->and(McpAuditLog::query()->where('tool', 'create_gig')->sole()->target_id)->toBe($gig->id);
});

test('a created gig can be left off the website, with its own tags and timezone', function () {
    TagSet::factory()->default()->create();

    djCall($this, 'create_gig', [
        'name' => 'Birthday Party',
        'timezone' => 'Europe/Berlin',
        'starts_at' => '2026-12-19T19:00',
        'ends_at' => '2026-12-19T23:00',
        'is_listed' => false,
        'tags' => [],
    ]);

    expect(Gig::sole())
        ->is_listed->toBeFalse()
        ->tags->toBeNull()
        ->starts_at->toIso8601String()->toBe('2026-12-19T18:00:00+00:00');
});

test('a gig isn\'t created from invalid details', function (array $arguments) {
    $result = djCall($this, 'create_gig', ['name' => 'Fabric', 'starts_at' => '2026-12-19T22:00', 'ends_at' => '2026-12-20T04:00', ...$arguments]);

    expect($result['isError'])->toBeTrue()
        ->and(Gig::count())->toBe(0);
})->with([
    'ending before it starts' => [['ends_at' => '2026-12-19T21:00']],
    'a time in another format' => [['starts_at' => '19/12/2026 22:00']],
    'a button link that isn\'t a web address' => [['link_url' => 'not a link']],
    'no name' => [['name' => '']],
]);

test('a gig\'s times and website details can be changed, leaving the rest as it was', function () {
    $gig = Gig::factory()->withWebsiteDetails()->create([
        'venue' => 'The Carlton',
        'starts_at' => '2026-12-19 19:00',
        'ends_at' => '2026-12-20 00:00',
        'timezone' => 'Europe/London',
    ]);

    $result = djCall($this, 'update_gig', [
        'id' => $gig->id,
        'starts_at' => '2026-12-19T18:30',
        'ends_at' => '2026-12-20T01:00',
        'is_listed' => false,
        'tags' => ['Pop'],
        'link_url' => null,
        'link_label' => null,
    ]);

    $gig->refresh();
    expect($result['isError'])->toBeFalse()
        ->and($gig->starts_at->toIso8601String())->toBe('2026-12-19T18:30:00+00:00')
        ->and($gig->ends_at->toIso8601String())->toBe('2026-12-20T01:00:00+00:00')
        ->and($gig->is_listed)->toBeFalse()
        ->and($gig->tags)->toBe(['Pop'])
        ->and($gig->link_url)->toBeNull()
        ->and($gig->venue)->toBe('The Carlton')
        ->and($gig->end_time_label)->toBe('Late')
        ->and(McpAuditLog::query()->where('tool', 'update_gig')->sole()->changes)->toHaveKeys(['starts_at', 'ends_at', 'is_listed', 'tags', 'link_url', 'link_label'])
        ->and(djCall($this, 'get_gig', ['id' => $gig->id])['structuredContent']['gig'])->toMatchArray(['is_listed' => false, 'tags' => ['Pop'], 'end_time_label' => 'Late']);
});
