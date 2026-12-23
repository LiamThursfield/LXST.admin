<?php

namespace App\Services\Dj\Import;

use App\Enums\Dj\MusicalKey;
use App\Services\Dj\Import\Data\ArtistData;
use App\Services\Dj\Import\Data\PlaylistData;
use App\Services\Dj\Import\Data\TagData;
use App\Services\Dj\Import\Data\TrackData;
use App\Services\Dj\Import\Exceptions\InvalidImportFile;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Support\Str;
use Throwable;
use XMLReader;

/**
 * Reads Rekordbox's "Export Collection in xml format" file, streaming it so large libraries fit
 * in memory. See the spike (#111) for how its fields map. The export has no artist IDs or play history,
 * and My Tags only where Rekordbox adds them to comments.
 */
class RekordboxXml implements ImportSource
{
    /**
     * @throws InvalidImportFile
     */
    public function __construct(protected string $path)
    {
        if (! self::isRekordboxXml($path)) {
            throw new InvalidImportFile(__('dj.imports.errors.not_rekordbox_xml'));
        }
    }

    /**
     * Whether the file starts like a Rekordbox export: a DJ_PLAYLISTS root with a rekordbox PRODUCT
     */
    public static function isRekordboxXml(string $path): bool
    {
        if (! is_file($path) || ! is_readable($path)) {
            return false;
        }

        $previous = libxml_use_internal_errors(true);

        try {
            $reader = self::open($path);
            $isRekordbox = self::nextElementName($reader) === 'DJ_PLAYLISTS'
                && self::nextElementName($reader) === 'PRODUCT'
                && strtolower((string) $reader->getAttribute('Name')) === 'rekordbox';
            $reader->close();

            return $isRekordbox;
        } catch (Throwable) {
            return false;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    public function trackCount(): int
    {
        $count = 0;

        foreach ($this->collectionTracks() as $_) {
            $count++;
        }

        return $count;
    }

    /**
     * The export names artists rather than giving them IDs, so each distinct name (ignoring case and
     * surrounding spaces) is an artist
     *
     * @return Generator<int, ArtistData>
     */
    public function artists(): Generator
    {
        $seen = [];

        foreach ($this->collectionTracks() as $attributes) {
            $name = self::text($attributes['Artist'] ?? null);

            if ($name === null) {
                continue;
            }

            $id = self::artistId($name);

            if (! isset($seen[$id])) {
                $seen[$id] = true;

                yield new ArtistData($id, $name);
            }
        }
    }

    /**
     * The export only has My Tags inside comments, without IDs or categories, so each distinct name
     * (ignoring case) is a tag. The comments are kept as they are.
     *
     * @return Generator<int, TagData>
     */
    public function tags(): Generator
    {
        $seen = [];

        foreach ($this->collectionTracks() as $attributes) {
            foreach (self::myTags($attributes['Comments'] ?? null) as $id => $name) {
                if (! isset($seen[$id])) {
                    $seen[$id] = true;

                    yield new TagData((string) $id, $name);
                }
            }
        }
    }

    /**
     * @return Generator<int, list<TrackData>>
     */
    public function trackChunks(int $size): Generator
    {
        $chunk = [];

        foreach ($this->collectionTracks() as $attributes) {
            $artist = self::text($attributes['Artist'] ?? null);
            $rating = (int) ($attributes['Rating'] ?? 0);

            $chunk[] = new TrackData(
                sourceTrackId: (string) ($attributes['TrackID'] ?? ''),
                title: trim((string) ($attributes['Name'] ?? '')),
                sourceArtistId: $artist === null ? null : self::artistId($artist),
                album: self::text($attributes['Album'] ?? null),
                genre: self::text($attributes['Genre'] ?? null),
                label: self::text($attributes['Label'] ?? null),
                year: (int) ($attributes['Year'] ?? 0) > 0 ? (int) $attributes['Year'] : null,
                bpm: (float) ($attributes['AverageBpm'] ?? 0) > 0 ? round((float) $attributes['AverageBpm'], 2) : null,
                duration: (int) ($attributes['TotalTime'] ?? 0) > 0 ? (int) $attributes['TotalTime'] : null,
                key: MusicalKey::fromNotation(self::text($attributes['Tonality'] ?? null)),
                comments: self::text($attributes['Comments'] ?? null),
                playCount: max(0, (int) ($attributes['PlayCount'] ?? 0)),
                // 0 to 255, in steps of 51 per star
                rating: $rating > 0 ? min(5, (int) round($rating / 51)) : null,
                dateAdded: self::date($attributes['DateAdded'] ?? null),
                location: self::location($attributes['Location'] ?? null),
                sourceTagIds: array_map(strval(...), array_keys(self::myTags($attributes['Comments'] ?? null))),
            );

            if (count($chunk) >= $size) {
                yield $chunk;
                $chunk = [];
            }
        }

        if ($chunk !== []) {
            yield $chunk;
        }
    }

    /**
     * The My Tags Rekordbox has added to a comment, e.g. "/* Peak Time / Vocal *\/", by a stable ID
     *
     * @return array<string, string>
     */
    public static function myTags(?string $comments): array
    {
        if (preg_match_all('#/\*(.*?)\*/#s', (string) $comments, $matches) === 0) {
            return [];
        }

        $names = [];

        foreach ($matches[1] as $list) {
            // Only a slash between spaces separates tags, so one named "R/B" stays whole
            foreach ((array) preg_split('#\s+/\s+#', trim($list)) as $name) {
                $name = Str::limit(trim((string) $name), 250, '');

                if ($name !== '') {
                    $names[Str::lower($name)] ??= $name;
                }
            }
        }

        return $names;
    }

    /**
     * The export has no play history; saved history playlists have no play times
     *
     * @return list<never>
     */
    public function historySessions(): array
    {
        return [];
    }

    /**
     * Playlists, smart ones included, as the export lists the tracks they had. It has no playlist IDs, so
     * each is known by its folders and name: one that's renamed or moved is a new playlist.
     *
     * @return Generator<int, PlaylistData>
     *
     * @throws InvalidImportFile
     */
    public function playlists(): Generator
    {
        $previous = libxml_use_internal_errors(true);
        $reader = self::open($this->path);

        /** @var list<string> $path The names of the nodes being read, ROOT first */
        $path = [];
        $trackIds = null;
        $seen = [];
        $inPlaylists = false;

        try {
            while ($reader->read()) {
                $node = self::node($reader);

                if ($node === [XMLReader::ELEMENT, 'PLAYLISTS']) {
                    $inPlaylists = true;
                } elseif (! $inPlaylists) {
                    continue;
                } elseif ($node === [XMLReader::ELEMENT, 'NODE']) {
                    $path[] = trim((string) $reader->getAttribute('Name'));
                    // Type 0 is a folder, and 1 a playlist
                    $trackIds = $reader->getAttribute('Type') === '1' ? [] : null;

                    if (! $reader->isEmptyElement) {
                        continue;
                    }
                } elseif ($node === [XMLReader::ELEMENT, 'TRACK'] && $trackIds !== null) {
                    $trackIds[] = (string) $reader->getAttribute('Key');
                }

                // The end of a node, including one with nothing in it
                if ($reader->name === 'NODE') {
                    if ($trackIds !== null) {
                        $id = sha1((string) json_encode($path));
                        $seen[$id] = ($seen[$id] ?? 0) + 1;

                        yield new PlaylistData(
                            // Two of the same name in one folder are told apart by their order
                            $seen[$id] === 1 ? $id : "{$id}-{$seen[$id]}",
                            (string) end($path),
                            array_slice($path, 1, -1),
                            $trackIds,
                        );
                    }

                    array_pop($path);
                    $trackIds = null;
                }
            }

            if (libxml_get_errors() !== []) {
                throw new InvalidImportFile(__('dj.imports.errors.malformed_xml'));
            }
        } finally {
            $reader->close();
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    /**
     * Each COLLECTION track's attributes. Playlists also contain TRACK elements (references by Key),
     * which are left out.
     *
     * @return Generator<int, array<string, string>>
     *
     * @throws InvalidImportFile
     */
    protected function collectionTracks(): Generator
    {
        $previous = libxml_use_internal_errors(true);
        $reader = self::open($this->path);
        $inCollection = false;

        try {
            while ($reader->read()) {
                $node = self::node($reader);

                if ($node === [XMLReader::ELEMENT, 'COLLECTION']) {
                    $inCollection = true;
                } elseif ($node === [XMLReader::END_ELEMENT, 'COLLECTION']) {
                    break;
                } elseif ($inCollection && $node === [XMLReader::ELEMENT, 'TRACK']) {
                    $attributes = self::attributes($reader);

                    if (($attributes['TrackID'] ?? '') !== '') {
                        yield $attributes;
                    }
                }
            }

            if (libxml_get_errors() !== []) {
                throw new InvalidImportFile(__('dj.imports.errors.malformed_xml'));
            }
        } finally {
            $reader->close();
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    /**
     * Opens the file without network access or entity expansion
     */
    protected static function open(string $path): XMLReader
    {
        $reader = new XMLReader;

        if (! $reader->open($path, null, LIBXML_NONET | LIBXML_COMPACT)) {
            throw new InvalidImportFile(__('dj.imports.errors.not_rekordbox_xml'));
        }

        return $reader;
    }

    /**
     * Moves to the next element, returning its name, or null at the end of the file
     *
     * @phpstan-impure
     */
    protected static function nextElementName(XMLReader $reader): ?string
    {
        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT) {
                return $reader->name;
            }
        }

        return null;
    }

    /**
     * The current node's type and name
     *
     * @return array{0: int, 1: string}
     */
    protected static function node(XMLReader $reader): array
    {
        return [$reader->nodeType, $reader->name];
    }

    /**
     * The current element's attributes
     *
     * @return array<string, string>
     */
    protected static function attributes(XMLReader $reader): array
    {
        $attributes = [];

        while ($reader->moveToNextAttribute()) {
            $attributes[$reader->name] = $reader->value;
        }

        $reader->moveToElement();

        return $attributes;
    }

    /**
     * A stable ID for an artist name, so re-imports find the same artist
     */
    protected static function artistId(string $name): string
    {
        return Str::limit(Str::lower(trim($name)), 250, '');
    }

    /**
     * The same format master.db uses: streaming IDs (tidal:tracks:123) as they are, and file paths
     * without the file://localhost prefix or URL encoding
     */
    protected static function location(?string $location): ?string
    {
        $location = self::text($location);

        if ($location === null) {
            return null;
        }

        $location = (string) preg_replace('#^file://localhost#', '', $location);

        return str_starts_with($location, '/') ? rawurldecode($location) : $location;
    }

    protected static function text(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    protected static function date(?string $value): ?CarbonImmutable
    {
        $value = self::text($value);

        if ($value === null) {
            return null;
        }

        try {
            return CarbonImmutable::parse($value)->startOfDay();
        } catch (Throwable) {
            return null;
        }
    }
}
