<?php

namespace App\Services\Dj\Search;

/**
 * How well a song matches a search, best (lowest) first
 */
enum SongMatch: int
{
    /** The search is the title */
    case Title = 0;

    /** The search is the artist's name, or the title and artist together */
    case Artist = 1;

    /** The title starts with the search */
    case TitleStart = 2;

    /** Every word searched for is a word in the title or artist */
    case Words = 3;

    /** Every word starts one in the title or artist, e.g. while still typing */
    case WordStarts = 4;

    /** Every word is somewhere in the title or artist */
    case Anywhere = 5;

    /** Every word is there once small typos are allowed */
    case Typo = 6;
}
