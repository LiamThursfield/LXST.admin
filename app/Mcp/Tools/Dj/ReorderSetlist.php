<?php

namespace App\Mcp\Tools\Dj;

use App\Mcp\Support\ToolCall;
use App\Mcp\Tools\Dj\Concerns\IsSetlistTool;
use App\Mcp\Tools\McpTool;
use App\Models\Dj\SongList;
use App\Models\User;
use App\Services\Dj\SongLists;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Gate;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[IsIdempotent]
class ReorderSetlist extends McpTool
{
    use IsSetlistTool;

    protected string $name = 'reorder_setlist';

    protected string $description = 'Puts a setlist\'s songs in the order given, by their ids from get_setlist. Songs left out keep their order, after the ones given. The order is the running order, which check_setlist rates.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'setlist_id' => $schema->integer()->required(),
            'item_ids' => $schema->array()->items($schema->integer())->min(1)->max(2000)->required(),
        ];
    }

    protected function userCan(User $user): bool
    {
        return $user->can('viewAny', SongList::class) && $user->can('create', SongList::class);
    }

    protected function changesContent(): bool
    {
        return true;
    }

    protected function run(Request $request, User $user, ToolCall $call): Response|ResponseFactory
    {
        $setlist = $this->findSetlist((int) $request->get('setlist_id'));
        $call->target('setlist', $setlist);
        Gate::forUser($user)->authorize('update', $setlist);

        /** @var list<int> $ids */
        $ids = array_map('intval', $request->validate([
            'item_ids' => ['required', 'array', 'min:1', 'max:2000'],
            'item_ids.*' => ['integer'],
        ])['item_ids']);

        $before = $setlist->items()->pluck('id')->all();
        app(SongLists::class)->reorder($setlist, $ids);
        $call->changed(['order' => $before], ['order' => $setlist->items()->pluck('id')->all()]);

        return $this->result(['setlist' => $this->setlistDetail($setlist)]);
    }
}
