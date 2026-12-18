<?php

namespace App\Mcp\Tools\Dj;

use App\Mcp\Support\ToolCall;
use App\Mcp\Tools\Dj\Concerns\IsHistoryTool;
use App\Mcp\Tools\McpTool;
use App\Models\Dj\HistorySession;
use App\Models\User;
use App\Services\Dj\HistoryLinker;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Collection;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class SuggestNewGigs extends McpTool
{
    use IsHistoryTool;

    protected string $name = 'suggest_new_gigs';

    protected string $description = 'Unlinked history sessions close together, grouped as gigs that don\'t exist yet, newest first. Rekordbox starts a new session whenever it\'s relaunched, so one gig is often several sessions. Make each into a gig with create_gig_from_sessions, or leave practice out with set_sessions_in_stats.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'limit' => $schema->integer()->min(1)->max(50)->default(20),
        ];
    }

    protected function userCan(User $user): bool
    {
        return $user->can('viewAny', HistorySession::class);
    }

    protected function run(Request $request, User $user, ToolCall $call): Response|ResponseFactory
    {
        $validated = $request->validate(['limit' => ['nullable', 'integer', 'min:1', 'max:50']]);

        $groups = app(HistoryLinker::class)->suggestedGigs((int) ($validated['limit'] ?? 20));

        return $this->result([
            'suggestions' => $groups->map(function (Collection $sessions): array {
                $sessions->load(['gig', 'library']);

                return [
                    'session_ids' => $sessions->modelKeys(),
                    'started_at' => $sessions->first()?->started_at?->toIso8601String(),
                    'ended_at' => $sessions->last()?->ended_at?->toIso8601String(),
                    'plays_count' => (int) $sessions->sum('plays_count'),
                    'sessions' => $sessions->map(fn (HistorySession $session) => $this->sessionData($session))->all(),
                ];
            })->all(),
        ]);
    }
}
