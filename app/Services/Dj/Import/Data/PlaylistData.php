<?php

namespace App\Services\Dj\Import\Data;

/**
 * A playlist read from an import source, with its tracks in order
 */
final readonly class PlaylistData
{
    /**
     * @param  list<string>  $folders  The names of the folders it's in, outermost first
     * @param  list<string>  $sourceTrackIds  A track can be in it more than once
     */
    public function __construct(
        public string $sourcePlaylistId,
        public string $name,
        public array $folders,
        public array $sourceTrackIds,
    ) {}
}
