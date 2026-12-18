<?php

namespace App\Services\Dj\Matching;

use App\Models\Dj\CanonicalArtist;
use App\Models\Dj\CanonicalTrack;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Deletes canonical records nothing links to any more, e.g. after a library was deleted. Songs
 * still on a setlist, requested or played are kept, as are verified records, which someone
 * chose to keep.
 */
class CanonicalCleaner
{
    /**
     * @return array{tracks: int, artists: int}
     */
    public function run(): array
    {
        $tracks = $this->unusedTracks()->delete();

        // Artists go after tracks, so artists only kept by those tracks go too
        $artists = $this->unusedArtists()->delete();

        return ['tracks' => (int) $tracks, 'artists' => (int) $artists];
    }

    /**
     * What run() would delete, without deleting it
     *
     * @return array{tracks: Collection<int, CanonicalTrack>, artists: Collection<int, CanonicalArtist>}
     */
    public function preview(): array
    {
        return [
            'tracks' => $this->unusedTracks()->with('artist')->orderBy('title')->get(),
            'artists' => $this->unusedArtists()->orderBy('name')->get(),
        ];
    }

    /**
     * Canonical tracks with no library track still present, i.e. in no library's latest import
     *
     * @param  Builder<CanonicalTrack>  $query
     * @return Builder<CanonicalTrack>
     */
    public static function orphanedTracks(Builder $query): Builder
    {
        return $query->whereDoesntHave('libraryTracks', fn (Builder $tracks) => $tracks->whereNull('missing_since'));
    }

    /**
     * @return Builder<CanonicalTrack>
     */
    protected function unusedTracks(): Builder
    {
        return CanonicalTrack::query()
            ->whereNull('verified_at')
            ->unused();
    }

    /**
     * Artists with no library artists, and no tracks that are kept: run() deletes the unused tracks first
     *
     * @return Builder<CanonicalArtist>
     */
    protected function unusedArtists(): Builder
    {
        return CanonicalArtist::query()
            ->whereNull('verified_at')
            ->whereDoesntHave('libraryArtists')
            ->whereDoesntHave('tracks', fn (Builder $tracks) => $tracks->where(fn (Builder $kept) => $kept
                ->whereNotNull('verified_at')
                ->orWhereHas('libraryTracks')
                ->orWhereHas('listItems')
                ->orWhereHas('plays')));
    }
}
