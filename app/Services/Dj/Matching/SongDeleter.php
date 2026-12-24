<?php

namespace App\Services\Dj\Matching;

use App\Enums\Dj\HistorySource;
use App\Enums\Dj\SongListKind;
use App\Models\Dj\CanonicalArtist;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\HistoryPlay;
use App\Models\Dj\HistorySession;
use App\Models\Dj\LibraryArtist;
use App\Models\Dj\LibraryTrack;
use App\Models\Dj\SongListItem;
use App\Models\Dj\SongTagAssignment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Deletes songs with everything that points at them, including what CanonicalCleaner keeps them for:
 * their plays, setlist places, requests and tags. Only for songs in no library's latest import, as the next
 * import would bring any other back.
 */
class SongDeleter
{
    public function canDelete(CanonicalTrack $song): bool
    {
        return CanonicalCleaner::orphanedTracks(CanonicalTrack::query())->whereKey($song->id)->exists();
    }

    /**
     * The songs that can be deleted, i.e. those in no library's latest import
     *
     * @param  Collection<int, CanonicalTrack>  $songs
     * @return Collection<int, CanonicalTrack>
     */
    public function deletable(Collection $songs): Collection
    {
        return CanonicalCleaner::orphanedTracks(CanonicalTrack::query())->whereKey($songs->modelKeys())->orderBy('id')->get();
    }

    /**
     * What would be deleted with the songs. Plays in a live session an import covers aren't counted,
     * as they aren't shown anywhere.
     *
     * @return array{plays: int, setlists: int, requests: int, tags: int}
     */
    public function counts(CanonicalTrack ...$songs): array
    {
        return [
            'plays' => $this->plays(...$songs)->counted()->count(),
            'setlists' => $this->listItems($songs, SongListKind::Setlist)->distinct()->count('song_list_id'),
            'requests' => $this->listItems($songs, SongListKind::Requests)->count(),
            // Only those added by hand, as they're the ones someone would have to redo
            'tags' => SongTagAssignment::query()->whereIn('canonical_track_id', $this->ids($songs))->addedByHand()->count(),
        ];
    }

    /**
     * @return bool False if the song is in a library, so was kept
     */
    public function delete(CanonicalTrack $song): bool
    {
        return DB::transaction(function () use ($song): bool {
            if (! $this->canDelete($song)) {
                return false;
            }

            // Plays and list items would otherwise stay with no song, showing a source ID or no title
            $sessionIds = $this->plays($song)->pluck('history_session_id')->unique();
            $this->plays($song)->delete();

            // Sessions left with no plays go too, except from the now-playing tool, which may still be adding to one
            HistorySession::query()
                ->whereKey($sessionIds->all())
                ->where('source', '!=', HistorySource::Cli)
                ->whereDoesntHave('plays')
                ->delete();

            $song->listItems()->delete();
            $song->libraryTracks()->delete();
            // Its tags go with it (see the foreign key)
            $song->delete();

            $this->deleteArtistIfUnused($song->canonical_artist_id);

            return true;
        });
    }

    /**
     * Deletes each song it can, all or none if one fails
     *
     * @param  Collection<int, CanonicalTrack>  $songs
     * @return int How many were deleted; the rest are in a library, so were kept
     */
    public function deleteMany(Collection $songs): int
    {
        return DB::transaction(fn (): int => $songs->filter(fn (CanonicalTrack $song) => $this->delete($song))->count());
    }

    /**
     * Plays of the songs' library tracks, and of the songs themselves (added by hand, or reported live)
     *
     * @return Builder<HistoryPlay>
     */
    public function plays(CanonicalTrack ...$songs): Builder
    {
        $ids = $this->ids($songs);

        return HistoryPlay::query()->where(fn (Builder $plays) => $plays
            ->whereIn('canonical_track_id', $ids)
            ->orWhereIn('library_track_id', LibraryTrack::query()->whereIn('canonical_track_id', $ids)->select('id')));
    }

    /**
     * @param  array<array-key, CanonicalTrack>  $songs
     * @return Builder<SongListItem>
     */
    protected function listItems(array $songs, SongListKind $kind): Builder
    {
        return SongListItem::query()
            ->whereIn('canonical_track_id', $this->ids($songs))
            ->whereHas('songList', fn (Builder $lists) => $lists->where('kind', $kind));
    }

    /**
     * @param  array<array-key, CanonicalTrack>  $songs
     * @return list<int>
     */
    protected function ids(array $songs): array
    {
        return array_values(array_map(fn (CanonicalTrack $song): int => $song->id, $songs));
    }

    /**
     * An artist with no songs or library tracks left goes too, unless someone verified them
     */
    protected function deleteArtistIfUnused(?int $artistId): void
    {
        $artist = CanonicalArtist::query()
            ->whereKey($artistId)
            ->whereNull('verified_at')
            ->whereDoesntHave('tracks')
            ->whereDoesntHave('libraryArtists.tracks')
            ->first();

        if ($artist !== null) {
            LibraryArtist::query()->where('canonical_artist_id', $artist->id)->delete();
            $artist->delete();
        }
    }
}
