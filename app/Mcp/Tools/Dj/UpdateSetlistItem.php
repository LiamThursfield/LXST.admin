<?php

namespace App\Mcp\Tools\Dj;

use App\Enums\Dj\SetlistSongType;
use App\Mcp\Support\ToolCall;
use App\Mcp\Tools\Dj\Concerns\IsSetlistTool;
use App\Mcp\Tools\McpTool;
use App\Models\Dj\LibraryTrack;
use App\Models\Dj\SongList;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[IsIdempotent]
class UpdateSetlistItem extends McpTool
{
    use IsSetlistTool;

    protected string $name = 'update_setlist_item';

    protected string $description = 'Changes a setlist song\'s type or note, or which copy of it to use. Only what you send changes.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'setlist_id' => $schema->integer()->required(),
            'item_id' => $schema->integer()->required()->description('The song\'s id on the setlist, from get_setlist'),
            'type' => $schema->string()->enum(array_column(SetlistSongType::cases(), 'value')),
            'note' => $schema->string()->max(1000)->nullable(),
            'library_track_id' => $schema->integer()->nullable()->description('Which copy of the song to use, from its copies in get_setlist. Null goes back to the most played.'),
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
        $item = $this->findItem($setlist, (int) $request->get('item_id'));

        $validated = $request->validate([
            'type' => ['sometimes', 'required', Rule::enum(SetlistSongType::class)],
            'note' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'library_track_id' => ['sometimes', 'nullable', 'integer', LibraryTrack::copyRule($item->canonical_track_id)],
        ]);

        $before = ['type' => $item->type?->value, 'note' => $item->note, 'library_track_id' => $item->library_track_id];
        $item->update($validated);
        $call->changed($before, ['type' => $item->type?->value, 'note' => $item->note, 'library_track_id' => $item->library_track_id]);

        return $this->result(['setlist' => $this->setlistDetail($setlist)]);
    }
}
