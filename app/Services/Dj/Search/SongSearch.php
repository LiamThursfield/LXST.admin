<?php

namespace App\Services\Dj\Search;

use App\Models\Dj\CanonicalArtist;
use App\Models\Dj\CanonicalTrack;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Finds songs by title and artist, best matches first. A library is a few thousand songs, so
 * their names are compared in PHP, which allows for word order, punctuation and typos.
 */
class SongSearch
{
    public function __construct(protected SongMatcher $matcher) {}

    /**
     * @param  Builder<CanonicalTrack>  $songs  The songs to look in, with any relations to load
     * @return Collection<int, CanonicalTrack>
     */
    public function search(Builder $songs, string $search, int $limit): Collection
    {
        $ids = array_slice($this->ids($songs, $search), 0, $limit);
        $positions = array_flip($ids);

        return $songs->whereKey($ids)
            ->get()
            ->sortBy(fn (CanonicalTrack $song): int => $positions[$song->id])
            ->values();
    }

    /**
     * The IDs of every song that matches
     *
     * @param  Builder<CanonicalTrack>  $songs  The songs to look in
     * @return list<int>
     */
    public function ids(Builder $songs, string $search): array
    {
        return $this->rankedIds($songs, SearchText::from($search));
    }

    /**
     * @param  Builder<CanonicalTrack>  $songs
     * @return list<int>
     */
    protected function rankedIds(Builder $songs, SearchText $search): array
    {
        $rows = (clone $songs)->toBase()
            ->select(['dj_canonical_tracks.id', 'dj_canonical_tracks.title', 'dj_canonical_tracks.canonical_artist_id'])
            ->reorder('dj_canonical_tracks.title')
            ->orderBy('dj_canonical_tracks.id')
            ->get();
        $artists = CanonicalArtist::query()->toBase()->pluck('name', 'id')->map(SearchText::from(...));
        $noArtist = SearchText::from(null);

        /** @var array<int, list<int>> $ranked Song IDs by SongMatch, each in title order */
        $ranked = [];
        $unmatched = [];

        foreach ($rows as $row) {
            $title = SearchText::from($row->title);
            $artist = $artists->get($row->canonical_artist_id, $noArtist);
            $match = $this->matcher->match($search, $title, $artist);

            if ($match === null) {
                $unmatched[] = [(int) $row->id, $title, $artist];
            } else {
                $ranked[$match->value][] = (int) $row->id;
            }
        }

        // Typos only when nothing matched well, so they never crowd out what was asked for
        if (array_diff(array_keys($ranked), [SongMatch::Anywhere->value]) === []) {
            foreach ($unmatched as [$id, $title, $artist]) {
                if ($this->matcher->matchesWithTypos($search, $title, $artist)) {
                    $ranked[SongMatch::Typo->value][] = $id;
                }
            }
        }

        ksort($ranked);

        return array_merge(...array_values($ranked));
    }
}
