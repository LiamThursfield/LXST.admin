<?php

namespace App\Mcp\Tools\Dj;

use App\Enums\Dj\SongListVisibility;
use App\Mcp\Support\ToolCall;
use App\Mcp\Tools\Dj\Concerns\IsSetlistTool;
use App\Mcp\Tools\McpTool;
use App\Models\Dj\Gig;
use App\Models\Dj\SongList;
use App\Models\User;
use App\Services\Dj\SongLists;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;

class DuplicateSetlist extends McpTool
{
    use IsSetlistTool;

    protected string $name = 'duplicate_setlist';

    protected string $description = 'Copies a setlist\'s songs, types, notes and mixing rules into a new private setlist, e.g. for a repeat booking or as a starting point for a similar gig.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required()->description('The setlist to copy'),
            'name' => $schema->string()->max(255)->required(),
            'gig_id' => $schema->integer()->nullable()->description('The gig the copy is for'),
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
        $setlist = $this->findSetlist((int) $request->get('id'));

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'gig_id' => ['nullable', 'integer', Rule::exists(Gig::class, 'id')],
        ]);
        $gig = isset($validated['gig_id']) ? Gig::query()->find((int) $validated['gig_id']) : null;

        $copy = app(SongLists::class)->duplicate($setlist->load('items'), $validated['name'], $gig, $user);
        // A copy of a public setlist isn't shown to guests until a person makes it public
        $copy->update(['visibility' => SongListVisibility::Private]);
        $call->target('setlist', $copy);
        $call->changed(null, ['name' => $copy->name, 'copied_from' => $setlist->id]);

        return $this->result(['setlist' => $this->setlistDetail($copy)]);
    }
}
