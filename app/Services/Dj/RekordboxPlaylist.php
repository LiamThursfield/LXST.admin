<?php

namespace App\Services\Dj;

use App\Enums\Dj\SetlistSongType;
use App\Models\Dj\Library;
use App\Models\Dj\LibraryTrack;
use App\Models\Dj\SongList;
use App\Models\Dj\SongListItem;
use Illuminate\Database\Eloquent\Collection;
use XMLWriter;

/**
 * A setlist or any other songs as a playlist in Rekordbox's XML, to import into the library their tracks came from.
 * Rekordbox finds each track in its collection by location, so streamed tracks work as well as files.
 */
class RekordboxPlaylist
{
    public function __construct(protected SongCopies $copies) {}

    /**
     * What a playlist would have for each library that has any of the setlist's songs, the one with
     * the most first. Expects `items.song.libraryTracks.library` loaded.
     *
     * @return list<array{library_id: int, library: string, count: int, left_out: list<string>}>
     */
    public function summaries(SongList $setlist): array
    {
        return array_values($setlist->items
            ->flatMap(fn (SongListItem $item) => $item->song->libraryTracks ?? [])
            ->map(fn (LibraryTrack $track) => $track->library)
            ->unique('id')
            ->map(function (Library $library) use ($setlist): array {
                $songs = $this->songs($setlist, $library);

                return [
                    'library_id' => $library->id,
                    'library' => $library->name,
                    'count' => count(array_filter(array_column($songs, 1))),
                    'left_out' => array_values(array_map(
                        fn (array $song) => trim(($song[0]->artist() ?? '').' – '.$song[0]->title(), ' –'),
                        array_filter($songs, fn (array $song) => $song[1] === null),
                    )),
                ];
            })
            ->filter(fn (array $summary) => $summary['count'] > 0)
            ->sortBy([['count', 'desc'], ['library_id', 'asc']])
            ->all());
    }

    /**
     * The library's tracks for the setlist, in running order
     *
     * @return list<LibraryTrack>
     */
    public function tracks(SongList $setlist, Library $library): array
    {
        return array_values(array_filter(array_column($this->songs($setlist, $library), 1)));
    }

    /**
     * What a playlist of songs would have for each library that has any of them, the one with the most
     * first. Unlike a setlist's, it has every copy of each song.
     *
     * @param  list<int>  $songIds
     * @return list<array{library_id: int, library: string, songs_count: int, tracks_count: int, left_out_count: int}>
     */
    public function songSummaries(array $songIds): array
    {
        return array_values(LibraryTrack::query()
            ->present()
            ->whereIntegerInRaw('canonical_track_id', $songIds)
            ->with('library')
            ->get(['id', 'library_id', 'canonical_track_id', 'service', 'location'])
            ->filter(fn (LibraryTrack $track) => $track->fitsRekordboxPlaylist())
            ->groupBy('library_id')
            ->map(function (Collection $tracks) use ($songIds): array {
                $library = $tracks->firstOrFail()->library;
                $songsCount = $tracks->unique('canonical_track_id')->count();

                return [
                    'library_id' => $library->id,
                    'library' => $library->name,
                    'songs_count' => $songsCount,
                    'tracks_count' => $tracks->count(),
                    'left_out_count' => count($songIds) - $songsCount,
                ];
            })
            ->sortBy([['songs_count', 'desc'], ['library_id', 'asc']])
            ->all());
    }

    /**
     * Every copy of the songs in the library, in the songs' order, each song's most played first
     *
     * @param  list<int>  $songIds
     * @return list<LibraryTrack>
     */
    public function songTracks(array $songIds, Library $library): array
    {
        $copies = $library->tracks()
            ->present()
            ->whereIntegerInRaw('canonical_track_id', $songIds)
            ->with('artist')
            ->get()
            ->groupBy('canonical_track_id');

        return array_values(collect($songIds)
            ->flatMap(fn (int $songId) => $this->copies->sorted($copies->get($songId) ?? []))
            ->all());
    }

    /**
     * @param  list<LibraryTrack>  $tracks  In playlist order, with `artist` loaded
     */
    public function xml(string $name, array $tracks): string
    {
        $collection = [];

        foreach ($tracks as $track) {
            $collection[$track->source_track_id] = $track;
        }

        $xml = new XMLWriter;
        $xml->openMemory();
        $xml->setIndent(true);
        $xml->setIndentString('  ');
        $xml->startDocument('1.0', 'UTF-8');
        $this->open($xml, 'DJ_PLAYLISTS', ['Version' => '1.0.0']);
        $this->element($xml, 'PRODUCT', ['Name' => 'LXST.admin', 'Version' => '1.0.0', 'Company' => 'LXST']);

        $this->open($xml, 'COLLECTION', ['Entries' => count($collection)]);
        foreach ($collection as $track) {
            $this->element($xml, 'TRACK', $this->trackAttributes($track));
        }
        $xml->endElement();

        $xml->startElement('PLAYLISTS');
        $this->open($xml, 'NODE', ['Type' => 0, 'Name' => 'ROOT', 'Count' => 1]);
        // KeyType 0: its tracks are listed by their ID
        $this->open($xml, 'NODE', ['Name' => $name, 'Type' => 1, 'KeyType' => 0, 'Entries' => count($tracks)]);
        foreach ($tracks as $track) {
            $this->element($xml, 'TRACK', ['Key' => $track->source_track_id]);
        }

        // Closes every open element
        $xml->endDocument();

        return $xml->outputMemory();
    }

    /**
     * Each song to play, with the copy of it to use, or null when the library has none that can go in
     *
     * @return list<array{SongListItem, LibraryTrack|null}>
     */
    protected function songs(SongList $setlist, Library $library): array
    {
        return array_values($setlist->items
            ->reject(fn (SongListItem $item) => $item->type === SetlistSongType::DoNotPlay)
            ->map(fn (SongListItem $item) => [$item, $this->copies->copyFor($item, $library)])
            ->all());
    }

    /**
     * The track's details as its library has them, in case the DJ lets Rekordbox load them
     *
     * @return array<string, string|int>
     */
    protected function trackAttributes(LibraryTrack $track): array
    {
        return [
            'TrackID' => $track->source_track_id,
            'Name' => $track->title,
            'Artist' => (string) $track->artist?->name,
            'Album' => (string) $track->album,
            'Genre' => (string) $track->genre,
            'TotalTime' => (int) $track->duration,
            'Year' => (int) $track->year,
            'AverageBpm' => number_format((float) $track->bpm, 2, '.', ''),
            ...($track->date_added === null ? [] : ['DateAdded' => $track->date_added->toDateString()]),
            'Comments' => (string) $track->comments,
            'PlayCount' => $track->play_count,
            'Rating' => (int) $track->rating * 51,
            'Location' => $this->location($track),
            'Tonality' => (string) $track->key?->value,
            'Label' => (string) $track->label,
        ];
    }

    /**
     * A location as Rekordbox writes it: streaming IDs straight after localhost, and paths encoded
     */
    protected function location(LibraryTrack $track): string
    {
        $location = (string) $track->location;

        if ($track->service !== null) {
            return "file://localhost{$location}";
        }

        $encoded = (string) preg_replace_callback(
            '/[^A-Za-z0-9!#$()+,\-.\/:@_]/',
            fn (array $byte) => sprintf('%%%02x', ord($byte[0])),
            $location,
        );

        // Windows paths start with a drive, e.g. C:/Music
        return 'file://localhost'.(str_starts_with($encoded, '/') ? '' : '/').$encoded;
    }

    /**
     * @param  array<string, string|int>  $attributes
     */
    protected function element(XMLWriter $xml, string $name, array $attributes): void
    {
        $this->open($xml, $name, $attributes);
        $xml->endElement();
    }

    /**
     * @param  array<string, string|int>  $attributes
     */
    protected function open(XMLWriter $xml, string $name, array $attributes): void
    {
        $xml->startElement($name);

        foreach ($attributes as $attribute => $value) {
            // Control characters aren't allowed in XML, and sometimes get into tags
            $xml->writeAttribute($attribute, (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) $value));
        }
    }
}
