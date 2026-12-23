<?php

namespace App\Services\Dj\Tags;

use App\Enums\Dj\SongTagCategory;
use App\Models\Dj\SongTag;
use App\Models\Dj\SongTagAssignment;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Changes the list of tags songs can have. Not for energy, whose levels are fixed.
 */
class SongTagList
{
    /**
     * Adds a tag to the end of its category
     */
    public function add(SongTagCategory $category, string $name): SongTag
    {
        return SongTag::query()->create([
            'category' => $category,
            'name' => $name,
            'match_key' => SongTag::keyFor($name),
            'position' => (int) SongTag::query()->where('category', $category)->max('position') + 1,
        ]);
    }

    public function rename(SongTag $tag, string $name): void
    {
        $tag->update(['name' => $name, 'match_key' => SongTag::keyFor($name)]);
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
        });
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
