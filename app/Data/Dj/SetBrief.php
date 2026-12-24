<?php

namespace App\Data\Dj;

use App\Models\Dj\CanonicalTrack;

/**
 * What a set should be made from: its songs, how long it is and how they should mix
 */
readonly class SetBrief
{
    /** How many songs in a row an artist can have, unless the DJ says otherwise */
    public const int ARTIST_RUN = 2;

    /**
     * @param  list<CanonicalTrack>  $mustPlay  Always in the set, wherever they fit best
     * @param  list<CanonicalTrack>  $candidates  To fill the rest of the set from, best first
     * @param  int|null  $minutes  How long the set is, or null to go by the number of songs
     * @param  int|null  $songs  How many songs the set has, when it isn't going by time
     * @param  int|null  $maxArtistRun  The most songs in a row by the same artist, or null for no limit
     */
    public function __construct(
        public MixingRules $rules,
        public array $mustPlay = [],
        public array $candidates = [],
        public ?CanonicalTrack $start = null,
        public ?CanonicalTrack $end = null,
        public ?int $minutes = null,
        public ?int $songs = null,
        public ?int $maxArtistRun = self::ARTIST_RUN,
    ) {}
}
