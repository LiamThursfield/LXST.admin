<?php

namespace App\Mcp\Tools\Dj;

use App\Enums\Dj\SetlistSongType;
use App\Http\Requests\Tenant\Admin\Dj\SetlistItemStoreRequest;
use App\Mcp\Support\AdminRequest;
use App\Mcp\Support\ToolCall;
use App\Mcp\Tools\Dj\Concerns\IsSetlistTool;
use App\Mcp\Tools\McpTool;
use App\Models\Dj\SongList;
use App\Models\User;
use App\Services\Dj\SongLists;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;

class AddToSetlist extends McpTool
{
    use IsSetlistTool;

    protected string $name = 'add_to_setlist';

    protected string $description = 'Adds a song to the end of a setlist: a song from the library (song_id, from search_songs), or a custom one that isn\'t (custom_artist, with custom_title unless it\'s about the artist in general). On a public setlist, guests see it straight away.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'setlist_id' => $schema->integer()->required(),
            'song_id' => $schema->integer()->description('A song from the library'),
            'custom_artist' => $schema->string()->max(255)->description('For a song not in the library, instead of song_id'),
            'custom_title' => $schema->string()->max(255),
            'type' => $schema->string()->enum(array_column(SetlistSongType::cases(), 'value'))->required(),
            'note' => $schema->string()->max(1000)->description('e.g. "first dance" or "only if the dance floor is busy"'),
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

        $attributes = AdminRequest::validate(SetlistItemStoreRequest::class, [
            'canonical_track_id' => $request->get('song_id'),
            'custom_artist' => $request->get('custom_artist'),
            'custom_title' => $request->get('custom_title'),
            'type' => $request->get('type'),
            'note' => $request->get('note'),
        ], $user, ['setlist' => $setlist])->itemAttributes();

        $item = app(SongLists::class)->add($setlist, $attributes, $user)->load('song.artist');
        $call->changed(null, ['added' => trim(($item->artist() ?? '').' – '.$item->title(), ' –'), 'type' => $item->type?->value]);

        return $this->result(['setlist' => $this->setlistDetail($setlist)]);
    }
}
