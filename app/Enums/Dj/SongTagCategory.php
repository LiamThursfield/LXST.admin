<?php

namespace App\Enums\Dj;

use App\Enums\Traits\HasLabels;

/**
 * What a song tag describes. Fixed, so a setlist builder can rely on them.
 */
enum SongTagCategory: string
{
    use HasLabels;

    case Genre = 'genre';
    case Mood = 'mood';
    /** When in a set it works, e.g. "Peak Time" */
    case Moment = 'moment';
    /** The kind of place or event it suits, e.g. "Beach Club" */
    case Setting = 'setting';
    /** One of five fixed levels, 1 to 5 */
    case Energy = 'energy';

    /**
     * Whether a song has only one tag of the category, from its highest source
     */
    public function isSingle(): bool
    {
        return $this === self::Energy;
    }
}
