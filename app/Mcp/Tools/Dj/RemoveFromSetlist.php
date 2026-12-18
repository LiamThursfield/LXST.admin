<?php

namespace App\Mcp\Tools\Dj;

use App\Mcp\Support\ToolCall;
use App\Mcp\Support\ToolRefused;
use App\Mcp\Tools\Dj\Concerns\IsSetlistTool;
use App\Mcp\Tools\McpTool;
use App\Models\Dj\SongList;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Gate;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;

class RemoveFromSetlist extends McpTool
{
    use IsSetlistTool;

    protected string $name = 'remove_from_setlist';

    protected string $description = 'Removes a song from a setlist, e.g. one added by mistake. Songs guests added with a guest pass can only be removed by a person in the admin; change their type instead.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'setlist_id' => $schema->integer()->required(),
            'item_id' => $schema->integer()->required()->description('The song\'s id on the setlist, from get_setlist'),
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
        $item = $this->findItem($setlist, (int) $request->get('item_id'))->load('song.artist');

        if ($item->guest_pass_id !== null) {
            throw new ToolRefused(__('mcp.errors.guest_setlist_item'));
        }

        $call->changed(['removed' => null], ['removed' => trim(($item->artist() ?? '').' – '.$item->title(), ' –')]);
        $item->delete();

        return $this->result(['setlist' => $this->setlistDetail($setlist)]);
    }
}
