<?php

namespace App\Services\Dj\Tags;

use App\Enums\Dj\SongTagCategory;
use App\Enums\Dj\SongTagNameStatus;
use App\Models\Dj\LibraryTrack;
use App\Models\Dj\SongTag;
use App\Models\Dj\SongTagName;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * The My Tag and genre names in the DJ's libraries, and the song tags each means: those with the same
 * name, ignoring case, punctuation and spaces, unless it's been pointed at others or ignored.
 *
 * This only says what names mean. RekordboxTagger puts it on the songs.
 */
class RekordboxNames
{
    /**
     * The tags each name means, by its key. Ignored names have none, and unmatched ones are left out.
     *
     * @return array<string, list<int>>
     */
    public function tagIdsByKey(): array
    {
        $tagIds = [];

        // Not energy levels, as a name like "4" is more likely to be something else. One can be pointed at a level.
        foreach (SongTag::query()->whereNot('category', SongTagCategory::Energy)->ordered()->get(['id', 'match_key']) as $tag) {
            $tagIds[$tag->match_key][] = $tag->id;
        }

        foreach (SongTagName::query()->with('tags:id')->get() as $name) {
            if ($name->is_ignored || $name->tags->isNotEmpty()) {
                $tagIds[$name->match_key] = array_values($name->tags->map(fn (SongTag $tag): int => $tag->id)->all());
            }
        }

        return $tagIds;
    }

    /**
     * Every name on a song's tracks: one row per song and name, for tracks still in a library
     *
     * @param  list<int>|null  $songIds  Only these songs
     */
    public function used(?array $songIds = null): QueryBuilder
    {
        $tracks = fn (): Builder => LibraryTrack::query()
            ->present()
            ->whereNotNull('canonical_track_id')
            ->when($songIds !== null, fn (Builder $query) => $query->whereIn('canonical_track_id', $songIds ?? []));

        $myTags = $tracks()
            ->join('dj_library_tag_track', 'dj_library_tag_track.library_track_id', '=', 'dj_library_tracks.id')
            ->join('dj_library_tags', 'dj_library_tags.id', '=', 'dj_library_tag_track.library_tag_id')
            ->select('canonical_track_id', 'dj_library_tags.name');

        return $tracks()
            ->whereNotNull('genre')
            ->select('canonical_track_id', 'genre as name')
            ->toBase()
            ->union($myTags->toBase());
    }

    /**
     * The names in the libraries, most used first, with what each means
     *
     * @return list<array{key: string, name: string, status: SongTagNameStatus, songs_count: int, is_saved: bool, tag_ids: list<int>}>
     */
    public function all(): array
    {
        $songs = [];
        $spellings = [];

        foreach ($this->usedByKey() as $key => [$songId, $name]) {
            $songs[$key][$songId] = true;
            $spellings[$key][$name] = ($spellings[$key][$name] ?? 0) + 1;
        }

        $tagIds = $this->tagIdsByKey();
        $savedKeys = array_flip(SongTagName::query()->pluck('match_key')->all());
        $names = [];

        foreach ($songs as $key => $songIds) {
            // PHP turns a key like "90" into a number
            $key = (string) $key;

            $names[] = [
                'key' => $key,
                // Spelt the way it usually is
                'name' => (string) array_search(max($spellings[$key]), $spellings[$key], true),
                'status' => match ($tagIds[$key] ?? null) {
                    null => SongTagNameStatus::Unmatched,
                    [] => SongTagNameStatus::Ignored,
                    default => SongTagNameStatus::Matched,
                },
                'songs_count' => count($songIds),
                'is_saved' => isset($savedKeys[$key]),
                'tag_ids' => $tagIds[$key] ?? [],
            ];
        }

        usort($names, fn (array $a, array $b) => [$b['songs_count'], $a['name']] <=> [$a['songs_count'], $b['name']]);

        return $names;
    }

    /**
     * Songs with any of the names, by their keys
     *
     * @param  list<string>  $keys
     * @return list<int>
     */
    public function songIdsWith(array $keys): array
    {
        $songIds = [];

        foreach ($this->usedByKey() as $key => [$songId]) {
            if (in_array($key, $keys, true)) {
                $songIds[$songId] = true;
            }
        }

        return array_keys($songIds);
    }

    /**
     * The keys of the names that mean a tag
     *
     * @return list<string>
     */
    public function keysFor(SongTag $tag): array
    {
        return array_map(strval(...), array_keys(array_filter($this->tagIdsByKey(), fn (array $tagIds) => in_array($tag->id, $tagIds, true))));
    }

    /**
     * Makes a name mean these tags, whatever it meant before
     *
     * @param  list<int>  $tagIds
     */
    public function point(string $name, array $tagIds): SongTagName
    {
        return DB::transaction(function () use ($name, $tagIds): SongTagName {
            $saved = $this->save($name, isIgnored: false);
            $saved->tags()->sync($tagIds);

            return $saved;
        });
    }

    public function ignore(string $name): SongTagName
    {
        return DB::transaction(function () use ($name): SongTagName {
            $saved = $this->save($name, isIgnored: true);
            $saved->tags()->detach();

            return $saved;
        });
    }

    /**
     * Goes back to meaning the tags with the same name, if there are any
     */
    public function forget(string $name): void
    {
        SongTagName::query()->where('match_key', SongTag::keyFor($name))->delete();
    }

    /**
     * Keeps a tag's name meaning what it does now, before the tag is renamed or merged away
     */
    public function keepMeaning(SongTag $tag): void
    {
        $tagIds = $this->tagIdsByKey()[$tag->match_key] ?? [];

        if ($tagIds !== [] && SongTagName::query()->where('match_key', $tag->match_key)->doesntExist()) {
            $this->point($tag->name, $tagIds);
        }
    }

    /**
     * Each song and name in the libraries, by the name's key. Names with no letters or numbers are left out.
     *
     * @return Generator<string, array{0: int, 1: string}>
     */
    protected function usedByKey(): Generator
    {
        $keys = [];

        foreach ($this->used()->cursor() as $row) {
            $name = (string) $row->name;
            $key = $keys[$name] ??= SongTag::keyFor($name);

            if ($key !== '') {
                yield $key => [(int) $row->canonical_track_id, $name];
            }
        }
    }

    protected function save(string $name, bool $isIgnored): SongTagName
    {
        return SongTagName::query()->updateOrCreate(
            ['match_key' => SongTag::keyFor($name)],
            ['name' => trim($name), 'is_ignored' => $isIgnored],
        );
    }
}
