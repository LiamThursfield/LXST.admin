<?php

namespace App\Mcp\Tools\Dj;

use App\Http\Resources\Tenant\Admin\Dj\PlayedTrackResource;
use App\Mcp\Support\ToolCall;
use App\Mcp\Support\ToolRefused;
use App\Mcp\Tools\Dj\Concerns\IsHistoryTool;
use App\Mcp\Tools\McpTool;
use App\Models\Dj\HistoryPlay;
use App\Models\Dj\HistorySession;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class GetHistorySession extends McpTool
{
    use IsHistoryTool;

    protected string $name = 'get_history_session';

    protected string $description = 'A play history session with every track it played, in order, e.g. to tell a gig from practice at home.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required(),
        ];
    }

    protected function userCan(User $user): bool
    {
        return $user->can('viewAny', HistorySession::class);
    }

    protected function run(Request $request, User $user, ToolCall $call): Response|ResponseFactory
    {
        $validated = $request->validate(['id' => ['required', 'integer']]);

        $session = HistorySession::query()->with(['gig', 'library'])->withCount('plays')->find((int) $validated['id']);

        if (! $session instanceof HistorySession) {
            throw new ToolRefused(__('mcp.errors.not_found', ['type' => 'history session']));
        }

        $call->target('history_session', $session);

        $plays = $session->plays()->with(['session', 'song.artist', 'track.artist', 'track.canonicalTrack'])->get();

        return $this->result([
            'session' => $this->sessionData($session),
            'plays' => $plays->map(fn (HistoryPlay $play) => (new PlayedTrackResource($play))->resolve())->all(),
        ]);
    }
}
