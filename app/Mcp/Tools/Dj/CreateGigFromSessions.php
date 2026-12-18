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

class CreateGigFromSessions extends McpTool
{
    use ChangesSessions;
    use IsHistoryTool;

    protected string $name = 'create_gig_from_sessions';

    protected string $description = 'Creates a gig running from the sessions\' first play to their last, in the DJ\'s default timezone, and links the sessions to it. A person can add the venue and other details in the admin.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'session_ids' => $this->sessionIdsSchema($schema),
            'name' => $schema->string()->max(255)->description('The gig\'s name, e.g. the venue or event. Defaults to "Set on {date}".'),
        ];
    }

    protected function userCan(User $user): bool
    {
        return $user->can('viewAny', HistorySession::class)
            && $user->can('update', HistorySession::class)
            && $user->can('create', Gig::class);
    }

    protected function changesContent(): bool
    {
        return true;
    }

    protected function run(Request $request, User $user, ToolCall $call): Response|ResponseFactory
    {
        $bulk = $this->bulkRequest($request, $user, 'admin.dj.history.bulk.create-gig', ['name']);
        $sessions = $bulk->sessions();

        $before = $this->snapshot($sessions, 'gig_id');
        $gig = app(HistoryLinker::class)->createGig($sessions, $bulk->validated('name'));
        $call->target('gig', $gig);
        $call->changed($before, $this->snapshot($sessions, 'gig_id'));

        return $this->result([
            'gig' => [
                'id' => $gig->id,
                'name' => $gig->name,
                'starts_at' => $gig->starts_at->toIso8601String(),
                'ends_at' => $gig->ends_at->toIso8601String(),
                'timezone' => $gig->timezone,
                'url' => route('admin.dj.gigs.edit', $gig),
            ],
            'sessions' => $this->freshSessions($sessions),
        ]);
    }
}
