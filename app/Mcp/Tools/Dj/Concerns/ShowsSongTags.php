<?php

namespace App\Mcp\Tools\Dj\Concerns;

use App\Enums\Dj\SongTagCategory;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\SongTagAssignment;
use App\Services\Dj\Tags\SongTagger;

/**
 * How the DJ tools show a song's details and tags. For many songs, load `tagAssignments.tag` first.
 */
trait ShowsSongTags
{
    /**
     * @return array{bpm: float|null, key: string|null, energy: int|null, tags: array<string, list<string>>}
     */
    protected function songSound(CanonicalTrack $song): array
    {
        $tags = app(SongTagger::class)->tagsFor($song);
        $isEnergy = fn (SongTagAssignment $row): bool => $row->tag->category === SongTagCategory::Energy;

        return [
            'bpm' => $song->bpm === null ? null : (float) $song->bpm,
            'key' => $song->key?->value,
            'energy' => $tags->first($isEnergy)?->tag->position,
            // Only categories it has tags in
            'tags' => $tags->reject($isEnergy)
                ->groupBy(fn (SongTagAssignment $row) => $row->tag->category->value)
                ->map(fn ($rows) => array_values($rows->map(fn (SongTagAssignment $row) => $row->tag->name)->all()))
                ->all(),
        ];
    }
}
