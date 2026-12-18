<?php

namespace App\Mcp\Tools\Dj;

use App\Enums\Dj\HistorySource;
use App\Mcp\Support\ToolCall;
use App\Mcp\Tools\Dj\Concerns\IsHistoryTool;
use App\Mcp\Tools\McpTool;
use App\Models\Dj\Gig;
use App\Models\Dj\HistorySession;
use App\Models\User;
use App\Services\Dj\HistoryLinker;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class SuggestGigLinks extends McpTool
{
    use IsHistoryTool;

    protected string $name = 'suggest_gig_links';

    protected string $description = 'Unlinked history sessions played during an existing gig, newest first, to link with link_sessions. When the gig has live plays, linking an imported session hides the live plays it covers, so the set isn\'t listed twice.';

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

        $suggestions = app(HistoryLinker::class)->suggestedLinks((int) ($validated['limit'] ?? 20));

        return $this->result([
            'suggestions' => $suggestions->map(function (array $suggestion): array {
                /** @var HistorySession $session */
                $session = $suggestion['session'];
                /** @var Gig $gig */
                $gig = $suggestion['gig'];
                $session->load(['gig', 'library']);

                return [
                    'session' => $this->sessionData($session),
                    'gig' => [
                        'id' => $gig->id,
                        'name' => $gig->name,
                        'starts_at' => $gig->starts_at->toIso8601String(),
                        'ends_at' => $gig->ends_at->toIso8601String(),
                        'timezone' => $gig->timezone,
                        'has_live_plays' => $gig->historySessions()->where('source', HistorySource::Cli)->exists(),
                    ],
                ];
            })->all(),
        ]);
    }
}
