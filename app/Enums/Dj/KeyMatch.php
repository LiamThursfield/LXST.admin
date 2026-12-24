<?php

namespace App\Enums\Dj;

/**
 * How one song's key goes with the next one's, under a setlist's key rule
 */
enum KeyMatch: string
{
    case Same = 'same';

    case Compatible = 'compatible';

    /** Only once the next song is moved up or down by a semitone or two */
    case Shifted = 'shifted';

    case Clash = 'clash';
}
