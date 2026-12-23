<?php

namespace App\Http\Controllers\Tenant\Admin\Dj;

use App\Enums\Dj\SongTagSource;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\Admin\Dj\SongBulkTagRequest;
use App\Models\Dj\SongTagAssignment;
use App\Services\Dj\Tags\SongTagger;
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
}
