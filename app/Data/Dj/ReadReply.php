<?php

namespace App\Data\Dj;

/**
 * The songs in an AI's reply
 */
readonly class ReadReply
{
    /**
     * @param  list<int>  $songIds  In the reply's order, each once
     * @param  list<string>  $unread  Lines that name a song there isn't, or that don't match the number they give
     */
    public function __construct(
        public array $songIds,
        public array $unread,
    ) {}
}
