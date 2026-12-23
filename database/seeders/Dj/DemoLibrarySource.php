<?php

namespace Database\Seeders\Dj;

use App\Services\Dj\Import\Data\ArtistData;
use App\Services\Dj\Import\Data\HistorySessionData;
use App\Services\Dj\Import\Data\PlaylistData;
use App\Services\Dj\Import\Data\TagData;
use App\Services\Dj\Import\Data\TrackData;
use App\Services\Dj\Import\ImportSource;
use App\Services\Dj\Import\RekordboxXml;
use Generator;

/**
 * A bundled Rekordbox XML export, with what the XML format can't hold: its My Tags' categories, and
 * play history, which the seeder makes relative to now. It's imported through the real LibraryImporter,
 * so matching, tagging and history work as for a master.db.
 */
class DemoLibrarySource implements ImportSource
{
    /** The My Tags in the demo libraries that have a category, as they would in Rekordbox */
    public const array TAG_CATEGORIES = [
        'Warm Up' => 'Situation',
        'Build up' => 'Situation',
        'Mid Set' => 'Situation',
        'Peak Time' => 'Situation',
        'Main Floor' => 'Situation',
        'Beach Club' => 'Situation',
        'Hip Hop Club' => 'Situation',
        'Wedding' => 'Situation',
        'House - Vocals' => 'Genre',
        'Local Files' => 'Components',
        'Vocal' => 'Components',
        'Piano' => 'Components',
        'Percussion' => 'Components',
        'Sub Bass' => 'Components',
        'Uplifting' => 'Moods',
        'Chill' => 'Moods',
        'Dark' => 'Moods',
    ];

    /**
     * @param  list<HistorySessionData>  $history
     */
    public function __construct(protected RekordboxXml $xml, protected array $history = []) {}

    public function trackCount(): int
    {
        return $this->xml->trackCount();
    }

    /**
     * @return Generator<int, ArtistData>
     */
    public function artists(): Generator
    {
        return $this->xml->artists();
    }

    /**
     * @return Generator<int, TagData>
     */
    public function tags(): Generator
    {
        foreach ($this->xml->tags() as $tag) {
            yield new TagData($tag->sourceTagId, $tag->name, self::TAG_CATEGORIES[$tag->name] ?? null);
        }
    }

    /**
     * @return Generator<int, list<TrackData>>
     */
    public function trackChunks(int $size): Generator
    {
        return $this->xml->trackChunks($size);
    }

    /**
     * @return Generator<int, PlaylistData>
     */
    public function playlists(): Generator
    {
        return $this->xml->playlists();
    }

    /**
     * @return list<HistorySessionData>
     */
    public function historySessions(): array
    {
        return $this->history;
    }
}
