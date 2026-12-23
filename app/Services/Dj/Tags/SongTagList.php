<?php

namespace App\Services\Dj\Tags;

use App\Enums\Dj\SongTagCategory;
use App\Models\Dj\SongTag;
use App\Models\Dj\SongTagAssignment;
use App\Models\Dj\SongTagName;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Changes the list of tags songs can have. Not for energy, whose levels are fixed.
 *
 * Songs' Rekordbox tags follow: names in the DJ's libraries that match a new or renamed tag give it to
 * their songs, and names that meant a tag before it was renamed or merged away still do. So do playlists
 * linked to it.
 */
class SongTagList
{
    public function __construct(
        protected RekordboxNames $names,
        protected PlaylistTags $playlists,
        protected RekordboxTagger $rekordboxTagger,
    ) {}

    /**
     * Adds a tag to the end of its category. Its name now means it, even if it was ignored before.
     */
    public function add(SongTagCategory $category, string $name): SongTag
    {
        return DB::transaction(function () use ($category, $name): SongTag {
            $tag = SongTag::query()->create([
                'category' => $category,
                'name' => $name,
                'match_key' => SongTag::keyFor($name),
                'position' => (int) SongTag::query()->where('category', $category)->max('position') + 1,
            ]);

            $this->names->forget($name);
            $this->rekordboxTagger->syncNames([$tag->match_key]);

            return $tag;
        });
    }

    public function rename(SongTag $tag, string $name): void
    {
        $oldKey = $tag->match_key;
        $newKey = SongTag::keyFor($name);

        DB::transaction(function () use ($tag, $name, $oldKey, $newKey): void {
            if ($newKey !== $oldKey) {
                $this->names->keepMeaning($tag);
                $this->names->forget($name);
            }

            $tag->update(['name' => $name, 'match_key' => $newKey]);

            if ($newKey !== $oldKey) {
                $this->rekordboxTagger->syncNames([$oldKey, $newKey]);
            }
        });
    }

    /**
     * Stops offering a tag, or offers it again. Songs that have it keep it, and those with its name in
     * Rekordbox, or in a playlist linked to it, get it once it's shown again.
     */
    public function setHidden(SongTag $tag, bool $isHidden): void
    {
        DB::transaction(function () use ($tag, $isHidden): void {
            $tag->update(['is_hidden' => $isHidden]);

            if (! $isHidden) {
                $this->rekordboxTagger->syncNames($this->names->keysFor($tag));
                $this->rekordboxTagger->sync($this->playlists->songIdsFor($tag));
            }
        });
    }

    /**
     * Puts a category's tags in the order given. Any left out, e.g. added since, go last.
     *
     * @param  list<int>  $tagIds
     */
    public function reorder(SongTagCategory $category, array $tagIds): void
    {
        DB::transaction(function () use ($category, $tagIds): void {
            $ids = SongTag::query()->where('category', $category)->ordered()->pluck('id')->all();
            $ordered = array_values(array_intersect(array_unique($tagIds), $ids));

            foreach ([...$ordered, ...array_diff($ids, $ordered)] as $position => $id) {
                SongTag::query()->whereKey($id)->update(['position' => $position + 1]);
            }
        });
    }

    /**
     * Turns one tag into another of its category, then deletes it. A song that had either now has
     * the kept one, from the same sources. It stays off a song only if neither counted there.
     */
    public function merge(SongTag $from, SongTag $to): void
    {
        DB::transaction(function () use ($from, $to): void {
            $keys = $this->nowMeaning($from, $to);
            $this->playlists->move($from, $to);
            $delete = [];
            $reviewed = [];

            SongTagAssignment::query()
                ->whereIn('song_tag_id', [$from->id, $to->id])
                ->lockForUpdate()
                ->get()
                ->groupBy('canonical_track_id')
                ->each(function (Collection $rows) use ($from, $to, &$delete, &$reviewed): void {
                    if ($this->eitherCounts($rows)) {
                        $delete = [...$delete, ...$rows->where('is_removed', true)->modelKeys()];
                        $rows = $rows->where('is_removed', false);
                    }

                    foreach ($rows->where('song_tag_id', $from->id) as $row) {
                        $kept = $rows->first(fn (SongTagAssignment $other) => $other->song_tag_id === $to->id && $other->source === $row->source);

                        if ($kept === null) {
                            continue;
                        }

                        $delete[] = $row->id;

                        // An AI tag checked under either name has been checked
                        if ($kept->reviewed_at === null && $row->reviewed_at !== null) {
                            $reviewed[$kept->id] = $row->reviewed_at;
                        }
                    }
                });

            foreach (array_chunk($delete, 1000) as $ids) {
                SongTagAssignment::query()->whereKey($ids)->delete();
            }

            foreach ($reviewed as $id => $reviewedAt) {
                SongTagAssignment::query()->whereKey($id)->update(['reviewed_at' => $reviewedAt]);
            }

            $from->assignments()->update(['song_tag_id' => $to->id]);
            $from->delete();
            $this->rekordboxTagger->syncNames($keys);
            $this->rekordboxTagger->sync($this->playlists->songIdsFor($to));
        });
    }

    /**
     * Makes the names in Rekordbox that mean one tag mean the other instead
     *
     * @return list<string> Their keys
     */
    protected function nowMeaning(SongTag $from, SongTag $to): array
    {
        $this->names->keepMeaning($from);
        $keys = $this->names->keysFor($from);

        SongTagName::query()
            ->whereHas('tags', fn (Builder $tags) => $tags->whereKey($from->id))
            ->get()
            ->each(function (SongTagName $name) use ($from, $to): void {
                $name->tags()->detach($from->id);
                $name->tags()->syncWithoutDetaching([$to->id]);
            });

        return $keys;
    }

    /**
     * Whether a song has either tag: added by any source, and not taken off by hand
     *
     * @param  Collection<int, SongTagAssignment>  $rows  The song's rows for both
     */
    protected function eitherCounts(Collection $rows): bool
    {
        return $rows->groupBy('song_tag_id')->contains(
            fn (Collection $ofTag) => $ofTag->isNotEmpty() && ! $ofTag->contains('is_removed', true),
        );
    }
}
