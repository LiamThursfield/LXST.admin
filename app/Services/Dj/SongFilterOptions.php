<?php

namespace App\Services\Dj;

use App\Enums\Dj\SongTagCategory;
use App\Models\Dj\Library;
use App\Models\Dj\LibraryPlaylist;
use App\Models\Dj\SongTag;

/**
 * What songs can be narrowed down by, for the pages that offer it
 */
class SongFilterOptions
{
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
