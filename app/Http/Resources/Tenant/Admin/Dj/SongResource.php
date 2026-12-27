<?php

namespace App\Http\Resources\Tenant\Admin\Dj;

use App\Data\Dj\Mix;
use App\Data\Dj\NextSongSuggestions;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\SongTagAssignment;
use App\Services\Dj\Tags\SongTagger;
use Illuminate\Database\Eloquent\Collection;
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

    /**
     * A song in a set, which might not be in the library. Expects `artist` loaded.
     *
     * @return array{id: int|null, title: string, artist: string|null, bpm: float|null, key: array<string, mixed>|null}
     */
    public static function inSet(CanonicalTrack $song): array
    {
        return [
            // Null for a song that isn't in the library
            'id' => $song->exists ? $song->id : null,
            'title' => $song->title,
            'artist' => $song->artist?->name,
            // Rekordbox gives songs it hasn't analysed a BPM of 0
            'bpm' => (float) $song->bpm > 0 ? (float) $song->bpm : null,
            'key' => LibraryTrackResource::key($song->key),
        ];
    }

    /**
     * Songs that could be played next, with how the last one mixes into each
     *
     * @return list<array<string, mixed>>
     */
    public static function suggestions(NextSongSuggestions $suggested): array
    {
        (new Collection($suggested->songs))->load('tagAssignments.tag');

        return array_map(fn (CanonicalTrack $song, ?Mix $mix) => [
            ...self::inSet($song),
            'tags' => self::tags($song),
            'mix' => $mix,
        ], $suggested->songs, $suggested->mixes);
    }
}
