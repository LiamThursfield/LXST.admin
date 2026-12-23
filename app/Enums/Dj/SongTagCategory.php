<?php

namespace App\Enums\Dj;

use App\Enums\Traits\HasLabels;

/**
 * What a song tag describes. Fixed, so a setlist builder can rely on them.
 */
enum SongTagCategory: string
{
    use HasLabels;

    case Genre = 'genre';
    case Mood = 'mood';
    /** When in a set it works, e.g. "Peak Time" */
    case Moment = 'moment';
    /** The kind of place or event it suits, e.g. "Beach Club" */
    case Setting = 'setting';
    /** Anything useful that fits none of the others, e.g. "Quick Mix" or "Explicit" */
    case General = 'general';
    /** One of five fixed levels, 1 to 5 */
    case Energy = 'energy';

    /**
     * Whether a song has only one tag of the category, from its highest source
     */
    public function isSingle(): bool
    {
        return $this === self::Energy;
    }

    /**
     * Whether a song without a tag of the category isn't missing anything
     */
    public function isOptional(): bool
    {
        return $this === self::General;
    }

    /**
     * Whether its tags are set in code, so the DJ can't change the list
     */
    public function isFixed(): bool
    {
        return $this === self::Energy;
    }

    /**
     * Those whose list of tags the DJ can change
     *
     * @return list<self>
     */
    public static function editable(): array
    {
        return array_values(array_filter(self::cases(), fn (self $category) => ! $category->isFixed()));
    }
}
