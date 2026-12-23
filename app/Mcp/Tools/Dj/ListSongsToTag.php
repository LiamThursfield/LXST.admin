<?php

namespace App\Mcp\Tools\Dj;

use App\Enums\Dj\SongTagCategory;
use App\Mcp\Support\ToolCall;
use App\Mcp\Tools\Dj\Concerns\IsTaggingTool;
use App\Mcp\Tools\McpTool;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\LibraryPlaylist;
use App\Models\Dj\LibraryTrack;
use App\Models\User;
use App\Services\Dj\Tags\SongTagLookup;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class ListSongsToTag extends McpTool
{
    use IsTaggingTool;

    protected string $name = 'list_songs_to_tag';

    protected string $description = 'Songs in the DJ\'s libraries with no tag in at least one category, with their current tags, and the genres and playlists Rekordbox has them in. For the next songs, send next_cursor back as cursor. It moves past songs left untagged, so ones you skip don\'t come up again.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'categories' => $schema->array()
                ->items($schema->string()->enum(SongTagCategory::class))
                ->description('Songs missing any of these. All but general by default, as it\'s optional.'),
            'cursor' => $schema->integer()->description('next_cursor from the last call'),
            'limit' => $schema->integer()->min(1)->max(100)->default(100),
        ];
    }

    protected function userCan(User $user): bool
    {
        return $user->can('viewAny', CanonicalTrack::class);
    }

    protected function run(Request $request, User $user, ToolCall $call): Response|ResponseFactory
    {
        $validated = $request->validate([
            'categories' => ['nullable', 'array', 'list', 'min:1'],
            'categories.*' => ['distinct', Rule::enum(SongTagCategory::class)],
            'cursor' => ['nullable', 'integer', 'min:0'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $categories = $this->categories($validated['categories'] ?? []);
        $limit = (int) ($validated['limit'] ?? 100);

        $query = CanonicalTrack::query()
            ->whereHas('libraryTracks', fn (Builder $tracks) => $tracks->present())
            ->missingTagsIn($categories);
        $total = (clone $query)->count();

        $songs = $query
            ->with(['artist', 'tagAssignments.tag', 'libraryTracks' => fn ($tracks) => $tracks->present()->select(['id', 'canonical_track_id', 'genre', 'year'])->with('playlists')])
            ->where('id', '>', (int) ($validated['cursor'] ?? 0))
            ->orderBy('id')
            ->limit($limit + 1)
            ->get();
        $page = $songs->take($limit);

        return $this->result([
            'total' => $total,
            'next_cursor' => $songs->count() > $limit ? $page->last()?->id : null,
            'songs' => $page->map(fn (CanonicalTrack $song) => $this->songToTag($song))->values()->all(),
        ]);
    }

    /**
     * @param  list<string>  $sent
     * @return list<SongTagCategory>
     */
    protected function categories(array $sent): array
    {
        if ($sent !== []) {
            return array_map(SongTagCategory::from(...), $sent);
        }

        $lookup = new SongTagLookup;

        // Nor those the DJ has hidden every tag of, as nothing could fill them
        return array_values(array_filter(
            SongTagCategory::cases(),
            fn (SongTagCategory $category) => ! $category->isOptional() && $lookup->offered($category)->isNotEmpty(),
        ));
    }

    /**
     * @return array<string, mixed>
     */
    protected function songToTag(CanonicalTrack $song): array
    {
        $years = $song->libraryTracks->map(fn (LibraryTrack $track) => $track->year)->filter();

        return [
            'id' => $song->id,
            'title' => $song->title,
            'artist' => $song->artist?->name,
            // Libraries can have a reissue's year, so the earliest is the likeliest
            'year' => $years->min(),
            'rekordbox_genres' => $song->libraryTracks->map(fn (LibraryTrack $track) => $track->genre)->filter()->unique()->values()->all(),
            'playlists' => $song->libraryTracks->flatMap(fn (LibraryTrack $track) => $track->playlists)
                ->map(fn (LibraryPlaylist $playlist) => $playlist->name)->unique()->values()->all(),
            ...$this->songSound($song),
        ];
    }
}
