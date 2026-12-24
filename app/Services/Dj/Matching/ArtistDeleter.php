<?php

namespace App\Services\Dj\Matching;

use App\Models\Dj\CanonicalArtist;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\LibraryArtist;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Deletes artists with their songs, and everything that goes with those (see SongDeleter). Only for
 * artists in no library's latest import, as the next import would bring any other back.
 */
class ArtistDeleter
{
    public function __construct(protected SongDeleter $songDeleter) {}

    public function canDelete(CanonicalArtist $artist): bool
    {
        return CanonicalCleaner::orphanedArtists(CanonicalArtist::query())->whereKey($artist->id)->exists();
    }

    /**
     * The artists that can be deleted, i.e. those in no library's latest import
     *
     * @param  Collection<int, CanonicalArtist>  $artists
     * @return Collection<int, CanonicalArtist>
     */
    public function deletable(Collection $artists): Collection
    {
        return CanonicalCleaner::orphanedArtists(CanonicalArtist::query())->whereKey($artists->modelKeys())->orderBy('id')->get();
    }

    /**
     * What would be deleted with the artists
     *
     * @return array{songs: int, plays: int, setlists: int, requests: int, tags: int}
     */
    public function counts(CanonicalArtist ...$artists): array
    {
        $ids = array_map(fn (CanonicalArtist $artist): int => $artist->id, $artists);
        $songs = CanonicalTrack::query()->whereIn('canonical_artist_id', $ids)->get();

        return ['songs' => $songs->count(), ...$this->songDeleter->counts(...$songs->all())];
    }

    /**
     * @return bool False if the artist is in a library, so was kept
     */
    public function delete(CanonicalArtist $artist): bool
    {
        return DB::transaction(function () use ($artist): bool {
            if (! $this->canDelete($artist)) {
                return false;
            }

            // Found first, as deleting the last song may delete the artist and so unlink them
            $libraryArtistIds = $artist->libraryArtists()->pluck('id');

            $this->songDeleter->deleteMany($artist->tracks()->get());

            // One with missing tracks counted as another artist's songs is kept for those
            LibraryArtist::query()->whereKey($libraryArtistIds->all())->whereDoesntHave('tracks')->delete();
            CanonicalArtist::query()->whereKey($artist->id)->delete();

            return true;
        });
    }

    /**
     * Deletes each artist it can, all or none if one fails
     *
     * @param  Collection<int, CanonicalArtist>  $artists
     * @return int How many were deleted; the rest are in a library, so were kept
     */
    public function deleteMany(Collection $artists): int
    {
        return DB::transaction(fn (): int => $artists->filter(fn (CanonicalArtist $artist) => $this->delete($artist))->count());
    }
}
