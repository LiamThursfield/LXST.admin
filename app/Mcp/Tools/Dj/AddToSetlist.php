<?php

namespace App\Mcp\Tools\Dj;

use App\Enums\Dj\SetlistSongType;
use App\Http\Requests\Tenant\Admin\Dj\SetlistItemStoreRequest;
use App\Mcp\Support\AdminRequest;
use App\Mcp\Support\ToolCall;
use App\Mcp\Tools\Dj\Concerns\IsSetlistTool;
use App\Mcp\Tools\McpTool;
use App\Models\Dj\SongList;
use App\Models\Dj\SongListItem;
use App\Models\User;
use App\Services\Dj\SongLists;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;

class AddToSetlist extends McpTool
{
    use IsSetlistTool;

    /** The most songs that can be added at once */
    protected const int MAX_SONGS = 200;

    protected string $name = 'add_to_setlist';

    protected string $description = 'Adds a song to the end of a setlist, or several in order with songs: each is a song from the library (song_id, from search_songs), or a custom one that isn\'t (custom_artist, with custom_title unless it\'s about the artist in general), with its type. Either all of them are added or none. On a public setlist, guests see them straight away.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'setlist_id' => $schema->integer()->required(),
            ...$this->songSchema($schema),
            'songs' => $schema->array()->items($schema->object($this->songSchema($schema)))->min(1)->max(self::MAX_SONGS)->description('Several songs at once, instead of the fields above'),
        ];
    }

    /**
     * @return array<string, Type>
     */
    protected function songSchema(JsonSchema $schema): array
    {
        return [
            'song_id' => $schema->integer()->description('A song from the library'),
            'library_track_id' => $schema->integer()->description('Which copy of it to use, when it has several: a library_track_id from its copies in search_songs. Left out, the most played is used.'),
            'custom_artist' => $schema->string()->max(255)->description('For a song not in the library, instead of song_id'),
            'custom_title' => $schema->string()->max(255),
            'type' => $schema->string()->enum(array_column(SetlistSongType::cases(), 'value'))->description('Always needed for each song'),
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

        $several = $request->validate([
            'songs' => ['sometimes', 'array', 'list', 'min:1', 'max:'.self::MAX_SONGS],
            'songs.*' => ['array'],
        ])['songs'] ?? null;
        $songs = [];

        foreach ($several ?? [$request->all()] as $index => $song) {
            $songs[] = $this->itemAttributes($song, $setlist, $user, $several === null ? null : $index);
        }

        app(SongLists::class)->addMany($setlist, $songs, $user);

        $added = $setlist->items()->reorder()->latest('position')->limit(count($songs))->with('song.artist')->get()->reverse();
        $call->changed(null, ['added' => $added->map(fn (SongListItem $item) => trim(($item->artist() ?? '').' – '.$item->title(), ' –').' ('.$item->type?->value.')')->implode(', ')]);

        return $this->result(['setlist' => $this->setlistDetail($setlist)]);
    }

    /**
     * A song's attributes, checked as the admin checks them
     *
     * @param  array<string, mixed>  $song
     * @param  int|null  $index  Its place in `songs`, to say which one is wrong
     * @return array<string, mixed>
     */
    protected function itemAttributes(array $song, SongList $setlist, User $user, ?int $index): array
    {
        try {
            return AdminRequest::validate(SetlistItemStoreRequest::class, [
                'canonical_track_id' => $song['song_id'] ?? null,
                ...Arr::only($song, ['library_track_id', 'custom_artist', 'custom_title', 'type', 'note']),
            ], $user, ['setlist' => $setlist])->itemAttributes();
        } catch (ValidationException $exception) {
            throw $index === null ? $exception : ValidationException::withMessages([
                "songs.{$index}" => array_map(fn (string $message) => "songs.{$index}: {$message}", Arr::flatten($exception->errors())),
            ]);
        }
    }
}
