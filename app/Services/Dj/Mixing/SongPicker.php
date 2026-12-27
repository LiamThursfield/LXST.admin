<?php

namespace App\Services\Dj\Mixing;

use App\Data\Dj\SongPool;
use App\Enums\Dj\SetlistSongType;
use App\Enums\Dj\SongPreference;
use App\Enums\Dj\TagMatch;
use App\Models\Dj\CanonicalArtist;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\HistoryPlay;
use App\Models\Dj\SongList;
use App\Models\Dj\SongListItem;
use App\Models\Dj\SongTag;
use App\Services\Dj\Matching\ArtistCredits;
use App\Services\Dj\Matching\TrackNormaliser;
use App\Services\Dj\Search\SongSearch;
use App\Services\Dj\SongPlays;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;

/**
 * Finds the songs a set can be filled from, best first
 */
class SongPicker
{
    /** The most songs a set is picked from: more than this takes long to build, and mixes no better */
    public const int MAX_CANDIDATES = 400;

    public function __construct(protected ArtistCredits $credits, protected TrackNormaliser $normaliser, protected SongPlays $plays, protected SongSearch $search) {}

    /**
     * The songs in the pool, those to favour first
     *
     * @return list<int>
     */
    public function songIds(SongPool $pool): array
    {
        $ids = $pool->search === ''
            ? array_values(array_map(intval(...), $this->query($pool)->orderBy('dj_canonical_tracks.id')->pluck('dj_canonical_tracks.id')->all()))
            : $this->search->ids($this->query($pool), $pool->search);

        if ($pool->preference === SongPreference::Fresh) {
            return array_values(Arr::shuffle($ids));
        }

        $plays = $this->plays->counts();
        $direction = $pool->preference === SongPreference::MostPlayed ? -1 : 1;

        // Songs played as often go in a mixed-up order that's always the same, rather than by when they were imported
        return array_values(collect($ids)
            ->sortBy(fn (int $id) => [$direction * ($plays[$id] ?? 0), md5((string) $id)])
            ->all());
    }

    /**
     * Songs with these IDs, in the same order, leaving out any that don't exist
     *
     * @param  list<int>  $ids
     * @return list<CanonicalTrack>
     */
    public function songs(array $ids): array
    {
        $songs = CanonicalTrack::query()->with('artist')->findMany($ids)->keyBy('id');

        return array_values(array_filter(array_map(fn (int $id) => $songs->get($id), $ids)));
    }

    /**
     * The songs these gigs played
     *
     * @param  list<int>  $gigIds
     * @return list<int>
     */
    public function playedAt(array $gigIds): array
    {
        if ($gigIds === []) {
            return [];
        }

        return array_values(HistoryPlay::query()
            ->counted()
            ->whereHas('session', fn (Builder $sessions) => $sessions->whereIn('gig_id', $gigIds))
            ->with('track')
            ->get()
            ->map(fn (HistoryPlay $play) => $play->canonical_track_id ?? $play->track?->canonical_track_id)
            ->filter()
            ->unique()
            ->all());
    }

    /**
     * The library's songs that a setlist's do not plays mean, including those typed in by hand: a song
     * by its title and artist, or everything by an artist when there's no title. Expects `items` loaded.
     *
     * @return list<int>
     */
    public function doNotPlays(SongList $setlist): array
    {
        return $this->songsMeant($setlist->items->filter(fn (SongListItem $item) => $item->type === SetlistSongType::DoNotPlay));
    }

    /**
     * The library's songs that are in a setlist's running order, including those typed in by hand. An
     * artist without a title could mean any of their songs, so it's none of them. Expects `items` loaded.
     *
     * @return list<int>
     */
    public function planned(SongList $setlist): array
    {
        return $this->songsMeant($setlist->items->filter(fn (SongListItem $item) => $item->type !== SetlistSongType::DoNotPlay && $this->isOneSong($item)));
    }

    /**
     * Those that are on it as this type, e.g. its must plays. Expects `items` loaded.
     *
     * @return list<int>
     */
    public function plannedAs(SongList $setlist, SetlistSongType $type): array
    {
        return $this->songsMeant($setlist->items->filter(fn (SongListItem $item) => $item->type === $type && $this->isOneSong($item)));
    }

    protected function isOneSong(SongListItem $item): bool
    {
        return $item->canonical_track_id !== null || trim((string) $item->custom_title) !== '';
    }

    /**
     * @param  Collection<int, SongListItem>  $items
     * @return list<int>
     */
    protected function songsMeant(Collection $items): array
    {
        $ids = $items
            ->flatMap(fn (SongListItem $item) => $item->canonical_track_id !== null
                ? [$item->canonical_track_id]
                : CanonicalTrack::query()
                    ->whereIn('canonical_artist_id', $this->credits->artistIds((string) $item->custom_artist))
                    ->when(trim((string) $item->custom_title) !== '', fn (Builder $query) => $query
                        ->where('match_key', $this->normaliser->titleKey((string) $item->custom_title)))
                    ->pluck('id'));

        return array_values($ids->map(intval(...))->unique()->all());
    }

    /**
     * Songs still in a library that fit. Songs hidden from requests are left out, as those are intros,
     * sound effects and the like.
     *
     * @return Builder<CanonicalTrack>
     */
    protected function query(SongPool $pool): Builder
    {
        return CanonicalTrack::query()
            ->hiddenFromRequests(false)
            ->whereHas('libraryTracks', fn (Builder $tracks) => $tracks->present())
            ->whereNotIn('dj_canonical_tracks.id', $pool->excludedIds)
            ->when($pool->tagIds !== [], function (Builder $query) use ($pool): void {
                foreach ($this->tagGroups($pool) as $tagIds) {
                    $query->taggedWith($tagIds);
                }
            })
            ->when($pool->energy !== [], fn (Builder $query) => $query->atEnergy($pool->energy))
            ->when($pool->bpmMin !== null, fn (Builder $query) => $query->where('bpm', '>=', $pool->bpmMin))
            ->when($pool->bpmMax !== null, fn (Builder $query) => $query->where('bpm', '<=', $pool->bpmMax))
            ->lengthBetween($pool->minMinutes, $pool->maxMinutes)
            ->when($pool->playlistIds !== [], fn (Builder $query) => $query->where(function (Builder $query) use ($pool): void {
                foreach ($pool->playlistIds as $playlistId) {
                    $query->orWhere(fn (Builder $query) => $query->inPlaylist($playlistId));
                }
            }))
            ->when($pool->artistIds !== [], fn (Builder $query) => $query->whereIn('canonical_artist_id', $this->artistIds($pool->artistIds)));
    }

    /**
     * Groups of tags, where a song needs one from every group
     *
     * @return list<list<int>>
     */
    protected function tagGroups(SongPool $pool): array
    {
        return match ($pool->tagMatch) {
            TagMatch::Any => [$pool->tagIds],
            TagMatch::All => array_map(fn (int $id) => [$id], $pool->tagIds),
            TagMatch::EachKind => array_values(SongTag::query()
                ->whereKey($pool->tagIds)
                ->get()
                ->groupBy(fn (SongTag $tag) => $tag->category->value)
                ->map(fn ($tags) => array_values($tags->map(fn (SongTag $tag): int => $tag->id)->all()))
                ->all()),
        };
    }

    /**
     * The chosen artists, and every collaboration they're credited on
     *
     * @param  list<int>  $chosen
     * @return list<int>
     */
    protected function artistIds(array $chosen): array
    {
        $names = CanonicalArtist::query()->whereKey($chosen)->pluck('name');

        return array_values(array_unique([
            ...$chosen,
            ...$names->flatMap(fn (string $name) => $this->credits->artistIds($name))->all(),
        ]));
    }
}
