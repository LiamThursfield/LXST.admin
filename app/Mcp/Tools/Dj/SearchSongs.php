<?php

namespace App\Mcp\Tools\Dj;

use App\Mcp\Support\ToolCall;
use App\Mcp\Tools\Dj\Concerns\IsMatchingTool;
use App\Mcp\Tools\McpTool;
use App\Models\Dj\CanonicalTrack;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class SearchSongs extends McpTool
{
    use IsMatchingTool;

    protected string $name = 'search_songs';

    protected string $description = 'Songs (each counted once across the DJ\'s libraries) by title or artist name, in title order, e.g. to find duplicates the suggestions missed. Use get_song for a song\'s library tracks.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Part of the title or the artist\'s name'),
            'artist_id' => $schema->integer()->description('Only this artist\'s songs'),
            'verified' => $schema->boolean()->description('Only songs a person has checked (true), or only those they haven\'t (false)'),
            'limit' => $schema->integer()->min(1)->max(200)->default(50),
        ];
    }

    protected function userCan(User $user): bool
    {
        return $user->can('viewAny', CanonicalTrack::class);
    }

    protected function run(Request $request, User $user, ToolCall $call): Response|ResponseFactory
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'artist_id' => ['nullable', 'integer'],
            'verified' => ['nullable', 'boolean'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);
        $search = trim((string) ($validated['search'] ?? ''));

        $songs = CanonicalTrack::query()
            ->with('artist')
            ->withCount('libraryTracks')
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereLike('title', "%{$search}%")
                ->orWhereHas('artist', fn (Builder $artist) => $artist->whereLike('name', "%{$search}%"))))
            ->when(isset($validated['artist_id']), fn (Builder $query) => $query->where('canonical_artist_id', (int) $validated['artist_id']))
            ->when(isset($validated['verified']), fn (Builder $query) => $validated['verified'] ? $query->whereNotNull('verified_at') : $query->whereNull('verified_at'))
            ->orderBy('title')
            ->limit((int) ($validated['limit'] ?? 50))
            ->get();

        return $this->result([
            'songs' => $songs->map(fn (CanonicalTrack $song) => $this->songSummary($song))->values()->all(),
        ]);
    }
}
