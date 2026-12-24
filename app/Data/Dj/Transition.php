<?php

namespace App\Data\Dj;

use App\Enums\Dj\KeyMatch;
use App\Enums\Dj\TempoMatch;
use App\Enums\Dj\TransitionRating;
use Spatie\LaravelData\Data;

/**
 * One song on a setlist mixing into the next
 */
class Transition extends Data
{
    public function __construct(
        public int $from_item_id,
        public int $to_item_id,
        public TransitionRating $rating,
        /** The change in BPM as a percentage, after counting half or double time; null when a BPM isn't known */
        public ?float $bpm_change,
        public ?TempoMatch $tempo,
        /** Null when a key isn't known, or keys aren't looked at */
        public ?KeyMatch $key_match,
        /** How many semitones to move the next song by, when it only matches shifted */
        public int $key_shift = 0,
    ) {}
}
