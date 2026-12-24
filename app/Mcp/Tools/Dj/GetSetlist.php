<?php

namespace App\Mcp\Tools\Dj;

use App\Mcp\Support\ToolCall;
use App\Mcp\Tools\Dj\Concerns\IsSetlistTool;
use App\Mcp\Tools\McpTool;
use App\Models\Dj\SongList;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class GetSetlist extends McpTool
{
    use IsSetlistTool;

    protected string $name = 'get_setlist';

    protected string $description = 'A setlist with its songs in order: each one\'s type (must_play, maybe, do_not_play), note, BPM, key and length, and who added it (a person, or a guest with a guest pass). A song with several copies in the library lists them, with the one chosen as library_track_id (null uses the most played). Custom songs aren\'t in the library: just an artist and maybe a title.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required(),
        ];
    }

    protected function userCan(User $user): bool
    {
        return $user->can('viewAny', SongList::class);
    }

    protected function run(Request $request, User $user, ToolCall $call): Response|ResponseFactory
    {
        $validated = $request->validate(['id' => ['required', 'integer']]);
        $setlist = $this->findSetlist((int) $validated['id']);
        $call->target('setlist', $setlist);

        return $this->result(['setlist' => $this->setlistDetail($setlist)]);
    }
}
