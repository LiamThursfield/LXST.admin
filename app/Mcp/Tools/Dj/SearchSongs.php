<?php

namespace App\Mcp\Tools\Dj;

use App\Enums\Dj\MusicalKey;
use App\Mcp\Support\ToolCall;
use App\Mcp\Support\ToolRefused;
use App\Mcp\Tools\Dj\Concerns\IsMatchingTool;
use App\Mcp\Tools\McpTool;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\SongTag;
use App\Models\User;
use App\Services\Dj\Search\SongSearch;
use App\Services\Dj\SongCopies;
use App\Services\Dj\Tags\SongTagLookup;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class SearchSongs extends McpTool
{
    use IsMatchingTool;

    protected string $name = 'search_songs';

    protected string $description = 'Songs (each counted once across the DJ\'s libraries) by title or artist name, BPM, length, key, energy or tags, best matches first (in title order without a search), e.g. to find duplicates the suggestions missed or songs that suit a gig. Filters combine. Each has how many times it\'s been played, and its copies when it has several, e.g. an intro edit as a file and the original on TIDAL. Use get_song for all of a song\'s library tracks.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Words from the title, the artist\'s name or both, in any order. Punctuation doesn\'t matter, and close spellings are tried when nothing matches well.'),
            'artist_id' => $schema->integer()->description('Only this artist\'s songs'),
            'tags' => $schema->array()->items($schema->string())->max(10)->description('Tag names, e.g. ["Afro House", "Beach Club"]: only songs with all of them'),
            'energy' => $schema->array()->items($schema->integer()->min(1)->max(5))->description('Energy levels, from 1 (background) to 5 (peak): songs at any of them'),
            'bpm_min' => $schema->number(),
            'bpm_max' => $schema->number(),
            'duration_min' => $schema->number()->description('Only songs at least this many minutes long, e.g. 2.5'),
            'duration_max' => $schema->number()->description('Only songs at most this many minutes long'),
            'keys' => $schema->array()->items($schema->string()->enum(MusicalKey::class))->description('Camelot codes: songs in any of them'),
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
            'tags' => ['nullable', 'array', 'list', 'max:10'],
            'tags.*' => ['required', 'string', 'max:60'],
            'energy' => ['nullable', 'array', 'list'],
            'energy.*' => ['integer', 'between:1,5'],
            'bpm_min' => ['nullable', 'numeric', 'min:0'],
            'bpm_max' => ['nullable', 'numeric', 'min:0'],
            'duration_min' => ['nullable', 'numeric', 'min:0'],
            'duration_max' => ['nullable', 'numeric', 'min:0'],
            'keys' => ['nullable', 'array', 'list'],
            'keys.*' => [Rule::enum(MusicalKey::class)],
            'verified' => ['nullable', 'boolean'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);
        $search = trim((string) ($validated['search'] ?? ''));
        $tagIds = $this->tagIds($validated['tags'] ?? []);

        $query = CanonicalTrack::query()
            ->with(['artist', 'tagAssignments.tag', 'libraryTracks.library'])
            ->withCount('libraryTracks')
            ->when(isset($validated['artist_id']), fn (Builder $query) => $query->where('canonical_artist_id', (int) $validated['artist_id']))
            ->when(isset($validated['verified']), fn (Builder $query) => $validated['verified'] ? $query->whereNotNull('verified_at') : $query->whereNull('verified_at'))
            ->when(isset($validated['bpm_min']), fn (Builder $query) => $query->where('bpm', '>=', (float) $validated['bpm_min']))
            ->when(isset($validated['bpm_max']), fn (Builder $query) => $query->where('bpm', '<=', (float) $validated['bpm_max']))
            ->lengthBetween(
                isset($validated['duration_min']) ? (float) $validated['duration_min'] : null,
                isset($validated['duration_max']) ? (float) $validated['duration_max'] : null,
            )
            ->when(($validated['keys'] ?? []) !== [], fn (Builder $query) => $query->whereIn('key', $validated['keys']))
            ->when(($validated['energy'] ?? []) !== [], fn (Builder $query) => $query->atEnergy(array_values(array_map(intval(...), $validated['energy']))))
            ->when($tagIds !== [], function (Builder $query) use ($tagIds): void {
                foreach ($tagIds as $ids) {
                    $query->taggedWith($ids);
                }
            });
        $copies = app(SongCopies::class);
        $limit = (int) ($validated['limit'] ?? 50);
        $songs = $search === ''
            ? $query->orderBy('title')->limit($limit)->get()
            : app(SongSearch::class)->search($query, $search, $limit);

        return $this->result([
            'songs' => $songs->map(fn (CanonicalTrack $song) => [
                ...$this->songSummary($song),
                ...$this->songSound($song),
                'duration' => $song->formattedDuration(),
                'play_count' => $copies->plays($song->libraryTracks),
                'copies' => $copies->choices($song->libraryTracks),
            ])->values()->all(),
        ]);
    }

    /**
     * The tags each name means: more than one when categories share it
     *
     * @param  list<string>  $names
     * @return list<list<int>>
     */
    protected function tagIds(array $names): array
    {
        $lookup = new SongTagLookup;

        return array_map(function (string $name) use ($lookup): array {
            $tags = $lookup->named($name);

            if ($tags->isEmpty()) {
                $closest = implode(', ', array_column($lookup->closest($name), 'name'));

                throw new ToolRefused($closest === ''
                    ? __('mcp.errors.unknown_tag_no_match', ['name' => $name])
                    : __('mcp.errors.unknown_tag', ['name' => $name, 'closest' => $closest]));
            }

            return array_values($tags->map(fn (SongTag $tag): int => $tag->id)->all());
        }, $names);
    }
}
