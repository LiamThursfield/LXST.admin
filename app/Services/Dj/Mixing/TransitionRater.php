<?php

namespace App\Services\Dj\Mixing;

use App\Data\Dj\MixingRules;
use App\Data\Dj\Transition;
use App\Enums\Dj\KeyMatch;
use App\Enums\Dj\KeyRule;
use App\Enums\Dj\MusicalKey;
use App\Enums\Dj\SetlistSongType;
use App\Enums\Dj\TempoMatch;
use App\Enums\Dj\TransitionRating;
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
        $shift = 0;

        foreach (array_slice($items, 1) as $index => $to) {
            $from = $items[$index];
            // A shifted song is still shifted when it's mixed out of
            $transition = $this->transition($from, $to, $rules, $from->song?->key?->shifted($shift));
            $shift = $transition->key_shift;
            $transitions[] = $transition;
        }

        return $transitions;
    }

    protected function transition(SongListItem $from, SongListItem $to, MixingRules $rules, ?MusicalKey $fromKey): Transition
    {
        [$tempo, $bpmChange] = $this->tempo($this->bpm($from), $this->bpm($to), $rules);
        [$keyMatch, $shift] = $this->key($fromKey, $to->song?->key, $rules);

        return new Transition(
            from_item_id: $from->id,
            to_item_id: $to->id,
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
    protected function bpm(SongListItem $item): ?float
    {
        $bpm = (float) $item->song?->bpm;

        return $bpm > 0 ? $bpm : null;
    }

    /**
     * Half and double time only count when the BPM itself is too far off
     *
     * @return array{TempoMatch, float}|array{null, null}
     */
    protected function tempo(?float $from, ?float $to, MixingRules $rules): array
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
    protected function key(?MusicalKey $from, ?MusicalKey $to, MixingRules $rules): array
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
