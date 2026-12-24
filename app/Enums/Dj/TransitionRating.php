<?php

namespace App\Enums\Dj;

use App\Enums\Traits\HasLabels;

/**
 * How well one song mixes into the next, under a setlist's mixing rules
 */
enum TransitionRating: string
{
    use HasLabels;

    /** Fits every rule as it is */
    case Good = 'good';

    /** Works, with something to know: a key shift, half or double time, or keys that clash when matching is only preferred */
    case Ok = 'ok';

    /** Breaks a rule */
    case Clash = 'clash';

    /** A BPM or key isn't known, e.g. for a song that isn't in the library */
    case Unknown = 'unknown';
}
