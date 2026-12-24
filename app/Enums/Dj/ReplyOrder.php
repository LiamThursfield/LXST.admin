<?php

namespace App\Enums\Dj;

/**
 * Who puts the songs from an AI's reply in order
 */
enum ReplyOrder: string
{
    /** The builder, so they mix as well as they can */
    case Builder = 'builder';

    /** The AI: its order is kept */
    case Reply = 'reply';
}
