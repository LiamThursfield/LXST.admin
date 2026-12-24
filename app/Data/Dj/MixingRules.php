<?php

namespace App\Data\Dj;

use App\Enums\Dj\KeyRule;
use Spatie\LaravelData\Data;

/**
 * How a setlist's songs should mix into each other, and how much of each is played. The defaults are
 * for setlists that haven't set their own.
 */
class MixingRules extends Data
{
    /** The furthest a song can be moved: well-known vocals sound off beyond it */
    public const int MAX_KEY_SHIFT = 2;

    /** A song's length in seconds when it isn't known, e.g. a custom song */
    public const int TYPICAL_DURATION = 220;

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
        /** How much of each song is played, as a percentage: songs are rarely played end to end */
        public int $play_percent = 65,
        /** The same time for every song instead, in seconds */
        public ?int $play_seconds = null,
    ) {}

    /**
     * How long a song is played for, in seconds, from its length
     */
    public function playTime(?int $duration): int
    {
        $known = $duration !== null && $duration > 0;

        if ($this->play_seconds !== null) {
            return $known ? min($this->play_seconds, $duration) : $this->play_seconds;
        }

        return (int) round(($known ? $duration : self::TYPICAL_DURATION) * $this->play_percent / 100);
    }
}
