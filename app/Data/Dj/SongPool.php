<?php

namespace App\Data\Dj;

use App\Enums\Dj\SongPreference;
use App\Enums\Dj\TagMatch;

/**
 * Which of the DJ's songs a set can be filled from, and which of those to favour. Anything left
 * empty doesn't narrow them down.
 */
readonly class SongPool
{
    /**
     * @param  list<int>  $tagIds
     * @param  list<int>  $energy  Songs at any of the levels
     * @param  float|null  $minMinutes  Only songs at least this long
     * @param  float|null  $maxMinutes  Only songs at most this long
     * @param  list<int>  $playlistIds  Songs in any of the playlists
     * @param  list<int>  $artistIds  Songs by any of the artists, on their own or with others
     * @param  list<int>  $excludedIds  Songs never to pick
     * @param  string  $search  Only songs with a title or artist like this
     */
    public function __construct(
        public array $tagIds = [],
        public TagMatch $tagMatch = TagMatch::Any,
        public array $energy = [],
        public ?float $bpmMin = null,
        public ?float $bpmMax = null,
        public ?float $minMinutes = null,
        public ?float $maxMinutes = null,
        public array $playlistIds = [],
        public array $artistIds = [],
        public array $excludedIds = [],
        public SongPreference $preference = SongPreference::Fresh,
        public string $search = '',
    ) {}
}
