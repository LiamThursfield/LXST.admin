<?php

namespace App\Services\Dj\Tags;

use App\Enums\Dj\SongTagCategory;
use App\Enums\Dj\SongTagSource;
use App\Models\Dj\LibraryTrack;
use App\Models\Dj\SongTag;
use App\Models\Dj\SongTagAssignment;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Keeps songs' Rekordbox tags as their library tracks have them: the My Tags and genres of every
 * track still in a library, as song tags (see RekordboxNames), and the tags its playlists are linked to
 * (see PlaylistTags). It works them out afresh each time and
 * only ever changes Rekordbox's own rows, so tags added or taken off by hand, and AI's, stay as they are.
 */
class RekordboxTagger
{
    protected const int CHUNK = 500;

    public function __construct(
        protected RekordboxNames $names,
        protected PlaylistTags $playlists,
    ) {}

    /**
     * @param  iterable<int>  $songIds
     * @return int How many songs' Rekordbox tags changed
     */
    public function sync(iterable $songIds): int
    {
        $tagIds = $this->names->tagIdsByKey();
        $tags = SongTag::query()->get()->keyBy('id');
        $changed = 0;

        foreach (collect($songIds)->unique()->chunk(self::CHUNK) as $chunk) {
            $changed += DB::transaction(fn (): int => $this->syncChunk(array_values($chunk->all()), $tagIds, $tags));
        }

        return $changed;
    }

    /**
     * Every song in a library, or that still has a Rekordbox tag
     *
     * @return int How many songs' Rekordbox tags changed
     */
    public function syncAll(): int
    {
        return $this->sync([
            ...LibraryTrack::query()->whereNotNull('canonical_track_id')->distinct()->pluck('canonical_track_id'),
            ...SongTagAssignment::query()->where('source', SongTagSource::Rekordbox)->distinct()->pluck('canonical_track_id'),
        ]);
    }

    /**
     * Songs with any of the names, after what they mean has changed
     *
     * @param  list<string>  $keys  See SongTag::keyFor()
     * @return int How many songs' Rekordbox tags changed
     */
    public function syncNames(array $keys): int
    {
        return $this->sync($this->names->songIdsWith($keys));
    }

    /**
     * @param  list<int>  $songIds
     * @param  array<string, list<int>>  $tagIds  By name key
     * @param  Collection<int, SongTag>  $tags
     */
    protected function syncChunk(array $songIds, array $tagIds, Collection $tags): int
    {
        $wanted = [];

        foreach ($this->names->used($songIds)->get() as $row) {
            foreach ($tagIds[SongTag::keyFor((string) $row->name)] ?? [] as $tagId) {
                $wanted[(int) $row->canonical_track_id][$tagId] = true;
            }
        }

        foreach ($this->playlists->used($songIds)->toBase()->get() as $row) {
            $wanted[(int) $row->canonical_track_id][(int) $row->song_tag_id] = true;
        }

        $existing = SongTagAssignment::query()
            ->whereIn('canonical_track_id', $songIds)
            ->where('source', SongTagSource::Rekordbox)
            ->lockForUpdate()
            ->get(['id', 'canonical_track_id', 'song_tag_id'])
            ->groupBy('canonical_track_id');

        $add = [];
        $delete = [];
        $changed = 0;

        foreach ($songIds as $songId) {
            $rows = $existing->get($songId, new Collection)->keyBy('song_tag_id');
            $songTagIds = $this->oneOfEachSingleCategory(array_keys($wanted[$songId] ?? []), $tags);

            // Hidden tags stay on the songs that have them, but aren't given to others
            $adding = array_filter($songTagIds, fn (int $tagId) => ! $rows->has($tagId) && ! $tags->get($tagId)?->is_hidden);
            $deleting = $rows->reject(fn (SongTagAssignment $row) => in_array($row->song_tag_id, $songTagIds, true))->modelKeys();

            array_push($add, ...array_map(fn (int $tagId) => [
                'canonical_track_id' => $songId,
                'song_tag_id' => $tagId,
                'source' => SongTagSource::Rekordbox->value,
                'is_removed' => false,
            ], array_values($adding)));
            array_push($delete, ...$deleting);

            $changed += $adding === [] && $deleting === [] ? 0 : 1;
        }

        SongTagAssignment::query()->whereKey($delete)->delete();
        // Another import could have added one since
        SongTagAssignment::query()->upsert($add, ['canonical_track_id', 'song_tag_id', 'source'], ['updated_at']);

        return $changed;
    }

    /**
     * Leaves the highest where names and playlists mean several of a category a song has only one of, i.e. energy
     *
     * @param  list<int>  $tagIds
     * @param  Collection<int, SongTag>  $tags
     * @return list<int>
     */
    protected function oneOfEachSingleCategory(array $tagIds, Collection $tags): array
    {
        $chosen = $tags->only($tagIds);

        foreach (array_filter(SongTagCategory::cases(), fn (SongTagCategory $category) => $category->isSingle()) as $category) {
            $highest = $chosen->where('category', $category)->sortByDesc('position')->first();
            $chosen = $chosen->reject(fn (SongTag $tag) => $tag->category === $category && $tag->isNot($highest));
        }

        return array_values($chosen->modelKeys());
    }
}
