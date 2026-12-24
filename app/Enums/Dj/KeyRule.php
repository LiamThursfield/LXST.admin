<?php

namespace App\Enums\Dj;

use App\Enums\Traits\HasLabels;

/**
 * Which keys count as mixing well together
 */
enum KeyRule: string
{
    use HasLabels;

    /** Keys aren't looked at */
    case Off = 'off';

    /** The Camelot wheel's rule: the same key, its neighbours, and its relative major or minor */
    case Harmonic = 'harmonic';

    /**
     * Harmonic, plus the neighbours' relative keys: the same or a neighbouring number, whatever the letter
     *
     * @see https://www.digitaldjtips.com/fuzzy-keymixing-the-new-way-to-dj/
     */
    case Fuzzy = 'fuzzy';

    public function matches(MusicalKey $from, MusicalKey $to): bool
    {
        return match ($this) {
            self::Off => true,
            self::Harmonic => in_array($to, $from->compatible(), true),
            self::Fuzzy => $from->stepsTo($to) <= 1,
        };
    }
}
