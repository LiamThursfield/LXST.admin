<?php

namespace App\Http\Controllers\Tenant\Admin\Dj;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\Admin\Dj\PlaylistTagRequest;
use App\Models\Dj\LibraryPlaylist;
use App\Services\Dj\Tags\PlaylistTags;
use App\Services\Dj\Tags\RekordboxTagger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

/**
 * Links playlists to the tags their songs get. They're listed with the song tags (see SongTagController).
 */
class PlaylistTagController extends Controller
{
    public function update(PlaylistTagRequest $request, LibraryPlaylist $playlist, PlaylistTags $playlists, RekordboxTagger $tagger): RedirectResponse
    {
        $changed = DB::transaction(function () use ($request, $playlist, $playlists, $tagger): int {
            $playlists->link($playlist, $request->tagIds());

            return $tagger->sync($playlists->songIdsIn($playlist));
        });

        return redirect()->back()->with('success', trans_choice('dj.song_tags.names.flash.saved', $changed, ['count' => $changed]));
    }
}
