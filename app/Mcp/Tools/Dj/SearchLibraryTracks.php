<?php

namespace App\Mcp\Tools\Dj;

use App\Mcp\Support\ToolCall;
use App\Mcp\Tools\Dj\Concerns\IsMatchingTool;
use App\Mcp\Tools\McpTool;
use App\Models\Dj\LibraryTrack;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class SearchLibraryTracks extends McpTool
{
    use IsMatchingTool;

    protected string $name = 'search_library_tracks';

    protected string $description = 'Tracks as they are in the DJ\'s libraries, by title or artist, in title order, with the song each is counted as. unmatched lists the tracks not counted as any song yet, to give each one with assign_library_tracks.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Part of the title or the artist\'s name'),
            'unmatched' => $schema->boolean()->description('Only tracks not counted as any song'),
            'library_id' => $schema->integer()->description('Only this library\'s tracks'),
            'limit' => $schema->integer()->min(1)->max(200)->default(50),
        ];
    }

    protected function userCan(User $user): bool
    {
        return $user->can('viewAny', LibraryTrack::class);
    }

    protected function run(Request $request, User $user, ToolCall $call): Response|ResponseFactory
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'unmatched' => ['nullable', 'boolean'],
            'library_id' => ['nullable', 'integer'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);
        $search = trim((string) ($validated['search'] ?? ''));

        $tracks = LibraryTrack::query()
            ->with(['library', 'artist', 'canonicalTrack.artist'])
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereLike('title', "%{$search}%")
                ->orWhereHas('artist', fn (Builder $artist) => $artist->whereLike('name', "%{$search}%"))))
            ->when((bool) ($validated['unmatched'] ?? false), fn (Builder $query) => $query->whereNull('canonical_track_id'))
            ->when(isset($validated['library_id']), fn (Builder $query) => $query->where('library_id', (int) $validated['library_id']))
            ->orderBy('title')
            ->limit((int) ($validated['limit'] ?? 50))
            ->get();

        return $this->result([
            'unmatched_count' => LibraryTrack::query()->whereNull('canonical_track_id')->count(),
            'tracks' => $tracks->map(fn (LibraryTrack $track) => [
                'id' => $track->id,
                'title' => $track->title,
                'artist' => $track->artist === null ? null : ['id' => $track->artist->id, 'name' => $track->artist->name],
                'album' => $track->album,
                'library' => ['id' => $track->library->id, 'name' => $track->library->name],
                'bpm' => $track->bpm === null ? null : (float) $track->bpm,
                'duration' => $track->formattedDuration(),
                'song' => $track->canonicalTrack === null ? null : [
                    'id' => $track->canonicalTrack->id,
                    'title' => $track->canonicalTrack->title,
                    'artist' => $track->canonicalTrack->artist?->name,
                ],
            ])->values()->all(),
        ]);
    }
}
