<?php

namespace App\Http\Controllers\Tenant\Admin\Dj;

use App\Enums\Dj\SongListKind;
use App\Http\Controllers\Controller;
use App\Models\Dj\Library;
use App\Models\Dj\SongList;
use App\Services\Dj\RekordboxPlaylist;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Downloads a setlist as a playlist to import into Rekordbox
 */
class SetlistRekordboxController extends Controller
{
    public function __invoke(SongList $setlist, Library $library, RekordboxPlaylist $playlist): StreamedResponse
    {
        abort_unless($setlist->kind === SongListKind::Setlist, HttpResponse::HTTP_NOT_FOUND);
        Gate::authorize('view', $setlist);

        $setlist->load(['items.song.artist', 'items.song.libraryTracks.artist']);
        $tracks = $playlist->tracks($setlist, $library);
        abort_if($tracks === [], HttpResponse::HTTP_NOT_FOUND);

        return response()->streamDownload(
            function () use ($playlist, $setlist, $tracks): void {
                echo $playlist->xml($setlist->name, $tracks);
            },
            (Str::slug($setlist->name) ?: 'setlist').'.xml',
            ['Content-Type' => 'application/xml'],
        );
    }
}
