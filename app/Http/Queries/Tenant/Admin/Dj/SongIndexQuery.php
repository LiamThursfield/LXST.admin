<?php

namespace App\Http\Queries\Tenant\Admin\Dj;

use App\Http\Requests\Tenant\Admin\Dj\SongIndexRequest;
use App\Models\Dj\CanonicalArtist;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\SongTagAssignment;
use App\Services\Dj\Matching\CanonicalCleaner;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedSort;
use Spatie\QueryBuilder\QueryBuilder;

/**
 * Canonical tracks ("songs"), each counted once across libraries
 */
class SongIndexQuery
{
    /**
     * @return LengthAwarePaginator<int, CanonicalTrack>
     */
    public function handle(SongIndexRequest $request): LengthAwarePaginator
    {
        return $this->filtered($request)
            ->paginate($request->integer('per_page', 50))
            ->appends($request->query());
    }

    /**
     * Every song the filters match, not just a page of them, in the list's order
     *
     * @return list<int>
     */
    public function ids(SongIndexRequest $request): array
    {
        return array_values($this->filtered($request)->toBase()->pluck('id')->map(intval(...))->all());
    }

    /**
     * @return QueryBuilder<CanonicalTrack>
     */
    protected function filtered(SongIndexRequest $request): QueryBuilder
    {
        $query = CanonicalTrack::query()
            ->with(['artist', 'tagAssignments.tag'])
            ->withCount([
                'libraryTracks',
                'libraryTracks as libraries_count' => fn (Builder $tracks) => $tracks->select(DB::raw('count(distinct library_id)')),
            ]);

        return QueryBuilder::for($query, $request)
            ->allowedFilters(
                AllowedFilter::callback('search', function (Builder $query, string $value): void {
                    $query->where(fn (Builder $query) => $query
                        ->whereLike('title', "%{$value}%")
                        ->orWhereHas('artist', fn (Builder $artist) => $artist->whereLike('name', "%{$value}%"))
                    );
                })->delimiter(''),
                AllowedFilter::exact('artist_id', 'canonical_artist_id'),
                AllowedFilter::callback('verified', fn (Builder $query, string $value) => $value === 'yes'
                    ? $query->whereNotNull('verified_at')
                    : $query->whereNull('verified_at')),
                AllowedFilter::callback('shared', function (Builder $query, mixed $value): void {
                    if (filter_var($value, FILTER_VALIDATE_BOOLEAN)) {
                        $query->whereRaw('(select count(distinct library_id) from dj_library_tracks where dj_library_tracks.canonical_track_id = dj_canonical_tracks.id) > 1');
                    }
                }),
                AllowedFilter::callback('orphaned', function (Builder $query, mixed $value): void {
                    if (filter_var($value, FILTER_VALIDATE_BOOLEAN)) {
                        /** @var Builder<CanonicalTrack> $query */
                        CanonicalCleaner::orphanedTracks($query);
                    }
                }),
                AllowedFilter::exact('key'),
                AllowedFilter::callback('hidden', function (Builder $query, mixed $value): void {
                    if (filter_var($value, FILTER_VALIDATE_BOOLEAN)) {
                        /** @var Builder<CanonicalTrack> $query */
                        $query->hiddenFromRequests();
                    }
                }),
                // Songs with every one of the tags
                AllowedFilter::callback('tags', function (Builder $query, mixed $value): void {
                    foreach (Arr::wrap($value) as $tagId) {
                        /** @var Builder<CanonicalTrack> $query */
                        $query->taggedWith([(int) $tagId]);
                    }
                }),
                // Songs at any of the energy levels
                AllowedFilter::callback('energy', function (Builder $query, mixed $value): void {
                    /** @var Builder<CanonicalTrack> $query */
                    $query->atEnergy(array_values(array_map(intval(...), Arr::wrap($value))));
                }),
                // Songs with a tag from the source
                AllowedFilter::callback('tag_source', fn (Builder $query, string $value) => $query
                    ->whereIn('dj_canonical_tracks.id', $this->taggedSongIds()->where('source', $value))),
                AllowedFilter::callback('ai_unchecked', function (Builder $query, mixed $value): void {
                    if (filter_var($value, FILTER_VALIDATE_BOOLEAN)) {
                        $query->whereIn('dj_canonical_tracks.id', SongTagAssignment::query()->awaitingReview()->select('canonical_track_id'));
                    }
                }),
                AllowedFilter::callback('playlist', function (Builder $query, mixed $value): void {
                    /** @var Builder<CanonicalTrack> $query */
                    $query->inPlaylist((int) $value);
                }),
                AllowedFilter::callback('untagged', function (Builder $query, mixed $value): void {
                    if (filter_var($value, FILTER_VALIDATE_BOOLEAN)) {
                        $query->whereNotIn('dj_canonical_tracks.id', $this->taggedSongIds());
                    }
                }),
                AllowedFilter::callback('bpm_min', fn (Builder $query, string $value) => $query->where('bpm', '>=', (float) $value)),
                AllowedFilter::callback('bpm_max', fn (Builder $query, string $value) => $query->where('bpm', '<=', (float) $value)),
                AllowedFilter::callback('duration_min', function (Builder $query, string $value): void {
                    /** @var Builder<CanonicalTrack> $query */
                    $query->lengthBetween((float) $value, null);
                }),
                AllowedFilter::callback('duration_max', function (Builder $query, string $value): void {
                    /** @var Builder<CanonicalTrack> $query */
                    $query->lengthBetween(null, (float) $value);
                }),
            )
            ->defaultSort('title')
            ->allowedSorts(
                'title',
                'bpm',
                'library_tracks_count',
                AllowedSort::callback('artist', function (Builder $query, bool $descending): void {
                    $query->orderBy(
                        CanonicalArtist::query()->select('name')->whereColumn('dj_canonical_artists.id', 'dj_canonical_tracks.canonical_artist_id'),
                        $descending ? 'desc' : 'asc',
                    );
                }),
            );
    }

    /**
     * The IDs of songs with a tag, to narrow down. Only the tags shown in the list count.
     *
     * @return Builder<SongTagAssignment>
     */
    protected function taggedSongIds(): Builder
    {
        return SongTagAssignment::query()->counted()->select('canonical_track_id');
    }
}
