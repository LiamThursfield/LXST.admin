<?php

namespace App\Services\Dj;

use App\Enums\Dj\SongTagCategory;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\LibraryPlaylist;
use App\Models\Dj\LibraryTrack;
use App\Models\Dj\SongTagAssignment;
use App\Services\Dj\Tags\SongTagger;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Songs as JSON for other tools, e.g. an AI on the DJ's own computer. Each song's `id`, and its copies',
 * are what the setlist builder reads back from an AI's reply, as #123 or #123/456.
 */
class SongExporter
{
    public const string FORMAT = 'lxst-songs';

    /** Goes up when something in the format changes, so tools can tell */
    public const int VERSION = 1;

    protected const int CHUNK = 500;

    public function __construct(protected SongTagger $tagger, protected SongCopies $copies, protected SongPlays $plays) {}

    /**
     * @param  Builder<CanonicalTrack>  $songs  Which songs. Those in no library's latest import are left out.
     * @return array{format: string, version: int, exported_at: string, count: int, songs: list<array<string, mixed>>}
     */
    public function export(Builder $songs): array
    {
        $plays = $this->plays->counts();
        $lastPlayed = $this->plays->lastPlayed();
        $items = [];

        $songs
            ->whereHas('libraryTracks', fn (Builder $tracks) => $tracks->present())
            ->with([
                'artist',
                'tagAssignments.tag',
                'libraryTracks' => fn ($tracks) => $tracks->present()->with(['library', 'playlists']),
            ])
            ->chunkById(self::CHUNK, function (Collection $chunk) use (&$items, $plays, $lastPlayed): void {
                foreach ($chunk as $song) {
                    $items[] = $this->item($song, $plays[$song->id] ?? 0, $lastPlayed[$song->id] ?? null);
                }
            });

        return [
            'format' => self::FORMAT,
            'version' => self::VERSION,
            'exported_at' => now()->toIso8601ZuluString(),
            'count' => count($items),
            'songs' => $items,
        ];
    }

    /**
     * @param  string|null  $lastPlayed  From the database, so in UTC
     * @return array<string, mixed>
     */
    protected function item(CanonicalTrack $song, int $plays, ?string $lastPlayed): array
    {
        $tags = $this->tagger->tagsFor($song)->groupBy(fn (SongTagAssignment $row) => $row->tag->category->value);
        $energy = $tags->get(SongTagCategory::Energy->value)?->first();

        return [
            'id' => $song->id,
            'title' => $song->title,
            'artist' => $song->artist?->name,
            // Rekordbox gives tracks it hasn't analysed a BPM of 0
            'bpm' => (float) $song->bpm > 0 ? (float) $song->bpm : null,
            // In Camelot notation, e.g. 8A
            'key' => $song->key?->camelot(),
            // In seconds
            'duration' => $song->duration,
            // 1 to 5
            'energy' => $energy === null ? null : (int) $energy->tag->name,
            'tags' => $this->tags($tags),
            'playlists' => array_values($song->libraryTracks
                ->flatMap(fn (LibraryTrack $track) => $track->playlists->map(fn (LibraryPlaylist $playlist) => $playlist->name))
                ->unique()
                ->sort()
                ->all()),
            // From the play history recorded here
            'plays' => $plays,
            'last_played_at' => $lastPlayed === null ? null : CarbonImmutable::parse($lastPlayed, 'UTC')->toIso8601ZuluString(),
            // Rekordbox's own count
            'rekordbox_plays' => $this->copies->plays($song->libraryTracks),
            // Intros, sound effects and the like
            'is_hidden_from_requests' => $song->isHiddenFromRequestsWithArtist(),
            // Only when there are several to choose from, the one to use first
            'copies' => array_map(fn (LibraryTrack $track) => [
                'id' => $track->id,
                'title' => $track->title,
                // Null for a file
                'service' => $track->service?->value,
                'duration' => $track->duration,
                'rekordbox_plays' => $track->play_count,
                'library' => $track->library->name,
            ], $this->copies($song)),
        ];
    }

    /**
     * Every category but energy, which is a number of its own
     *
     * @param  Collection<string, Collection<int, SongTagAssignment>>  $tags  By category
     * @return array<string, list<string>>
     */
    protected function tags(Collection $tags): array
    {
        $names = [];

        foreach (SongTagCategory::editable() as $category) {
            $names[$category->value] = array_values(($tags->get($category->value) ?? collect())
                ->map(fn (SongTagAssignment $row) => $row->tag->name)
                ->all());
        }

        return $names;
    }

    /**
     * @return list<LibraryTrack>
     */
    protected function copies(CanonicalTrack $song): array
    {
        $copies = $this->copies->sorted($song->libraryTracks);

        return $copies->count() < 2 ? [] : array_values($copies->all());
    }
}
