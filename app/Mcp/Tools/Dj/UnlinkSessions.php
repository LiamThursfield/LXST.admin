<?php

namespace App\Mcp\Tools\Dj;

use App\Mcp\Support\ToolCall;
use App\Mcp\Tools\Dj\Concerns\ChangesSessions;
use App\Mcp\Tools\Dj\Concerns\IsHistoryTool;
use App\Mcp\Tools\McpTool;
use App\Models\Dj\HistorySession;
use App\Models\User;
use App\Services\Dj\HistoryLinker;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[IsIdempotent]
class UnlinkSessions extends McpTool
{
    use ChangesSessions;
    use IsHistoryTool;

    protected string $name = 'unlink_sessions';

    protected string $description = 'Unlinks history sessions from their gigs, e.g. a session linked to the wrong gig. Their plays are kept, and the gig no longer shows them.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'session_ids' => $this->sessionIdsSchema($schema),
        ];
    }

    protected function userCan(User $user): bool
    {
        return $user->can('viewAny', HistorySession::class) && $user->can('update', HistorySession::class);
    }

    protected function changesContent(): bool
    {
        return true;
    }

    protected function run(Request $request, User $user, ToolCall $call): Response|ResponseFactory
    {
        $sessions = $this->bulkRequest($request, $user, 'admin.dj.history.bulk.unlink')->sessions();

        $before = $this->snapshot($sessions, 'gig_id');
        app(HistoryLinker::class)->unlink($sessions);
        $call->changed($before, $this->snapshot($sessions, 'gig_id'));

        return $this->result(['sessions' => $this->freshSessions($sessions)]);
    }
}
