<?php

namespace App\Http\Queries\Tenant\Admin\Dj;

use App\Models\Dj\Gig;
use App\Models\Dj\HistoryPlay;
use App\Services\Dj\CurrentGig;
use App\Services\Dj\Requests\SongKeys;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * The DJ dashboard's recorded sets: ended gigs with plays that count (as GigStatsQuery counts them),
 * for the last gig and the songs repeated at a venue
 */
class DashboardSetsQuery
{
    /** How many of a venue's latest sets a song has to be in to be overplayed */
    protected const int REPEAT_SETS = 3;

    /** How many overplayed songs are listed */
    protected const int REPEATS_SHOWN = 5;

    /** @var Collection<int, Gig>|null */
    protected ?Collection $recorded = null;

    public function __construct(
        protected GigStatsQuery $stats,
        protected CurrentGig $currentGig,
        protected SongKeys $keys,
    ) {}

    /**
     * Venues are typed freely, so they're compared trimmed and ignoring case
     */
    public static function venueKey(?string $venue): ?string
    {
        $venue = mb_strtolower(trim((string) $venue));

        return $venue === '' ? null : $venue;
    }

    /**
     * The latest recorded set, with how much of it was also in the one before at the same venue
     *
     * @return array{name: string, venue: string|null, timezone: string, starts_at: string, tracks: int, minutes: int|null, bpm: float|null, repeated: int|null, stats_url: string}|null
     */
    public function lastGig(): ?array
    {
        $gig = $this->recorded()->first();

        if ($gig === null) {
            return null;
        }

        $stats = $this->stats->handle($gig);
        $previous = $this->atVenue($gig->venue)->first(fn (Gig $other) => $other->id !== $gig->id && $other->starts_at->lessThan($gig->starts_at));
        $repeated = null;

        if ($previous !== null) {
            $songs = $this->songs([$gig->id, $previous->id]);
            $repeated = (int) round(count(array_intersect_key($songs[$gig->id], $songs[$previous->id])) / count($songs[$gig->id]) * 100);
        }

        return [
            'name' => $gig->name,
            'venue' => $gig->venue,
            'timezone' => $gig->timezone,
            'starts_at' => $gig->starts_at->toIso8601String(),
            'tracks' => $stats['plays']['count'],
            'minutes' => $stats['plays']['minutes'],
            'bpm' => $stats['bpm']['average'],
            'repeated' => $repeated,
            'stats_url' => route('admin.dj.gigs.stats', $gig),
        ];
    }

    /**
     * Songs in every one of the latest sets at the current or next gig's venue, or failing that
     * the last gig's. Null without at least two sets to compare.
     *
     * @return array{venue: string, sets: int, songs: list<array{title: string, artist: string|null}>, more: int}|null
     */
    public function venueRepeats(): ?array
    {
        $sets = null;

        foreach ([$this->currentGig->resolve(), $this->recorded()->first()] as $gig) {
            $atVenue = $this->atVenue($gig?->venue)->take(self::REPEAT_SETS);

            if ($gig !== null && $atVenue->count() > 1) {
                $sets = $atVenue;
                $venue = trim((string) $gig->venue);

                break;
            }
        }

        if ($sets === null) {
            return null;
        }

        $songs = $this->songs($sets->modelKeys());
        $repeats = array_intersect_key(...array_values($songs));

        // Most played across those sets first
        $plays = fn (string $key): int => array_sum(array_map(fn (array $set) => $set[$key]['plays'], $songs));
        $repeats = collect($repeats)
            ->map(fn (array $song, string $key) => [...$song, 'plays' => $plays($key)])
            ->sortBy([['plays', 'desc'], ['title', 'asc']])
            ->values();

        return [
            'venue' => $venue,
            'sets' => $sets->count(),
            'songs' => array_values($repeats->take(self::REPEATS_SHOWN)
                ->map(fn (array $song) => ['title' => $song['title'], 'artist' => $song['artist']])
                ->all()),
            'more' => max(0, $repeats->count() - self::REPEATS_SHOWN),
        ];
    }

    /**
     * Ended gigs with plays that count, latest first. A gig pinned as live hasn't ended.
     *
     * @return Collection<int, Gig>
     */
    protected function recorded(): Collection
    {
        return $this->recorded ??= Gig::query()
            ->where('ends_at', '<=', CarbonImmutable::now())
            ->where('is_pinned', false)
            ->whereHas('historySessions', fn (Builder $sessions) => $sessions
                ->where('include_in_stats', true)
                ->counted()
                ->whereHas('plays', fn (Builder $plays) => $plays->whereNotNull('played_at')))
            ->latest('starts_at')
            ->latest('id')
            ->get();
    }

    /**
     * @return Collection<int, Gig>
     */
    protected function atVenue(?string $venue): Collection
    {
        $key = self::venueKey($venue);

        return $key === null
            ? new Collection
            : $this->recorded()->filter(fn (Gig $gig) => self::venueKey($gig->venue) === $key)->values();
    }

    /**
     * Each gig's distinct songs, with how often each was played
     *
     * @param  array<int, int>  $gigIds
     * @return array<int, array<string, array{title: string, artist: string|null, plays: int}>>
     */
    protected function songs(array $gigIds): array
    {
        $songs = array_fill_keys($gigIds, []);

        HistoryPlay::query()
            ->whereHas('session', fn (Builder $sessions) => $sessions
                ->whereIn('gig_id', $gigIds)
                ->where('include_in_stats', true)
                ->counted())
            ->whereNotNull('played_at')
            ->with(['session', 'track.artist', 'track.canonicalTrack.artist', 'song.artist'])
            ->get()
            ->each(function (HistoryPlay $play) use (&$songs): void {
                $song = $play->playedSong();
                $key = $this->keys->key($song?->id, $play->displayArtist(), $play->displayTitle());
                $gigId = (int) $play->session->gig_id;

                $songs[$gigId][$key] ??= [
                    'title' => $song->title ?? $play->displayTitle(),
                    'artist' => $song === null ? $play->displayArtist() : $song->artist?->name,
                    'plays' => 0,
                ];
                $songs[$gigId][$key]['plays']++;
            });

        return $songs;
    }
}
