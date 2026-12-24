<?php

namespace App\Services\Dj\Matching;

use App\Models\Dj\CanonicalArtist;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\LibraryArtist;
use App\Models\Dj\LibraryTrack;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Deletes canonical records nothing needs any more, e.g. after a library was deleted or its latest
 * import left tracks out, along with their missing library tracks. Songs still on a setlist,
 * requested or played are kept, as are verified records and songs with tags added by hand, which
 * someone put work into.
 */
class CanonicalCleaner
{
    /**
     * @return array{tracks: int, artists: int}
     */
    public function run(): array
    {
        return DB::transaction(function (): array {
            // Both are found before deleting, as which artists go depends on the songs that do
            $trackIds = self::removableTracks(CanonicalTrack::query())->pluck('id');
            $artistIds = $this->removableArtists()->pluck('id');

            foreach ($trackIds->chunk(1000) as $ids) {
                LibraryTrack::query()->whereIn('canonical_track_id', $ids->all())->delete();
                CanonicalTrack::query()->whereKey($ids->all())->delete();
            }

            foreach ($artistIds->chunk(1000) as $ids) {
                LibraryArtist::query()->whereIn('canonical_artist_id', $ids->all())->delete();
                CanonicalArtist::query()->whereKey($ids->all())->delete();
            }

            return ['tracks' => $trackIds->count(), 'artists' => $artistIds->count()];
        });
    }

    /**
     * What run() would delete, without deleting it
     *
     * @return array{tracks: Collection<int, CanonicalTrack>, artists: Collection<int, CanonicalArtist>}
     */
    public function preview(): array
    {
        return [
            'tracks' => self::removableTracks(CanonicalTrack::query())->with('artist')->orderBy('title')->get(),
            'artists' => $this->removableArtists()->orderBy('name')->get(),
        ];
    }

    /**
     * Canonical tracks with no library track still present, i.e. in no library's latest import.
     * Some may be kept by run(): see removableTracks().
     *
     * @param  Builder<CanonicalTrack>  $query
     * @return Builder<CanonicalTrack>
     */
    public static function orphanedTracks(Builder $query): Builder
    {
        return $query->whereDoesntHave('libraryTracks', fn (Builder $tracks) => $tracks->whereNull('missing_since'));
    }

    /**
     * Canonical artists with no track still present, by them or by one of their library artists,
     * i.e. in no library's latest import
     *
     * @param  Builder<CanonicalArtist>  $query
     * @return Builder<CanonicalArtist>
     */
    public static function orphanedArtists(Builder $query): Builder
    {
        return $query
            ->whereDoesntHave('tracks.libraryTracks', fn (Builder $tracks) => $tracks->whereNull('missing_since'))
            ->whereDoesntHave('libraryArtists.tracks', fn (Builder $tracks) => $tracks->whereNull('missing_since'));
    }

    /**
     * The orphaned tracks run() deletes: not verified, tagged by hand, on a setlist, requested or
     * played. Tags from Rekordbox or AI don't keep a song.
     *
     * @param  Builder<CanonicalTrack>  $query
     * @return Builder<CanonicalTrack>
     */
    public static function removableTracks(Builder $query): Builder
    {
        return self::orphanedTracks($query)
            ->whereNull('verified_at')
            ->whereDoesntHave('listItems')
            ->whereDoesntHave('plays')
            ->whereDoesntHave('tagAssignments', fn (Builder $tags) => $tags->addedByHand())
            ->whereDoesntHave('libraryTracks', fn (Builder $tracks) => $tracks->whereHas('historyPlays'));
    }

    /**
     * Artists whose songs and library tracks, if they have any, all go with removableTracks()
     *
     * @return Builder<CanonicalArtist>
     */
    protected function removableArtists(): Builder
    {
        $removable = fn (): Builder => self::removableTracks(CanonicalTrack::query())->select('id');

        return CanonicalArtist::query()
            ->whereNull('verified_at')
            ->whereDoesntHave('tracks', fn (Builder $tracks) => $tracks->whereNotIn('id', $removable()))
            ->whereDoesntHave('libraryArtists.tracks', fn (Builder $tracks) => $tracks->where(fn (Builder $kept) => $kept
                ->whereNull('canonical_track_id')
                ->orWhereNotIn('canonical_track_id', $removable())));
    }
}
