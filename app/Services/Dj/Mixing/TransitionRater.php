<?php

namespace App\Services\Dj\Mixing;

use App\Data\Dj\Mix;
use App\Data\Dj\MixingRules;
use App\Data\Dj\Transition;
use App\Enums\Dj\KeyMatch;
use App\Enums\Dj\KeyRule;
use App\Enums\Dj\MusicalKey;
use App\Enums\Dj\SetlistSongType;
use App\Enums\Dj\TempoMatch;
use App\Enums\Dj\TransitionRating;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\SongList;
use App\Models\Dj\SongListItem;

/**
 * Rates how well each song on a setlist mixes into the next, by BPM and key
 */
class TransitionRater
{
    /**
     * The transitions between a setlist's songs in running order, leaving out do not plays. Expects
     * `items.song` loaded.
     *
     * @return list<Transition>
     */
    public function forSetlist(SongList $setlist): array
    {
        $items = $setlist->items->reject(fn (SongListItem $item) => $item->type === SetlistSongType::DoNotPlay);

        return $this->rate(array_values($items->all()), $setlist->mixingRules());
    }

    /**
     * @param  list<SongListItem>  $items  in the order they're played
     * @return list<Transition>
     */
    public function rate(array $items, MixingRules $rules): array
    {
        $transitions = [];

        foreach ($this->mixes(array_map(fn (SongListItem $item) => $item->song, $items), $rules) as $index => $mix) {
            $transitions[] = new Transition($items[$index]->id, $items[$index + 1]->id, $mix->rating, $mix->bpm_change, $mix->tempo, $mix->key_match, $mix->key_shift);
        }

        return $transitions;
    }

    /**
     * How each song mixes into the next, where a song moved to match the last one stays moved for its own mix
     *
     * @param  list<CanonicalTrack|null>  $songs  In the order they're played
     * @return list<Mix> One fewer than the songs
     */
    public function mixes(array $songs, MixingRules $rules): array
    {
        $mixes = [];
        $shift = 0;

        foreach (array_slice($songs, 1) as $index => $song) {
            $mixes[] = $mix = $this->mix($songs[$index], $song, $rules, $shift);
            $shift = $mix->key_shift;
        }

        return $mixes;
    }

    /**
     * How well one song mixes into the next. A song without a record (a custom one) can't be rated.
     *
     * @param  int  $fromShift  How many semitones the first song is already shifted by, as it still is when it's mixed out of
     */
    public function mix(?CanonicalTrack $from, ?CanonicalTrack $to, MixingRules $rules, int $fromShift = 0): Mix
    {
        [$tempo, $bpmChange] = $this->tempo($this->bpm($from), $this->bpm($to), $rules);
        [$keyMatch, $shift] = $this->key($from?->key?->shifted($fromShift), $to?->key, $rules);

        return new Mix(
            rating: $this->rating($tempo, $bpmChange, $keyMatch, $rules),
            bpm_change: $bpmChange === null ? null : round($bpmChange, 1),
            tempo: $tempo,
            key_match: $keyMatch,
            key_shift: $shift,
        );
    }

    /**
     * Rekordbox gives tracks it hasn't analysed a BPM of 0
     */
    public function bpm(?CanonicalTrack $song): ?float
    {
        $bpm = (float) $song?->bpm;

        return $bpm > 0 ? $bpm : null;
    }

    /**
     * Whether enough is known about a song to tell what mixes with it
     */
    public function isKnown(CanonicalTrack $song, MixingRules $rules): bool
    {
        return $this->bpm($song) !== null && ($song->key !== null || $rules->key_rule === KeyRule::Off);
    }

    /**
     * Half and double time only count when the BPM itself is too far off
     *
     * @return array{TempoMatch, float}|array{null, null}
     */
    public function tempo(?float $from, ?float $to, MixingRules $rules): array
    {
        if ($from === null || $to === null) {
            return [null, null];
        }

        $change = fn (TempoMatch $tempo): float => ($to * $tempo->multiplier() - $from) / $from * 100;
        $asIs = $change(TempoMatch::Same);

        if (! $rules->allow_half_time || abs($asIs) <= $rules->max_bpm_change) {
            return [TempoMatch::Same, $asIs];
        }

        foreach ([TempoMatch::Half, TempoMatch::Double] as $tempo) {
            if (abs($change($tempo)) <= $rules->max_bpm_change) {
                return [$tempo, $change($tempo)];
            }
        }

        return [TempoMatch::Same, $asIs];
    }

    /**
     * How the keys match, and how far to move the next song if they only match shifted: as little as
     * possible, and up rather than down when both work
     *
     * @return array{KeyMatch|null, int}
     */
    public function key(?MusicalKey $from, ?MusicalKey $to, MixingRules $rules): array
    {
        if ($rules->key_rule === KeyRule::Off || $from === null || $to === null) {
            return [null, 0];
        }

        if ($from === $to) {
            return [KeyMatch::Same, 0];
        }

        if ($rules->key_rule->matches($from, $to)) {
            return [KeyMatch::Compatible, 0];
        }

        for ($semitones = 1; $semitones <= $rules->key_shift; $semitones++) {
            foreach ([$semitones, -$semitones] as $shift) {
                if ($rules->key_rule->matches($from, $to->shifted($shift))) {
                    return [KeyMatch::Shifted, $shift];
                }
            }
        }

        return [KeyMatch::Clash, 0];
    }

    protected function rating(?TempoMatch $tempo, ?float $bpmChange, ?KeyMatch $keyMatch, MixingRules $rules): TransitionRating
    {
        $bpmTooFar = $bpmChange !== null && abs($bpmChange) > $rules->max_bpm_change;

        // A broken rule is worth pointing out even when the rest isn't known
        if ($bpmTooFar || ($keyMatch === KeyMatch::Clash && $rules->key_required)) {
            return TransitionRating::Clash;
        }

        if ($tempo === null || ($keyMatch === null && $rules->key_rule !== KeyRule::Off)) {
            return TransitionRating::Unknown;
        }

        $needsCare = $tempo !== TempoMatch::Same || in_array($keyMatch, [KeyMatch::Shifted, KeyMatch::Clash], true);

        return $needsCare ? TransitionRating::Ok : TransitionRating::Good;
    }
}
