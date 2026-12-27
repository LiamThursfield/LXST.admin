<?php

namespace App\Services\Dj;

use App\Data\Dj\BuiltSet;
use App\Data\Dj\MixingRules;
use App\Enums\Dj\SetlistSongType;
use App\Enums\Dj\SongListKind;
use App\Enums\Dj\SongListVisibility;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\Gig;
use App\Models\Dj\SongList;
use App\Models\Dj\SongListItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Adding to, reordering and copying song lists
 */
class SongLists
{
    /**
     * The gig's requests list, made the first time it's needed
     */
    public function requestsListFor(Gig $gig): SongList
    {
        return SongList::query()->firstOrCreate(
            ['gig_id' => $gig->id, 'kind' => SongListKind::Requests],
            ['name' => __('dj.guest_passes.requests_list_name', ['gig' => $gig->name]), 'visibility' => SongListVisibility::Private],
        );
    }

    /**
     * Adds a song at the end of the list
     *
     * @param  array<string, mixed>  $attributes
     */
    public function add(SongList $list, array $attributes, ?User $user = null): SongListItem
    {
        $position = (int) $list->items()->max('position') + 1;

        return $list->items()->create([
            ...$attributes,
            'position' => $position,
            'added_by_user_id' => $user?->id,
        ]);
    }

    /**
     * Adds several songs at the end of the list, in order
     *
     * @param  list<array<string, mixed>>  $songs  Each one's attributes, as for add()
     */
    public function addMany(SongList $list, array $songs, ?User $user = null): void
    {
        DB::transaction(function () use ($list, $songs, $user): void {
            $position = (int) $list->items()->max('position');

            foreach ($songs as $attributes) {
                $list->items()->create([...$attributes, 'position' => ++$position, 'added_by_user_id' => $user?->id]);
            }
        });
    }

    /**
     * Saves a built set as a new private setlist, with its songs in running order: must plays as
     * they are, and the songs picked to go with them as maybes
     *
     * @param  array<int, int>  $copies  The library track to use for a song, by song ID
     */
    public function saveSet(BuiltSet $set, string $name, MixingRules $rules, ?Gig $gig = null, ?string $description = null, ?User $user = null, array $copies = []): SongList
    {
        return DB::transaction(function () use ($set, $name, $rules, $gig, $description, $user, $copies): SongList {
            $list = SongList::query()->create([
                'gig_id' => $gig?->id,
                'kind' => SongListKind::Setlist,
                'name' => $name,
                'description' => $description,
                'visibility' => SongListVisibility::Private,
                'mixing_rules' => $rules,
            ]);

            $this->addMany($list, array_map(fn (CanonicalTrack $song) => [
                'canonical_track_id' => $song->id,
                'library_track_id' => $copies[$song->id] ?? null,
                'type' => $set->isMustPlay($song) ? SetlistSongType::MustPlay : SetlistSongType::Maybe,
            ], $set->songs), $user);

            return $list;
        });
    }

    /**
     * Makes a built set the setlist's running order, with the rules it was built by. Songs already on
     * the setlist keep their note and who added them. Its other songs go after the set, unless they're
     * removed, and its do not plays are never touched.
     *
     * @param  list<int>  $songIds  In running order
     * @param  list<int>  $mustPlayIds
     * @param  list<int>  $removeItemIds
     * @param  array<int, int>  $copies  The library track to use for a song, by song ID. Others keep theirs.
     */
    public function applySet(SongList $list, array $songIds, array $mustPlayIds, MixingRules $rules, array $removeItemIds = [], ?User $user = null, array $copies = []): void
    {
        DB::transaction(function () use ($list, $songIds, $mustPlayIds, $rules, $removeItemIds, $user, $copies): void {
            $planned = fn () => SongListItem::query()
                ->where('song_list_id', $list->id)
                ->whereNot('type', SetlistSongType::DoNotPlay);

            $planned()->whereKey($removeItemIds)->delete();

            $items = $planned()->whereIn('canonical_track_id', $songIds)->orderBy('position')->orderBy('id')->get()->groupBy('canonical_track_id');
            $order = [];

            foreach ($songIds as $songId) {
                $isMustPlay = in_array($songId, $mustPlayIds, true);
                $item = $items->get($songId)?->first();

                if ($item === null) {
                    $item = $this->add($list, [
                        'canonical_track_id' => $songId,
                        'library_track_id' => $copies[$songId] ?? null,
                        'type' => $isMustPlay ? SetlistSongType::MustPlay : SetlistSongType::Maybe,
                    ], $user);
                } else {
                    $item->update([
                        ...($isMustPlay ? ['type' => SetlistSongType::MustPlay] : []),
                        ...(isset($copies[$songId]) ? ['library_track_id' => $copies[$songId]] : []),
                    ]);
                }

                $order[] = $item->id;
            }

            $this->reorder($list, $order);
            $list->fill(['mixing_rules' => $rules])->touch();
        });
    }

    /**
     * Adds songs picked one by one after a setlist's songs, which stay as they are, with the rules they
     * were picked by. Any added to it since are left out, rather than being on it twice.
     *
     * @param  list<int>  $songIds  In running order
     * @param  list<int>  $mustPlayIds
     */
    public function addToEnd(SongList $list, array $songIds, array $mustPlayIds, MixingRules $rules, ?User $user = null): void
    {
        DB::transaction(function () use ($list, $songIds, $mustPlayIds, $rules, $user): void {
            $planned = $list->items()->whereNot('type', SetlistSongType::DoNotPlay)->whereIn('canonical_track_id', $songIds)->pluck('canonical_track_id')->all();

            $this->addMany($list, array_map(fn (int $songId) => [
                'canonical_track_id' => $songId,
                'type' => in_array($songId, $mustPlayIds, true) ? SetlistSongType::MustPlay : SetlistSongType::Maybe,
            ], array_values(array_diff($songIds, $planned))), $user);

            $list->fill(['mixing_rules' => $rules])->touch();
        });
    }

    /**
     * Puts the list's songs in the given order. Songs not given keep their place after them.
     *
     * @param  list<int>  $itemIds
     */
    public function reorder(SongList $list, array $itemIds): void
    {
        DB::transaction(function () use ($list, $itemIds): void {
            $ordered = array_values(array_unique($itemIds));
            $rest = $list->items()->whereNotIn('id', $ordered)->pluck('id')->all();

            foreach ([...$ordered, ...$rest] as $position => $id) {
                SongListItem::query()->whereKey($id)->where('song_list_id', $list->id)->update(['position' => $position + 1]);
            }
        });
    }

    /**
     * Copies a setlist's songs, types, notes and mixing rules into a new setlist. Who added each song isn't
     * copied, as the copy is made by the given user.
     */
    public function duplicate(SongList $list, string $name, ?Gig $gig, ?User $user = null): SongList
    {
        return DB::transaction(function () use ($list, $name, $gig, $user): SongList {
            $copy = SongList::query()->create([
                'gig_id' => $gig?->id,
                'kind' => $list->kind,
                'name' => $name,
                'description' => $list->description,
                'visibility' => $list->visibility,
                'mixing_rules' => $list->mixing_rules,
            ]);

            foreach ($list->items as $item) {
                $copy->items()->create([
                    'canonical_track_id' => $item->canonical_track_id,
                    'library_track_id' => $item->library_track_id,
                    'custom_artist' => $item->custom_artist,
                    'custom_title' => $item->custom_title,
                    'type' => $item->type,
                    'position' => $item->position,
                    'note' => $item->note,
                    'added_by_user_id' => $user?->id,
                ]);
            }

            return $copy;
        });
    }
}
