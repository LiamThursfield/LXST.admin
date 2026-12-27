<?php

namespace App\Services\Dj;

use App\Enums\Dj\SongTagCategory;
use App\Models\Dj\Library;
use App\Models\Dj\LibraryPlaylist;
use App\Models\Dj\SongTag;
use App\Models\Dj\SongTagAssignment;

/**
 * What songs can be narrowed down by, for the pages that offer it
 */
class SongFilterOptions
{
    /** How many of the most used tags are offered to tap */
    protected const int QUICK_TAGS = 5;

    /**
     * Every tag by category, to filter by or add to songs
     *
     * @return list<array{value: string, label: string, is_single: bool, tags: list<array{id: int, name: string, is_hidden: bool}>}>
     */
    public function tags(): array
    {
        $tags = SongTag::query()->ordered()->get();

        return array_map(fn (SongTagCategory $category) => [
            ...$category->toSelectItem(),
            'is_single' => $category->isSingle(),
            'tags' => array_values($tags
                ->filter(fn (SongTag $tag) => $tag->category === $category)
                ->map(fn (SongTag $tag) => ['id' => $tag->id, 'name' => $tag->name, 'is_hidden' => $tag->is_hidden])
                ->all()),
        ], SongTagCategory::cases());
    }

    /**
     * The tags on the most songs, most used first, for filtering with one tap
     *
     * @return list<array{id: int, name: string}>
     */
    public function mostUsedTags(): array
    {
        $songsCounts = SongTagAssignment::query()
            ->counted()
            ->toBase()
            ->selectRaw('song_tag_id, count(distinct canonical_track_id) as songs_count')
            ->groupBy('song_tag_id')
            ->pluck('songs_count', 'song_tag_id');

        return array_values(SongTag::query()
            ->whereKey($songsCounts->keys()->all())
            ->where('is_hidden', false)
            ->ordered()
            ->get()
            ->reject(fn (SongTag $tag) => $tag->category->isSingle())
            ->sortByDesc(fn (SongTag $tag) => (int) $songsCounts[$tag->id])
            ->take(self::QUICK_TAGS)
            ->map(fn (SongTag $tag) => ['id' => $tag->id, 'name' => $tag->name])
            ->all());
    }

    /**
     * Playlists to filter by, for each library with any. Those with no tracks are left out.
     *
     * @return list<array{id: int, name: string, playlists: list<array{id: int, name: string, folders: list<string>}>}>
     */
    public function playlists(): array
    {
        $libraries = Library::query()
            ->with(['playlists' => fn ($playlists) => $playlists->whereHas('tracks')->ordered()])
            ->orderBy('name')
            ->get();

        return array_values($libraries
            ->filter(fn (Library $library) => $library->playlists->isNotEmpty())
            ->map(fn (Library $library) => [
                'id' => $library->id,
                'name' => $library->name,
                'playlists' => array_values($library->playlists
                    ->map(fn (LibraryPlaylist $playlist) => ['id' => $playlist->id, 'name' => $playlist->name, 'folders' => $playlist->folders])
                    ->all()),
            ])
            ->all());
    }
}
