<?php

namespace App\Services\Dj\Tags;

use App\Enums\Dj\SongTagCategory;
use App\Enums\Dj\SongTagSource;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\SongTag;
use App\Models\Dj\SongTagAssignment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reads and changes songs' tags. Each source (by hand, Rekordbox, AI) keeps its own rows, and a
 * song's tags are worked out from all of them:
 *
 * - every source's tags count together, except energy, where only the highest source's does
 * - a tag taken off by hand stays off, whatever other sources say, until it's added by hand again
 * - AI never adds to a category someone has tagged by hand, or changes its own tags once accepted
 */
class SongTagger
{
    /**
     * The song's tags, by category and position, each as the row of its highest source. For many
     * songs, load `tagAssignments.tag` first.
     *
     * @return Collection<int, SongTagAssignment>
     */
    public function tagsFor(CanonicalTrack $song): Collection
    {
        $rows = $song->loadMissing('tagAssignments.tag')->tagAssignments->toBase();
        $removedTagIds = $rows->where('is_removed', true)->pluck('song_tag_id');

        $byCategory = $rows
            ->reject(fn (SongTagAssignment $row) => $removedTagIds->contains($row->song_tag_id))
            ->sortBy(fn (SongTagAssignment $row) => $row->source->rank())
            ->unique('song_tag_id')
            ->groupBy(fn (SongTagAssignment $row) => $row->tag->category->value);

        return collect(SongTagCategory::cases())
            ->flatMap(function (SongTagCategory $category) use ($byCategory): Collection {
                /** @var Collection<int, SongTagAssignment> $tags */
                $tags = $byCategory->get($category->value, collect());

                return $category->isSingle()
                    ? $tags->take(1)
                    : $tags->sortBy(fn (SongTagAssignment $row) => [$row->tag->position, $row->tag->name]);
            })
            ->values();
    }

    /**
     * Adds a tag to a song. An energy level replaces the source's last one.
     *
     * @return bool False if it's an AI tag that what's been done by hand rules out
     */
    public function add(CanonicalTrack $song, SongTag $tag, SongTagSource $source, ?User $user = null): bool
    {
        return DB::transaction(function () use ($song, $tag, $source, $user): bool {
            if ($source === SongTagSource::Ai && ! $this->aiCanAdd($song, $tag)) {
                return false;
            }

            if ($tag->category->isSingle()) {
                $this->rowsIn($song, $tag->category)
                    ->where('source', $source)
                    ->where('is_removed', false)
                    ->where('song_tag_id', '!=', $tag->id)
                    ->delete();
            }

            $song->tagAssignments()->updateOrCreate(
                ['song_tag_id' => $tag->id, 'source' => $source],
                ['is_removed' => false, 'user_id' => $source === SongTagSource::Manual ? $user?->id : null],
            );
            $song->unsetRelation('tagAssignments');

            return true;
        });
    }

    /**
     * Takes a tag off a song by hand. If another source also has it, that's remembered, so it stays
     * off. For energy, that covers every source's level, or taking one off would show the next.
     */
    public function removeByHand(CanonicalTrack $song, SongTag $tag, ?User $user = null): void
    {
        DB::transaction(function () use ($song, $tag, $user): void {
            $rows = $tag->category->isSingle()
                ? $this->rowsIn($song, $tag->category)->get()
                : $song->tagAssignments()->where('song_tag_id', $tag->id)->get();

            $otherSourcesTagIds = $rows->where('source', '!=', SongTagSource::Manual)->pluck('song_tag_id')->unique();

            $rows->filter(fn (SongTagAssignment $row) => $row->isAddedByHand() && ! $otherSourcesTagIds->contains($row->song_tag_id))
                ->each(fn (SongTagAssignment $row) => $row->delete());

            foreach ($otherSourcesTagIds as $tagId) {
                $song->tagAssignments()->updateOrCreate(
                    ['song_tag_id' => $tagId, 'source' => SongTagSource::Manual],
                    ['is_removed' => true, 'user_id' => $user?->id],
                );
            }

            $song->unsetRelation('tagAssignments');
        });
    }

    /**
     * Takes AI's tags off a song, as if it had never added them. Ones someone has accepted stay.
     *
     * @param  list<SongTag>|null  $tags  Only these, or all of them with null
     * @return int How many were taken off
     */
    public function removeFromAi(CanonicalTrack $song, ?array $tags = null): int
    {
        $removed = SongTagAssignment::query()
            ->where('canonical_track_id', $song->id)
            ->where('source', SongTagSource::Ai)
            ->whereNull('reviewed_at')
            ->when($tags !== null, fn (Builder $rows) => $rows->whereIn('song_tag_id', array_column($tags ?? [], 'id')))
            ->delete();
        $song->unsetRelation('tagAssignments');

        return $removed;
    }

    /**
     * Moves every row from a song about to be deleted to the one its tracks now count as. Where both
     * have a source's row for a tag, or its energy level, the kept song's wins.
     */
    public function move(CanonicalTrack $from, CanonicalTrack $to): void
    {
        DB::transaction(function () use ($from, $to): void {
            $kept = $to->tagAssignments()->with('tag')->get();

            foreach ($from->tagAssignments()->with('tag')->get() as $row) {
                $same = $kept->first(fn (SongTagAssignment $other) => $other->source === $row->source && $other->song_tag_id === $row->song_tag_id);

                if ($same !== null) {
                    // An AI tag checked on either song has been checked
                    $same->update(['reviewed_at' => $same->reviewed_at ?? $row->reviewed_at]);

                    continue;
                }

                $clashes = $row->tag->category->isSingle() && ! $row->is_removed && $kept->contains(
                    fn (SongTagAssignment $other) => $other->source === $row->source && ! $other->is_removed && $other->tag->category === $row->tag->category,
                );

                if (! $clashes) {
                    $row->update(['canonical_track_id' => $to->id]);
                }
            }

            // Those the kept song's won over
            $from->tagAssignments()->delete();

            $from->unsetRelation('tagAssignments');
            $to->unsetRelation('tagAssignments');
        });
    }

    protected function aiCanAdd(CanonicalTrack $song, SongTag $tag): bool
    {
        return ! $this->rowsIn($song, $tag->category)
            ->where(fn (Builder $rows) => $rows
                ->where(fn (Builder $byHand) => $byHand
                    ->where('source', SongTagSource::Manual)
                    ->where(fn (Builder $either) => $either->where('is_removed', false)->orWhere('song_tag_id', $tag->id)))
                // An accepted energy level would be replaced
                ->when($tag->category->isSingle(), fn (Builder $rows) => $rows->orWhere(fn (Builder $accepted) => $accepted
                    ->where('source', SongTagSource::Ai)
                    ->whereNotNull('reviewed_at')
                    ->where('song_tag_id', '!=', $tag->id))))
            ->exists();
    }

    /**
     * The song's rows for a category's tags, from every source
     *
     * @return Builder<SongTagAssignment>
     */
    protected function rowsIn(CanonicalTrack $song, SongTagCategory $category): Builder
    {
        return SongTagAssignment::query()
            ->where('canonical_track_id', $song->id)
            ->whereHas('tag', fn (Builder $tags) => $tags->where('category', $category));
    }
}
