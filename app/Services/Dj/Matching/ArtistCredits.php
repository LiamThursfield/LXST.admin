<?php

namespace App\Services\Dj\Matching;

use App\Models\Dj\CanonicalArtist;
use App\Models\Dj\CanonicalTrack;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Who a song is by, name by name. Collaborations are artists of their own, e.g. "J. Cole, Miguel" or
 * "Tee Grizzley ft. J. Cole", but both are J. Cole songs to a crowd.
 */
class ArtistCredits
{
    /** What goes between names. A band with one in its name is split too, which does no harm as it always is. */
    private const string SEPARATORS = '/\s*[,&;]\s*|\s+(?:ft|feat|featuring|vs|x)\b\.?\s+/iu';

    public function __construct(protected TrackNormaliser $normaliser) {}

    /**
     * The key of each name in a credit, e.g. "Tee Grizzley ft. J. Cole" → "tee grizzley" and "j cole"
     *
     * @return list<string>
     */
    public function names(?string $credit): array
    {
        $keys = array_map(
            fn (string $name) => $this->normaliser->artistKey($name),
            preg_split(self::SEPARATORS, trim((string) $credit)) ?: [],
        );

        return array_values(array_unique(array_filter($keys, fn (string $key) => $key !== '')));
    }

    /**
     * An artist's songs that are still in a library, on their own or with others, most played first.
     * Songs hidden from requests are left out, as those are intros, sound effects and the like.
     *
     * @return Collection<int, CanonicalTrack>
     */
    public function songsBy(string $artist): Collection
    {
        $artistIds = $this->artistIds($artist);

        if ($artistIds === []) {
            return new Collection;
        }

        return CanonicalTrack::query()
            ->hiddenFromRequests(false)
            ->whereHas('libraryTracks', fn (Builder $tracks) => $tracks->present())
            ->with(['artist', 'libraryTracks' => fn ($tracks) => $tracks->withCount(['historyPlays' => fn ($plays) => $plays->counted()])])
            ->withCount(['plays' => fn ($plays) => $plays->counted()])
            ->whereIn('canonical_artist_id', $artistIds)
            ->orderBy('id')
            ->get()
            ->sortByDesc(fn (CanonicalTrack $song) => (int) $song->getAttribute('plays_count') + (int) $song->libraryTracks->sum('history_plays_count'))
            ->values();
    }

    /**
     * The artists credited with every one of the names in the credit: "J. Cole" gives J. Cole and all
     * his collaborations
     *
     * @return list<int>
     */
    public function artistIds(string $credit): array
    {
        $names = $this->names($credit);

        if ($names === []) {
            return [];
        }

        return array_values(CanonicalArtist::query()
            ->toBase()
            ->pluck('name', 'id')
            ->filter(fn (string $name) => array_diff($names, $this->names($name)) === [])
            ->keys()
            ->map(intval(...))
            ->all());
    }
}
