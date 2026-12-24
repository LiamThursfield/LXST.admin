<?php

namespace App\Services\Dj\Mixing;

use App\Data\Dj\BuiltSet;
use App\Data\Dj\MixingRules;
use App\Data\Dj\SetBrief;
use App\Enums\Dj\KeyMatch;
use App\Enums\Dj\KeyRule;
use App\Enums\Dj\MusicalKey;
use App\Enums\Dj\TempoMatch;
use App\Models\Dj\CanonicalTrack;
use App\Services\Dj\Matching\ArtistCredits;

/**
 * Picks and orders songs for a set, so each mixes into the next as well as it can.
 *
 * It's a beam search: it builds many part-made sets side by side, a song at a time, and keeps only
 * the most promising ones at each step. The same brief always gives the same set.
 *
 * @phpstan-type PartSet array{path: list<int>, used: array<int, true>, hash: int, shift: int, runs: array<int, int>, size: float, cost: float, musts: list<int>, mustSize: float, favourites: int}
 */
class SetBuilder
{
    /** How many part-made sets are kept at each step */
    protected const int BEAM = 40;

    /** How many of those can end on the same song, so they stay different from each other */
    protected const int PER_SONG = 4;

    /** What it costs to play an artist more times in a row than asked for: only breaking a BPM rule is worse */
    protected const float ARTIST_RUN = 9.0;

    /** What it costs that a BPM or key isn't known */
    protected const float UNKNOWN = 3.0;

    /** What it costs to pick another song over a favourite: more than a good mix ever does, but less than a clash */
    protected const float NOT_FAVOURITE = 1.0;

    /** @var list<CanonicalTrack> */
    protected array $songs = [];

    /** @var list<float> Each song's play time in seconds, or 1 when the set is a number of songs */
    protected array $sizes = [];

    /** @var array<int, float> What picking each song costs, by how far down the candidates it is */
    protected array $picks = [];

    // The songs' details as plain values, as they're each looked at thousands of times

    /** @var list<float|null> */
    protected array $bpms = [];

    /** @var list<MusicalKey|null> */
    protected array $keys = [];

    /** @var list<list<int>> A number for each name in the song's artist credit */
    protected array $artists = [];

    /** @var array<int, float> What each pair of songs costs, leaving out their keys */
    protected array $pairCosts = [];

    /** @var array<string, array{float, int}> What each pair of keys costs, and the next song's key shift */
    protected array $keyCosts = [];

    protected MixingRules $rules;

    protected ?int $end = null;

    protected float $target = 0;

    protected float $typicalSize = 1;

    protected int $mustCount = 0;

    /** How many favourites there are: they come straight after the must plays */
    protected int $favouriteCount = 0;

    protected ?int $maxArtistRun = null;

    public function __construct(protected TransitionRater $rater, protected ArtistCredits $credits) {}

    public function build(SetBrief $brief): BuiltSet
    {
        $this->prepare($brief);

        return $this->finished($brief, $this->search($brief));
    }

    /**
     * Keeps the songs in the order given, however they mix. The brief's first and last songs go there,
     * and any must play that isn't in the order goes where it mixes best.
     *
     * @param  list<CanonicalTrack>  $songs
     */
    public function inOrder(SetBrief $brief, array $songs): BuiltSet
    {
        $this->prepare(new SetBrief(
            rules: $brief->rules,
            mustPlay: $brief->mustPlay,
            candidates: $songs,
            start: $brief->start,
            end: $brief->end,
            minutes: $brief->minutes,
            songs: $brief->songs,
            maxArtistRun: $brief->maxArtistRun,
        ));

        $places = array_flip(array_map(fn (CanonicalTrack $song) => $song->id, $this->songs));
        $start = $brief->start === null ? null : $places[$brief->start->id];
        $path = array_values(array_unique(array_map(fn (CanonicalTrack $song) => $places[$song->id], $songs)));
        $path = array_values(array_diff($path, array_filter([$start, $this->end], fn (?int $index) => $index !== null)));
        $path = [...($start === null ? [] : [$start]), ...$path, ...($this->end === null ? [] : [$this->end])];

        for ($must = 0; $must < $this->mustCount; $must++) {
            if (! in_array($must, $path, true)) {
                array_splice($path, $this->bestPlace($path, $must, $start), 0, [$must]);
            }
        }

        return $this->finished($brief, $path);
    }

    /**
     * Where in the order a song adds least to what the mixes cost
     *
     * @param  list<int>  $path
     */
    protected function bestPlace(array $path, int $song, ?int $start): int
    {
        $costs = [];
        $last = count($path) - ($this->end === null ? 0 : 1);

        for ($place = $start === null ? 0 : 1; $place <= $last; $place++) {
            $before = $path[$place - 1] ?? null;
            $after = $path[$place] ?? null;
            $costs[$place] = ($before === null ? 0 : $this->mixCost($before, $song, 0)[0])
                + ($after === null ? 0 : $this->mixCost($song, $after, 0)[0])
                - ($before === null || $after === null ? 0 : $this->mixCost($before, $after, 0)[0]);
        }

        return $costs === [] ? 0 : (int) array_search(min($costs), $costs, true);
    }

    /**
     * @param  list<int>  $path  The set, as places in the songs
     */
    protected function finished(SetBrief $brief, array $path): BuiltSet
    {
        $songs = array_map(fn (int $index) => $this->songs[$index], $path);
        $mixes = [];
        $shift = 0;

        foreach (array_slice($songs, 1) as $index => $song) {
            $mixes[] = $mix = $this->rater->mix($songs[$index], $song, $this->rules, $shift);
            $shift = $mix->key_shift;
        }

        $size = array_sum(array_map(fn (int $index) => $this->sizes[$index], $path));
        $wanted = $this->mustPlay($brief);
        $runs = [];
        $longestRun = 0;

        foreach ($path as $index) {
            $runs = $this->runs($runs, $index);
            $longestRun = max($longestRun, 0, ...$runs);
        }

        return new BuiltSet(
            songs: $songs,
            mixes: $mixes,
            playTimes: array_map(fn (CanonicalTrack $song) => $this->rules->playTime($song->duration), $songs),
            mustPlayIds: array_map(fn (CanonicalTrack $song) => $song->id, $wanted),
            isShort: $this->target - $size >= $this->typicalSize / 2,
            isLong: count($path) === count($wanted) && $size - $this->target >= $this->typicalSize / 2,
            longestArtistRun: $longestRun,
        );
    }

    /**
     * The songs that have to be in the set, including those it starts and ends with
     *
     * @return list<CanonicalTrack>
     */
    protected function mustPlay(SetBrief $brief): array
    {
        return $this->unique([$brief->start, $brief->end, ...$brief->mustPlay]);
    }

    /**
     * @param  list<CanonicalTrack|null>  $songs
     * @return list<CanonicalTrack>
     */
    protected function unique(array $songs): array
    {
        $unique = [];

        foreach (array_filter($songs) as $song) {
            $unique[$song->id] ??= $song;
        }

        return array_values($unique);
    }

    protected function prepare(SetBrief $brief): void
    {
        $this->rules = $brief->rules;
        $this->pairCosts = [];
        $this->keyCosts = [];

        $wanted = $this->mustPlay($brief);
        $this->songs = $this->unique([...$wanted, ...$brief->favourites, ...$brief->candidates]);
        $this->mustCount = count($wanted);
        $this->end = $brief->end === null ? null : (int) array_search($brief->end, $this->songs, true);

        $this->bpms = array_map(fn (CanonicalTrack $song) => $this->rater->bpm($song), $this->songs);
        $this->keys = array_map(fn (CanonicalTrack $song) => $song->key, $this->songs);
        $this->artists = $this->artistNumbers();
        $this->maxArtistRun = $brief->maxArtistRun;

        $byTime = $brief->minutes !== null;
        $this->target = (float) ($byTime ? $brief->minutes * 60 : (int) $brief->songs);
        $this->sizes = array_map(fn (CanonicalTrack $song) => $byTime ? (float) $this->rules->playTime($song->duration) : 1.0, $this->songs);
        $this->typicalSize = $this->songs === [] ? 1.0 : max(1.0, array_sum($this->sizes) / count($this->sizes));

        $this->favouriteCount = count($this->unique([...$wanted, ...$brief->favourites])) - $this->mustCount;
        $candidateCount = max(1, count($this->songs) - $this->mustCount - $this->favouriteCount);
        $extra = $this->favouriteCount > 0 ? self::NOT_FAVOURITE : 0.0;
        // Must plays cost what a typical pick does, so going by cost doesn't pull them to either end
        $needed = max(0.0, $this->target / $this->typicalSize - $this->mustCount);
        $others = min($candidateCount, max(0.0, $needed - $this->favouriteCount));
        $typicalPick = $others * ($extra + 0.6 * $others / 2 / $candidateCount) / max(1.0, $needed);
        $this->picks = [];

        foreach (array_keys($this->songs) as $index) {
            $rank = $index - $this->mustCount - $this->favouriteCount;
            $this->picks[$index] = match (true) {
                $index < $this->mustCount => $typicalPick,
                $rank < 0 => 0.0,
                default => $extra + 0.6 * $rank / $candidateCount,
            };
        }
    }

    /**
     * Searches twice: freely, which can put off songs that are awkward to mix until they're all left
     * at the end, and placing the must plays evenly, which can miss that some go best together. The
     * set that mixes better is kept, wherever its must plays are.
     *
     * @return list<int> The best set found, as places in the songs
     */
    protected function search(SetBrief $brief): array
    {
        $free = $this->searchFor($brief, false);
        $even = $this->mustCount === 0 ? $free : $this->searchFor($brief, true);

        return $even['score'] < $free['score'] ? $even['path'] : $free['path'];
    }

    /**
     * @return array{path: list<int>, score: float}
     */
    protected function searchFor(SetBrief $brief, bool $evenly): array
    {
        $musts = array_values(array_filter(range(0, max(0, $this->mustCount - 1)), fn (int $index) => $index < $this->mustCount && $index !== $this->end));
        $empty = ['path' => [], 'used' => [], 'hash' => 0, 'shift' => 0, 'runs' => [], 'size' => 0.0, 'cost' => 0.0, 'musts' => $musts, 'mustSize' => (float) array_sum(array_map(fn (int $index) => $this->sizes[$index], $musts)), 'favourites' => 0];

        $beam = $brief->start === null
            ? [$empty]
            : [$this->extend($empty, (int) array_search($brief->start, $this->songs, true), 0.0, 0)];
        $best = null;

        while ($beam !== []) {
            $options = [];
            $scores = [];

            foreach ($beam as $place => $set) {
                $nextSongs = $this->nextSongs($set);

                if ($nextSongs === []) {
                    $finished = $this->finish($set);

                    if ($best === null || $finished['score'] < $best['score']) {
                        $best = $finished;
                    }

                    continue;
                }

                foreach ($nextSongs as $next) {
                    [$cost, $shift] = $this->step($set, $next);
                    $scores[] = $cost + $set['cost'] + $this->earlyFavourites($set, $next) + ($evenly ? $this->unevenness($set, $next) : 0);
                    $options[] = [$place, $next, $cost, $shift];
                }
            }

            $beam = $this->keepBest($beam, $options, $scores);
        }

        return $best ?? ['path' => [], 'score' => 0.0];
    }

    /**
     * The songs that could go next: any that fit, or once only the must plays do, just those. None
     * once the set is full.
     *
     * @param  PartSet  $set
     * @return list<int>
     */
    protected function nextSongs(array $set): array
    {
        $room = $this->target - $set['size'] - $set['mustSize'] - ($this->end === null ? 0 : $this->sizes[$this->end]);

        if ($room < $this->typicalSize / 2) {
            return $set['musts'];
        }

        $next = $set['musts'];

        for ($index = $this->mustCount; $index < count($this->songs); $index++) {
            if (! isset($set['used'][$index]) && $this->sizes[$index] <= $room + $this->typicalSize / 2) {
                $next[] = $index;
            }
        }

        return $next;
    }

    /**
     * @param  PartSet  $set
     * @return array{float, int} What adding the song costs, and its key shift
     */
    protected function step(array $set, int $next): array
    {
        $last = $set['path'][count($set['path']) - 1] ?? null;

        if ($last === null) {
            return [$this->picks[$next], 0];
        }

        [$cost, $shift] = $this->mixCost($last, $next, $set['shift']);

        if ($this->maxArtistRun !== null) {
            foreach ($this->artists[$next] as $artist) {
                if (($set['runs'][$artist] ?? 0) >= $this->maxArtistRun) {
                    $cost += self::ARTIST_RUN;

                    break;
                }
            }
        }

        return [$cost + $this->picks[$next], $shift];
    }

    /**
     * How many songs in a row each of the song's artists has played, once it's been played
     *
     * @param  array<int, int>  $before  The same for the song before it
     * @return array<int, int>
     */
    protected function runs(array $before, int $next): array
    {
        $runs = [];

        foreach ($this->artists[$next] as $artist) {
            $runs[$artist] = ($before[$artist] ?? 0) + 1;
        }

        return $runs;
    }

    /**
     * @return list<list<int>>
     */
    protected function artistNumbers(): array
    {
        $numbers = [];
        $artists = [];

        foreach ($this->songs as $song) {
            $artists[] = array_map(function (string $name) use (&$numbers): int {
                return $numbers[$name] ??= count($numbers);
            }, $this->credits->names($song->artist?->name));
        }

        return $artists;
    }

    protected function isFavourite(int $index): bool
    {
        return $index >= $this->mustCount && $index < $this->mustCount + $this->favouriteCount;
    }

    /**
     * Takes back what a set has saved by using favourites sooner than if they were spread through it.
     * Otherwise sets that use them all at the start look the most promising, wherever they mix best.
     *
     * @param  PartSet  $set
     */
    protected function earlyFavourites(array $set, int $next): float
    {
        if ($this->favouriteCount === 0) {
            return 0.0;
        }

        $used = $set['favourites'] + ($this->isFavourite($next) ? 1 : 0);
        $due = $this->favouriteCount * min(1.0, ($set['size'] + $this->sizes[$next]) / $this->target);

        return self::NOT_FAVOURITE * max(0.0, $used - $due);
    }

    /**
     * How far behind or ahead a set is with its must plays, if they were placed evenly
     *
     * @param  PartSet  $set
     */
    protected function unevenness(array $set, int $next): float
    {
        $total = $this->mustCount - ($this->end === null ? 0 : 1);
        $placed = $total - count($set['musts']) + ($next < $this->mustCount ? 1 : 0);
        $due = $total * min(1.0, ($set['size'] + $this->sizes[$next]) / $this->target);

        return $placed < $due ? $due - $placed : 0.5 * max(0.0, $placed - $due - 1);
    }

    /**
     * @param  list<PartSet>  $beam
     * @param  list<array{int, int, float, int}>  $options  Place in the beam, next song, cost and shift
     * @param  list<float>  $scores  How promising each option is: lower is better
     * @return list<PartSet>
     */
    protected function keepBest(array $beam, array $options, array $scores): array
    {
        asort($scores);

        // Looking ahead is slower, so only the leading options get it
        $leading = array_slice($scores, 0, self::BEAM * 6, true);

        foreach ($leading as $index => $score) {
            [$place, $next] = $options[$index];
            $leading[$index] = $score + $this->outOfReach($beam[$place], $next);
        }

        asort($leading);

        $kept = [];
        $seen = [];
        $perSong = [];

        foreach (array_keys($leading) as $index) {
            [$place, $next, $cost, $shift] = $options[$index];
            // The same songs in another order, ending the same way: the first is the better one
            $key = ($beam[$place]['hash'] ^ $this->hash($next)).'|'.$next.'|'.$shift.'|'.implode(',', $this->runs($beam[$place]['runs'], $next));

            if (isset($seen[$key]) || ($perSong[$next] ?? 0) >= self::PER_SONG) {
                continue;
            }

            $seen[$key] = true;
            $perSong[$next] = ($perSong[$next] ?? 0) + 1;
            $kept[] = $this->extend($beam[$place], $next, $cost, $shift);

            if (count($kept) === self::BEAM) {
                break;
            }
        }

        return $kept;
    }

    /**
     * What it costs that a must play, or the last song, is too far off in BPM to get to in the songs
     * that are left
     *
     * @param  PartSet  $set
     */
    protected function outOfReach(array $set, int $next): float
    {
        $songsLeft = max(1.0, ($this->target - $set['size'] - $this->sizes[$next]) / $this->typicalSize);
        $furthest = 0.0;

        foreach ($this->end === null ? $set['musts'] : [...$set['musts'], $this->end] as $must) {
            if ($must !== $next) {
                $furthest = max($furthest, $this->stepsBetween($next, $must));
            }
        }

        return 4 * max(0.0, $furthest - $songsLeft);
    }

    /**
     * The fewest songs it takes to get from one song's BPM to another's, within the rules
     */
    protected function stepsBetween(int $from, int $to): float
    {
        $fromBpm = $this->bpms[$from];
        $toBpm = $this->bpms[$to];

        if ($fromBpm === null || $toBpm === null) {
            return 0.0;
        }

        $distance = abs(log($toBpm / $fromBpm));

        if ($this->rules->allow_half_time) {
            $distance = min($distance, abs($distance - log(2)));
        }

        return $distance / log(1 + $this->rules->max_bpm_change / 100);
    }

    /**
     * @param  PartSet  $set
     * @return PartSet
     */
    protected function extend(array $set, int $next, float $cost, int $shift): array
    {
        $set['path'][] = $next;
        $set['used'][$next] = true;
        $set['hash'] ^= $this->hash($next);
        $set['shift'] = $shift;
        $set['runs'] = $this->runs($set['runs'], $next);
        $set['size'] += $this->sizes[$next];
        $set['cost'] += $cost;
        $set['favourites'] += $this->isFavourite($next) ? 1 : 0;

        if ($next < $this->mustCount && $next !== $this->end) {
            $set['musts'] = array_values(array_diff($set['musts'], [$next]));
            $set['mustSize'] -= $this->sizes[$next];
        }

        return $set;
    }

    /**
     * Adds the last song, and scores the whole set by its average song, as sets can differ in length
     *
     * @param  PartSet  $set
     * @return array{path: list<int>, score: float}
     */
    protected function finish(array $set): array
    {
        if ($this->end !== null && ! isset($set['used'][$this->end])) {
            [$cost, $shift] = $this->step($set, $this->end);
            $set = $this->extend($set, $this->end, $cost, $shift);
        }

        $offBy = abs($this->target - $set['size']) / $this->typicalSize;

        return ['path' => $set['path'], 'score' => ($set['cost'] + $offBy) / max(1, count($set['path']))];
    }

    /**
     * What a mix costs, and the next song's key shift: nothing for a perfect one, a little for one that
     * needs care, and a lot for one that breaks a rule
     *
     * @return array{float, int}
     */
    protected function mixCost(int $from, int $to, int $fromShift): array
    {
        $fromKey = $this->keys[$from];
        $toKey = $this->keys[$to];
        $pairCost = $this->pairCosts[$from * count($this->songs) + $to] ??= $this->pairCost($from, $to);
        [$keyCost, $shift] = $this->keyCosts[$fromKey?->value.'|'.$fromShift.'|'.$toKey?->value] ??= $this->keyCost($fromKey?->shifted($fromShift), $toKey);

        return [$pairCost + $keyCost, $shift];
    }

    protected function pairCost(int $from, int $to): float
    {
        [$tempo, $bpmChange] = $this->rater->tempo($this->bpms[$from], $this->bpms[$to], $this->rules);

        if ($tempo === null || $bpmChange === null) {
            return self::UNKNOWN;
        }

        $change = abs($bpmChange);
        $limit = $this->rules->max_bpm_change;

        return 0.4 * min(1.0, $change / $limit)
            + ($change > $limit ? 12 + ($change - $limit) / 2 : 0)
            + ($tempo === TempoMatch::Same ? 0 : 1.5);
    }

    /**
     * @return array{float, int}
     */
    protected function keyCost(?MusicalKey $from, ?MusicalKey $to): array
    {
        [$match, $shift] = $this->rater->key($from, $to, $this->rules);

        return [match ($match) {
            KeyMatch::Same, KeyMatch::Compatible => 0.0,
            KeyMatch::Shifted => 0.5 + abs($shift) / 2,
            KeyMatch::Clash => $this->rules->key_required ? 10.0 : 3.0,
            null => $this->rules->key_rule === KeyRule::Off ? 0.0 : self::UNKNOWN,
        }, $shift];
    }

    /**
     * A number for each song, so the songs in a set can be compared whatever their order
     */
    protected function hash(int $index): int
    {
        return crc32("song {$index}") << 20 ^ crc32("set {$index}");
    }
}
