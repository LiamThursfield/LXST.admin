<?php

namespace App\Mcp\Tools\Dj;

use App\Enums\Dj\HistorySource;
use App\Mcp\Support\ToolCall;
use App\Mcp\Support\ToolRefused;
use App\Mcp\Tools\Dj\Concerns\IsHistoryTool;
use App\Mcp\Tools\McpTool;
use App\Models\Dj\Gig;
use App\Models\Dj\HistoryPlay;
use App\Models\User;
use App\Services\Dj\HistoryLinker;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;

class RemoveManualPlay extends McpTool
{
    use IsHistoryTool;

    protected string $name = 'remove_manual_play';

    protected string $description = 'Removes a play added by hand from a gig, e.g. one added by mistake. Imported plays can\'t be removed, as they come back on the next import: unlink their session instead.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'gig_id' => $schema->integer()->required(),
            'play_id' => $schema->integer()->required()->description('The play\'s id, from get_gig'),
        ];
    }

    protected function userCan(User $user): bool
    {
        return $user->can('viewAny', Gig::class) && $user->can('create', Gig::class);
    }

    protected function changesContent(): bool
    {
        return true;
    }

    protected function run(Request $request, User $user, ToolCall $call): Response|ResponseFactory
    {
        $gig = Gig::query()->find((int) $request->get('gig_id')) ?? throw new ToolRefused(__('mcp.errors.not_found', ['type' => 'gig']));
        $call->target('gig', $gig);

        $play = HistoryPlay::query()->with(['session', 'song'])->find((int) $request->get('play_id'));

        if ($play === null || $play->session->gig_id !== $gig->id) {
            throw new ToolRefused(__('mcp.errors.not_found', ['type' => 'play on this gig']));
        }

        if ($play->session->source !== HistorySource::Manual) {
            throw new ToolRefused(__('mcp.errors.imported_play'));
        }

        $call->changed(['play_id' => $play->id, 'song' => $play->song?->title], ['play_id' => null, 'song' => null]);
        app(HistoryLinker::class)->removeManualPlay($play);

        return $this->result(['removed' => true]);
    }
}
