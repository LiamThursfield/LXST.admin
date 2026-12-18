<?php

namespace App\Mcp\Tools\Dj;

use App\Mcp\Support\ToolCall;
use App\Mcp\Tools\Dj\Concerns\ChangesSessions;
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
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[IsIdempotent]
class LinkSessions extends McpTool
{
    use ChangesSessions;
    use IsHistoryTool;

    protected string $name = 'link_sessions';

    protected string $description = 'Links history sessions to a gig, so the gig shows what they played. Sessions already linked to another gig move to this one.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'session_ids' => $this->sessionIdsSchema($schema),
            'gig_id' => $schema->integer()->required(),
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
        $bulk = $this->bulkRequest($request, $user, 'admin.dj.history.bulk.link', ['gig_id']);
        $gig = Gig::query()->findOrFail((int) $bulk->validated('gig_id'));
        $sessions = $bulk->sessions();
        $call->target('gig', $gig);

        $before = $this->snapshot($sessions, 'gig_id');
        app(HistoryLinker::class)->link($sessions, $gig);
        $call->changed($before, $this->snapshot($sessions, 'gig_id'));

        return $this->result([
            'gig' => ['id' => $gig->id, 'name' => $gig->name, 'url' => route('admin.dj.gigs.edit', $gig)],
            'sessions' => $this->freshSessions($sessions),
        ]);
    }
}
