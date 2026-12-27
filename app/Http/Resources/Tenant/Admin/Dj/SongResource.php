<?php

namespace App\Http\Resources\Tenant\Admin\Dj;

use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\SongTagAssignment;
use App\Services\Dj\Tags\SongTagger;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A canonical track ("song"), as listed when browsing. Expects `artist` and
 * `tagAssignments.tag` loaded, and `library_tracks_count` and `libraries_count` counted.
 */
class SongResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var CanonicalTrack $song */
        $song = $this->resource;

        return [
            'id' => $song->id,
            'title' => $song->title,
            'artist' => $song->artist === null ? null : ['id' => $song->artist->id, 'name' => $song->artist->name],
            'bpm' => $song->bpm === null ? null : (float) $song->bpm,
            'duration' => $song->formattedDuration(),
            'key' => LibraryTrackResource::key($song->key),
            'is_verified' => $song->isVerified(),
            'is_hidden_from_requests' => $song->isHiddenFromRequests(),
            'is_artist_hidden_from_requests' => $song->artist?->isHiddenFromRequests() ?? false,
            'library_tracks_count' => (int) $song->getAttribute('library_tracks_count'),
            'libraries_count' => (int) $song->getAttribute('libraries_count'),
            'tags' => self::tags($song),
            'url' => route('admin.dj.songs.show', $song),
        ];
    }

    /**
     * A song's tags in a list. Expects `tagAssignments.tag` loaded.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function tags(CanonicalTrack $song): array
    {
        return app(SongTagger::class)->tagsFor($song)->map(fn (SongTagAssignment $row) => [
            'id' => $row->tag->id,
            'name' => $row->tag->name,
            'category' => $row->tag->category->value,
            'source' => $row->source->value,
            'source_label' => $row->source->label(),
            'needs_review' => $row->isAwaitingReview(),
        ])->all();
    }
}
