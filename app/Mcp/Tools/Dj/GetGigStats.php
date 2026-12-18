<?php

namespace App\Mcp\Tools\Dj;

use App\Http\Queries\Tenant\Admin\Dj\GigStatsQuery;
use App\Mcp\Support\ToolCall;
use App\Mcp\Support\ToolRefused;
use App\Mcp\Tools\Dj\Concerns\IsHistoryTool;
use App\Mcp\Tools\McpTool;
use App\Models\Dj\Gig;
use App\Models\User;
use App\Services\Authorisation\Enums\DjPermission;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class GetGigStats extends McpTool
{
    use IsHistoryTool;

    protected string $name = 'get_gig_stats';

    protected string $description = 'A gig\'s stats, as on its stats page: plays and songs played, BPM range, keys, requests received and their statuses, the most requested songs, and requested songs not in the library (to buy).';

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required(),
        ];
    }

    protected function userCan(User $user): bool
    {
        return $user->can('viewAny', Gig::class) && $user->can(DjPermission::ViewStats);
    }

    protected function run(Request $request, User $user, ToolCall $call): Response|ResponseFactory
    {
        $validated = $request->validate(['id' => ['required', 'integer']]);
        $gig = Gig::query()->find((int) $validated['id']) ?? throw new ToolRefused(__('mcp.errors.not_found', ['type' => 'gig']));
        $call->target('gig', $gig);

        $stats = app(GigStatsQuery::class)->handle($gig);

        return $this->result([
            'gig' => ['id' => $gig->id, 'name' => $gig->name, 'timezone' => $gig->timezone],
            // The BPM of every play is for the page's chart; its range says enough here
            'stats' => [...$stats, 'bpm' => Arr::except($stats['bpm'], 'series')],
        ]);
    }
}
