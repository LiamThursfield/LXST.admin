<?php

namespace App\Data\Dj;

use App\Models\Dj\CanonicalTrack;

/**
 * A set put together from a brief, in running order
 */
readonly class BuiltSet
{
    /**
     * @param  list<CanonicalTrack>  $songs
     * @param  list<Mix>  $mixes  How each song mixes into the next, so one fewer than the songs
     * @param  list<int>  $playTimes  How long each song is played for, in seconds
     * @param  list<int>  $mustPlayIds
     * @param  bool  $isShort  Whether the candidates ran out before the set was full
     * @param  bool  $isLong  Whether the must plays alone take longer than the set
     * @param  int  $longestArtistRun  The most songs in a row by the same artist
     */
    public function __construct(
        public array $songs,
        public array $mixes,
        public array $playTimes,
        public array $mustPlayIds,
        public bool $isShort,
        public bool $isLong,
        public int $longestArtistRun,
    ) {}

    /**
     * How long the set is, in seconds
     */
    public function length(): int
    {
        return array_sum($this->playTimes);
    }

    public function isMustPlay(CanonicalTrack $song): bool
    {
        return in_array($song->id, $this->mustPlayIds, true);
    }
}
