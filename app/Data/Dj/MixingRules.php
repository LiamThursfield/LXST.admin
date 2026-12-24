<?php

namespace App\Data\Dj;

use App\Enums\Dj\KeyRule;
use Spatie\LaravelData\Data;

/**
 * How a setlist's songs should mix into each other. The defaults are for setlists that haven't set
 * their own.
 */
class MixingRules extends Data
{
    /** The furthest a song can be moved: well-known vocals sound off beyond it */
    public const int MAX_KEY_SHIFT = 2;

    public function __construct(
        public KeyRule $key_rule = KeyRule::Fuzzy,
        /** Whether keys that don't match break the rules, rather than only being pointed out */
        public bool $key_required = false,
        /** How many semitones a song can be moved up or down to match. 0 means none. */
        public int $key_shift = 0,
        /** The biggest BPM change between two songs, as a percentage of the first one's */
        public float $max_bpm_change = 6.0,
        /** Whether 70 BPM can go into 140, and back */
        public bool $allow_half_time = true,
    ) {}
}
