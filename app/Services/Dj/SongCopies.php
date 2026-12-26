<?php

namespace App\Services\Dj;

use App\Models\Dj\Library;
use App\Models\Dj\LibraryTrack;
use App\Models\Dj\SongListItem;
use Illuminate\Support\Collection;

/**
 * The copies of a song in the DJ's libraries, e.g. the original on TIDAL and an intro edit as a file,
 * and which of them a setlist uses
 */
class SongCopies
{
    /**
     * The tracks that can go in a Rekordbox playlist, the one to use first: the most played, or a file
     * over a streamed track played as often, as it works offline
     *
     * @param  iterable<LibraryTrack>  $tracks  All of one song
     * @return Collection<int, LibraryTrack>
     */
    public function sorted(iterable $tracks): Collection
    {
        return collect($tracks)
            ->filter(fn (LibraryTrack $track) => $track->missing_since === null && $track->fitsRekordboxPlaylist())
            ->sortBy(fn (LibraryTrack $track) => [-$track->play_count, $track->service === null ? 0 : 1, $track->id])
            ->values();
    }

    /**
     * The copy chosen for a setlist's song, if it's still one of the song's. Expects `song.libraryTracks` loaded.
     */
    public function chosen(SongListItem $item): ?LibraryTrack
    {
        return $item->library_track_id === null || $item->song === null
            ? null
            : $this->sorted($item->song->libraryTracks)->firstWhere('id', $item->library_track_id);
    }

    /**
     * The copy of a setlist's song to use from a library: the chosen one, or else the most played.
     * Expects `song.libraryTracks` loaded.
     */
    public function copyFor(SongListItem $item, Library $library): ?LibraryTrack
    {
        if ($item->song === null) {
            return null;
        }

        $copies = $this->sorted($item->song->libraryTracks)->where('library_id', $library->id);

        return $copies->firstWhere('id', $item->library_track_id) ?? $copies->first();
    }

    /**
     * The chosen copies that really are copies of their songs
     *
     * @param  array<int|string, int|string>  $chosen  Library track IDs by song ID
     * @return array<int, LibraryTrack> By song ID
     */
    public function valid(array $chosen): array
    {
        if ($chosen === []) {
            return [];
        }

        return LibraryTrack::query()
            ->present()
            ->with('library')
            ->findMany(array_values($chosen))
            ->filter(fn (LibraryTrack $track) => $track->canonical_track_id !== null
                && (int) ($chosen[$track->canonical_track_id] ?? 0) === $track->id
                && $track->fitsRekordboxPlaylist())
            ->keyBy('canonical_track_id')
            ->all();
    }

    /**
     * How many times a song has been played, by Rekordbox's count. Libraries often hold the same
     * plays, so it's the highest of any library's rather than all of them.
     *
     * @param  iterable<LibraryTrack>  $tracks
     */
    public function plays(iterable $tracks): int
    {
        return (int) collect($tracks)
            ->groupBy('library_id')
            ->map(fn (Collection $copies) => $copies->sum('play_count'))
            ->max();
    }

    /**
     * Expects `library` loaded
     *
     * @return array{id: int, title: string, service: string|null, duration: string|null, play_count: int, library: string}
     */
    public function describe(LibraryTrack $track): array
    {
        return [
            'id' => $track->id,
            'title' => $track->title,
            // Null for a file
            'service' => $track->service?->label(),
            'duration' => $track->formattedDuration(),
            'play_count' => $track->play_count,
            'library' => $track->library->name,
        ];
    }

    /**
     * A song's copies when there's a choice of them, the one to use first
     *
     * @param  iterable<LibraryTrack>  $tracks  With `library` loaded
     * @return list<array{id: int, title: string, service: string|null, duration: string|null, play_count: int, library: string}>
     */
    public function choices(iterable $tracks): array
    {
        $copies = $this->sorted($tracks);

        return $copies->count() < 2 ? [] : array_values($copies->map($this->describe(...))->all());
    }
}
