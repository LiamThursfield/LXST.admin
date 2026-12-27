<?php

namespace App\Http\Controllers\Tenant\Admin\Dj;

use App\Enums\Dj\SongTagSource;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\Admin\Dj\SongBulkDeleteRequest;
use App\Http\Requests\Tenant\Admin\Dj\SongBulkHideRequest;
use App\Http\Requests\Tenant\Admin\Dj\SongBulkTagRequest;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\SongTagAssignment;
use App\Services\Dj\Matching\SongDeleter;
use App\Services\Dj\Tags\SongTagger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

/**
 * Bulk actions on songs selected on a page
 */
class SongBulkController extends Controller
{
    /**
     * Adds tags to the selected songs by hand. An energy level replaces the one set before.
     */
    public function tag(SongBulkTagRequest $request, SongTagger $tagger): RedirectResponse
    {
        $songs = $request->songs();
        $tags = $request->tags();

        DB::transaction(function () use ($songs, $tags, $tagger, $request): void {
            foreach ($songs as $song) {
                foreach ($tags as $tag) {
                    $tagger->add($song, $tag, SongTagSource::Manual, $request->user());
                }
            }
        });

        return redirect()->back()->with('success', trans_choice('dj.songs.bulk.flash.tagged', $songs->count(), ['count' => $songs->count()]));
    }

    /**
     * Takes tags off the selected songs that have them. A song that doesn't is left alone, as
     * removing an energy level would clear whichever one it has.
     */
    public function untag(SongBulkTagRequest $request, SongTagger $tagger): RedirectResponse
    {
        $tags = $request->tags();
        $count = 0;

        DB::transaction(function () use ($request, $tags, $tagger, &$count): void {
            foreach ($request->songs() as $song) {
                $has = $tagger->tagsFor($song)->map(fn (SongTagAssignment $row) => $row->song_tag_id);
                $removing = $tags->filter(fn ($tag) => $has->contains($tag->id));

                foreach ($removing as $tag) {
                    $tagger->removeByHand($song, $tag, $request->user());
                }

                $count += $removing->isEmpty() ? 0 : 1;
            }
        });

        return redirect()->back()->with('success', trans_choice('dj.songs.bulk.flash.untagged', $count, ['count' => $count]));
    }

    /**
     * Hides (or shows) the selected songs in song request search
     */
    public function hide(SongBulkHideRequest $request): RedirectResponse
    {
        $hidden = $request->boolean('hidden');

        $count = CanonicalTrack::query()
            ->whereKey($request->validated('song_ids'))
            ->update(['hidden_from_requests_at' => $hidden ? now() : null]);

        return redirect()->back()->with('success', trans_choice($hidden ? 'dj.bulk.flash.songs_hidden' : 'dj.bulk.flash.songs_shown', $count, ['count' => $count]));
    }

    /**
     * What deleting the selected songs would do, to confirm first: how many would go, how many are
     * kept as they're in a library, and what else would be deleted
     */
    public function deletePreview(SongBulkDeleteRequest $request, SongDeleter $deleter): JsonResponse
    {
        $songs = $request->songs();
        $deletable = $deleter->deletable($songs);

        return response()->json([
            'deletable' => $deletable->count(),
            'kept' => $songs->count() - $deletable->count(),
            'counts' => $deleter->counts(...$deletable->all()),
        ]);
    }

    /**
     * Deletes the selected songs in no library's latest import, with their plays, setlist places,
     * requests and tags. The rest are kept.
     */
    public function destroy(SongBulkDeleteRequest $request, SongDeleter $deleter): RedirectResponse
    {
        $songs = $request->songs();
        $deleted = $deleter->deleteMany($songs);
        $kept = $songs->count() - $deleted;

        if ($deleted === 0) {
            return redirect()->back()->with('error', trans_choice('dj.songs.bulk.kept', $kept, ['count' => $kept]));
        }

        return redirect()->back()->with('success', implode(' ', array_filter([
            trans_choice('dj.songs.bulk.flash.deleted', $deleted, ['count' => $deleted]),
            $kept > 0 ? trans_choice('dj.songs.bulk.kept', $kept, ['count' => $kept]) : null,
        ])));
    }
}
