<?php

namespace App\Models\Dj\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * For tracks, whose duration is stored in seconds
 *
 * @property int|null $duration
 */
trait HasDuration
{
    /**
     * The duration as minutes and seconds, e.g. 3:45, or null when it isn't known
     */
    public function formattedDuration(): ?string
    {
        if ($this->duration === null) {
            return null;
        }

        return sprintf('%d:%02d', intdiv($this->duration, 60), $this->duration % 60);
    }

    /**
     * Tracks at least, and at most, this many minutes long (null for no limit). Those whose length
     * isn't known are left out by either.
     *
     * @param  Builder<static>  $query
     */
    public function scopeLengthBetween(Builder $query, ?float $minMinutes, ?float $maxMinutes): void
    {
        $column = $query->qualifyColumn('duration');

        if ($minMinutes !== null) {
            $query->where($column, '>=', (int) round($minMinutes * 60));
        }

        if ($maxMinutes !== null) {
            $query->where($column, '<=', (int) round($maxMinutes * 60));
        }
    }
}
