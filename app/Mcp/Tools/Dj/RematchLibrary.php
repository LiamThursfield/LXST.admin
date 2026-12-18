<?php

namespace App\Mcp\Tools\Dj;

use App\Enums\Api\ApiTokenAbility;
use App\Mcp\Support\ToolCall;
use App\Mcp\Tools\Dj\Concerns\IsMatchingTool;
use App\Mcp\Tools\McpTool;
use App\Models\Dj\CanonicalTrack;
use App\Models\User;
use App\Services\Dj\Matching\CanonicalRematcher;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[IsDestructive]
class RematchLibrary extends McpTool
{
    use IsMatchingTool;

    protected string $name = 'rematch_library';

    protected string $description = 'Runs the automatic matching rules over everything already imported, as after an import: merges unverified songs and artists whose names match by the rules, and counts unmatched tracks as songs. Verified records are never merged away or renamed, though duplicates can be merged into them. Merges can\'t be undone, so run it when list_match_suggestions says needs_rematch, or when the user asks.';

    public function ability(): ApiTokenAbility
    {
        return ApiTokenAbility::McpDjMerge;
    }

    protected function userCan(User $user): bool
    {
        return $user->can('viewAny', CanonicalTrack::class) && $user->can('update', CanonicalTrack::class);
    }

    protected function changesContent(): bool
    {
        return true;
    }

    protected function run(Request $request, User $user, ToolCall $call): Response|ResponseFactory
    {
        $counts = app(CanonicalRematcher::class)->run();
        $call->changed(array_map(fn () => 0, $counts), $counts);

        return $this->result($counts);
    }
}
