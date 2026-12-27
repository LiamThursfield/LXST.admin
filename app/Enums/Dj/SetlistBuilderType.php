<?php

namespace App\Enums\Dj;

use App\Enums\Traits\HasLabels;

/**
 * How a set is built. Each has its own options and start screen in the setlist builder.
 */
enum SetlistBuilderType: string
{
    use HasLabels;

    /** The app picks the songs and orders them */
    case Automatic = 'automatic';

    /** The DJ picks each song, from suggestions that mix well with the last one */
    case SongBySong = 'song_by_song';

    /** The DJ's own AI picks the songs */
    case Ai = 'ai';
}
