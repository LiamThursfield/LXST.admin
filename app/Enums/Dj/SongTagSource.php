<?php

namespace App\Enums\Dj;

use App\Enums\Traits\HasLabels;

/**
 * Where a song's tag came from
 */
enum SongTagSource: string
{
    use HasLabels;

    case Manual = 'manual';
    case Rekordbox = 'rekordbox';
    case Ai = 'ai';

    /**
     * Its place in the order of precedence: the lowest number wins
     */
    public function rank(): int
    {
        return match ($this) {
            self::Manual => 1,
            self::Rekordbox => 2,
            self::Ai => 3,
        };
    }

    /**
     * The sources that win over it
     *
     * @return list<self>
     */
    public function higher(): array
    {
        return array_values(array_filter(self::cases(), fn (self $source) => $source->rank() < $this->rank()));
    }
}
