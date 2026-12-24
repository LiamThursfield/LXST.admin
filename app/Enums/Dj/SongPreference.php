<?php

namespace App\Enums\Dj;

use App\Enums\Traits\HasLabels;

/**
 * Which songs a set favours, when lots would mix equally well
 */
enum SongPreference: string
{
    use HasLabels;

    /** At random, so building again gives a different set */
    case Fresh = 'fresh';
    case MostPlayed = 'most_played';
    case RarelyPlayed = 'rarely_played';
}
