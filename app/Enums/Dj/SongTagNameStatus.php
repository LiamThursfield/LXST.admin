<?php

namespace App\Enums\Dj;

use App\Enums\Traits\HasLabels;

/**
 * What's known about a My Tag or genre name from Rekordbox
 */
enum SongTagNameStatus: string
{
    use HasLabels;

    /** Means nothing yet, so someone has to say */
    case Unmatched = 'unmatched';
    case Matched = 'matched';
    case Ignored = 'ignored';
}
