<?php

namespace App\Services\Dj\Tags;

use App\Models\Dj\LibraryPlaylist;
use App\Models\Dj\LibraryTrack;
use App\Models\Dj\SongTag;
use Illuminate\Database\Eloquent\Builder;

/**
 * The song tags playlists stand for, e.g. "Classic Party Bangers" for Party. Only the DJ links them:
 * nothing is linked by its name or by an import.
 *
 * This only says what playlists mean. RekordboxTagger puts it on the songs.
 */
class PlaylistTags
{
    /**
     * Makes a playlist stand for these tags, whatever it did before. None unlinks it.
     *
     * @param  list<int>  $tagIds
     */
    public function link(LibraryPlaylist $playlist, array $tagIds): void
    {
        $playlist->songTags()->sync($tagIds);
    }

    /**
     * The tags songs' playlists stand for: a row for each song, tag and playlist, with the playlist's name.
     * Only for tracks still in a library.
     *
     * @param  list<int>  $songIds
     * @return Builder<LibraryTrack>
     */
    public function used(array $songIds): Builder
    {
        return $this->linkedTracks()
            ->join('dj_library_playlists', 'dj_library_playlists.id', '=', 'dj_library_playlist_track.library_playlist_id')
            ->whereIn('canonical_track_id', $songIds)
            ->select('canonical_track_id', 'song_tag_id', 'dj_library_playlists.name as playlist')
            ->distinct();
    }

    /**
     * Songs in a playlist
     *
     * @return list<int>
     */
    public function songIdsIn(LibraryPlaylist $playlist): array
    {
        return $this->songIds($this->tracks()->where('library_playlist_id', $playlist->id));
    }

    /**
     * Songs in any playlist linked to a tag
     *
     * @return list<int>
     */
    public function songIdsFor(SongTag $tag): array
    {
        return $this->songIds($this->linkedTracks()->where('song_tag_id', $tag->id));
    }

    /**
     * Links the playlists linked to one tag to the other instead
     */
    public function move(SongTag $from, SongTag $to): void
    {
        LibraryPlaylist::query()
            ->whereHas('songTags', fn (Builder $tags) => $tags->whereKey($from->id))
            ->get()
            ->each(function (LibraryPlaylist $playlist) use ($from, $to): void {
                $playlist->songTags()->detach($from->id);
                $playlist->songTags()->syncWithoutDetaching([$to->id]);
            });
    }

    /**
     * @return Builder<LibraryTrack>
     */
    protected function tracks(): Builder
    {
        return LibraryTrack::query()
            ->present()
            ->whereNotNull('canonical_track_id')
            ->join('dj_library_playlist_track', 'dj_library_playlist_track.library_track_id', '=', 'dj_library_tracks.id');
    }

    /**
     * @return Builder<LibraryTrack>
     */
    protected function linkedTracks(): Builder
    {
        return $this->tracks()
            ->join('dj_library_playlist_song_tag', 'dj_library_playlist_song_tag.library_playlist_id', '=', 'dj_library_playlist_track.library_playlist_id');
    }

    /**
     * @param  Builder<LibraryTrack>  $tracks
     * @return list<int>
     */
    protected function songIds(Builder $tracks): array
    {
        return array_values($tracks->distinct()->pluck('canonical_track_id')->map(fn (mixed $id): int => (int) $id)->all());
    }
}
