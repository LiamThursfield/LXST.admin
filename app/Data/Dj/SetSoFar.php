<?php

namespace App\Data\Dj;

use App\Models\Dj\CanonicalTrack;

/**
 * A set being put together a song at a time, in running order. Unlike a built set, it can have the same
 * song twice and songs that aren't in the library, as a setlist can.
 */
readonly class SetSoFar
{
    /**
     * @param  list<CanonicalTrack>  $songs
     * @param  list<Mix>  $mixes  How each song mixes into the next, so one fewer than the songs
     * @param  list<int>  $playTimes  How long each song is played for, in seconds
     */
    public function __construct(
        public array $songs,
        public array $mixes,
        public array $playTimes,
    ) {}

    /**
     * How long the set is, in seconds
     */
    public function length(): int
    {
        return array_sum($this->playTimes);
    }

    /**
     * Whether it needs at least another half a song to be as long as was asked for
     *
     * @param  int|null  $minutes  Or null for a number of songs
     */
    public function isShortOf(?int $minutes, ?int $songs): bool
    {
        if ($this->songs === []) {
            return true;
        }

        return $minutes === null
            ? count($this->songs) < (int) $songs
            : $minutes * 60 - $this->length() >= $this->length() / count($this->songs) / 2;
    }
}
