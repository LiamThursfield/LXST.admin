<?php

namespace App\Http\Controllers\Tenant\Admin\Dj;

use App\Enums\Dj\SongTagSource;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\Admin\Dj\SongTagAssignmentStoreRequest;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\SongTag;
use App\Services\Dj\Tags\SongTagger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * A song's tags, added and taken off by hand one at a time on its page. The page shows each change
 * in place, so there's no message.
 */
class SongTagAssignmentController extends Controller
{
    /**
     * An energy level replaces the one set before
     */
    public function store(SongTagAssignmentStoreRequest $request, CanonicalTrack $song, SongTagger $tagger): RedirectResponse
    {
        $tagger->add($song, $request->tag(), SongTagSource::Manual, $request->user());

        return redirect()->back();
    }

    public function destroy(Request $request, CanonicalTrack $song, SongTag $songTag, SongTagger $tagger): RedirectResponse
    {
        Gate::authorize('update', $song);

        $tagger->removeByHand($song, $songTag, $request->user());

        return redirect()->back();
    }
}
