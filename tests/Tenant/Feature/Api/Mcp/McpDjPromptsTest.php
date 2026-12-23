<?php

use App\Enums\Api\ApiTokenAbility;
use App\Services\Authorisation\Enums\SettingsPermission;

require_once __DIR__.'/helpers.php';

beforeEach(function () {
    $this->user = mcpUser($this);
});

/**
 * The names of the prompts the token sees on the DJ server
 *
 * @return list<string>
 */
function djPromptNames(mixed $test, string $token): array
{
    return collect(mcpRequest($test, $token, 'prompts/list', server: 'api.mcp.dj')->assertOk()->json('result.prompts'))->pluck('name')->sort()->values()->all();
}

/**
 * Gets a prompt from the DJ server: its first message's text, or the JSON-RPC error
 *
 * @param  array<string, mixed>  $arguments
 * @return array{text: string|null, error: array<string, mixed>|null}
 */
function djPrompt(mixed $test, string $token, string $prompt, array $arguments = []): array
{
    $response = mcpRequest($test, $token, 'prompts/get', ['name' => $prompt, 'arguments' => (object) $arguments], 'api.mcp.dj');

    return ['text' => $response->json('result.messages.0.content.text'), 'error' => $response->json('error')];
}

test('prompts are only listed when the token can use the tools they need', function (array $abilities, array $prompts) {
    expect(djPromptNames($this, mcpToken($this->user, $abilities)))->toBe($prompts);
})->with([
    'every ability' => [ApiTokenAbility::mcp(), ['gig_recap', 'match_gigs', 'plan_setlist', 'review_requests', 'tag_library', 'tidy_songs']],
    'requests' => [[ApiTokenAbility::McpDjRequests], ['review_requests']],
    'history' => [[ApiTokenAbility::McpDjHistory], ['gig_recap', 'match_gigs']],
    'matching' => [[ApiTokenAbility::McpDjMatching], ['tidy_songs']],
    'tags' => [[ApiTokenAbility::McpDjTags], ['tag_library']],
    'setlists without matching' => [[ApiTokenAbility::McpDjSetlists], []],
    'setlists and matching' => [[ApiTokenAbility::McpDjSetlists, ApiTokenAbility::McpDjMatching], ['plan_setlist', 'tidy_songs']],
]);

test('prompts are not listed for a user without the permissions', function () {
    $viewer = $this->createUserWithPermissions([SettingsPermission::ManageApiTokens]);

    expect(djPromptNames($this, mcpToken($viewer, ApiTokenAbility::mcp())))->toBe([]);
});

test('a prompt the token can\'t use can\'t be got', function () {
    $prompt = djPrompt($this, mcpToken($this->user, [ApiTokenAbility::McpDjHistory]), 'plan_setlist', ['brief' => 'Wedding']);

    expect($prompt['text'])->toBeNull()
        ->and($prompt['error'])->not->toBeNull();
});

test('prompts only mention optional tools the token can use', function () {
    $withMerge = djPrompt($this, mcpToken($this->user, [ApiTokenAbility::McpDjMatching, ApiTokenAbility::McpDjMerge]), 'tidy_songs')['text'];
    $withoutMerge = djPrompt($this, mcpToken($this->user, [ApiTokenAbility::McpDjMatching]), 'tidy_songs')['text'];
    $recapWithSetlists = djPrompt($this, mcpToken($this->user, [ApiTokenAbility::McpDjHistory, ApiTokenAbility::McpDjSetlists]), 'gig_recap')['text'];
    $recapWithoutSetlists = djPrompt($this, mcpToken($this->user, [ApiTokenAbility::McpDjHistory]), 'gig_recap')['text'];

    expect($withMerge)->toContain('merge_songs')
        ->and($withoutMerge)->not->toContain('merge_songs')
        ->and($withoutMerge)->toContain('in the admin')
        ->and($recapWithSetlists)->toContain('get_setlist')
        ->and($recapWithoutSetlists)->not->toContain('get_setlist');
});

test('prompt arguments are validated and used', function () {
    $token = mcpToken($this->user, ApiTokenAbility::mcp());

    expect(djPrompt($this, $token, 'match_gigs', ['since' => '2026-11-01'])['text'])->toContain('on or after 2026-11-01')
        ->and(djPrompt($this, $token, 'match_gigs')['text'])->toContain('whenever they were played')
        ->and(djPrompt($this, $token, 'match_gigs', ['since' => 'last week'])['error'])->not->toBeNull()
        ->and(djPrompt($this, $token, 'plan_setlist', ['brief' => 'Wedding, first dance is Perfect'])['text'])->toContain('Wedding, first dance is Perfect')
        ->and(djPrompt($this, $token, 'plan_setlist')['error'])->not->toBeNull()
        ->and(djPrompt($this, $token, 'tag_library', ['notes' => 'Energy 5 is rare'])['text'])->toContain('Energy 5 is rare')
        ->and(djPrompt($this, $token, 'tag_library')['text'])->toContain('Skip it if you don\'t recognise the recording')->not->toContain('My notes')
        ->and(djPrompt($this, $token, 'gig_recap', ['gig' => 'Ministry'])['text'])->toContain('"Ministry"');
});
