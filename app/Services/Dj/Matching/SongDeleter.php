<?php

namespace App\Services\Dj\Matching;

use App\Enums\Dj\HistorySource;
use App\Enums\Dj\SongListKind;
use App\Models\Dj\CanonicalArtist;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\HistoryPlay;
use App\Models\Dj\HistorySession;
use App\Models\Dj\LibraryArtist;
use App\Models\Dj\SongListItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Deletes one song with everything that points at it, including what CanonicalCleaner keeps it for:
 * its plays, setlist places, requests and tags. Only for songs in no library's latest import, as the next
 * import would bring any other back.
 */
class SongDeleter
{
    public function canDelete(CanonicalTrack $song): bool
    {
        return CanonicalCleaner::orphanedTracks(CanonicalTrack::query())->whereKey($song->id)->exists();
    }

    /**
     * What would be deleted with the song. Plays in a live session an import covers aren't counted,
     * as they aren't shown anywhere.
     *
     * @return array{plays: int, setlists: int, requests: int, tags: int}
     */
    public function counts(CanonicalTrack $song): array
    {
        return [
            'plays' => $this->plays($song)->counted()->count(),
            'setlists' => $this->listItems($song, SongListKind::Setlist)->distinct()->count('song_list_id'),
            'requests' => $this->listItems($song, SongListKind::Requests)->count(),
            // Only those added by hand, as they're the ones someone would have to redo
            'tags' => $song->tagAssignments()->addedByHand()->count(),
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
     * Plays of the song's library tracks, and of the song itself (added by hand, or reported live)
     *
     * @return Builder<HistoryPlay>
     */
    public function plays(CanonicalTrack $song): Builder
    {
        return HistoryPlay::query()->where(fn (Builder $plays) => $plays
            ->where('canonical_track_id', $song->id)
            ->orWhereIn('library_track_id', $song->libraryTracks()->select('id')));
    }

    /**
     * @return Builder<SongListItem>
     */
    protected function listItems(CanonicalTrack $song, SongListKind $kind): Builder
    {
        return SongListItem::query()
            ->where('canonical_track_id', $song->id)
            ->whereHas('songList', fn (Builder $lists) => $lists->where('kind', $kind));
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
