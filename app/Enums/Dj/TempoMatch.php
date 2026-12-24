<?php

namespace App\Enums\Dj;

/**
 * How the next song's BPM is counted against the one before
 */
enum TempoMatch: string
{
    case Same = 'same';

    /** The next song has about half the BPM, e.g. 140 into 70 */
    case Half = 'half';

    /** The next song has about double the BPM, e.g. 70 into 140 */
    case Double = 'double';

    /**
     * What to multiply the next song's BPM by to compare it
     */
    public function multiplier(): float
    {
        return match ($this) {
            self::Same => 1.0,
            self::Half => 2.0,
            self::Double => 0.5,
        };
    }
}
