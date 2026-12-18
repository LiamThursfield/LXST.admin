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
class SetSessionsInStats extends McpTool
{
    use ChangesSessions;
    use IsHistoryTool;

    protected string $name = 'set_sessions_in_stats';

    protected string $description = 'Sets whether stats count history sessions. Leave practice and other sessions that weren\'t gigs out, which also stops them being suggested.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'session_ids' => $this->sessionIdsSchema($schema),
            'include_in_stats' => $schema->boolean()->required(),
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
        $bulk = $this->bulkRequest($request, $user, 'admin.dj.history.bulk.stats', ['include_in_stats']);
        $sessions = $bulk->sessions();

        $before = $this->snapshot($sessions, 'include_in_stats');
        app(HistoryLinker::class)->setIncludeInStats($sessions, $bulk->boolean('include_in_stats'));
        $call->changed($before, $this->snapshot($sessions, 'include_in_stats'));

        return $this->result(['sessions' => $this->freshSessions($sessions)]);
    }
}
