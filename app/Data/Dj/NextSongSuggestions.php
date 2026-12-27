<?php

namespace App\Data\Dj;

use App\Models\Dj\CanonicalTrack;

/**
 * Songs that could be played next
 */
readonly class NextSongSuggestions
{
    /**
     * @param  list<CanonicalTrack>  $songs
     * @param  list<Mix|null>  $mixes  How the last song mixes into each, or null when there isn't a last song
     * @param  int  $mixingCount  How many songs in all mix well with the last one, or could go first
     */
    public function __construct(
        public array $songs = [],
        public array $mixes = [],
        public int $mixingCount = 0,
    ) {}
}
