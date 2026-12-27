<?php

namespace App\Http\Controllers\Tenant\Admin\Dj;

use App\Http\Controllers\Controller;
use App\Http\Queries\Tenant\Admin\Dj\SongIndexQuery;
use App\Http\Requests\Tenant\Admin\Dj\SongRekordboxRequest;
use App\Models\Dj\Library;
use App\Services\Dj\RekordboxPlaylist;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Downloads the songs the list is filtered to as a playlist to import into Rekordbox
 */
class SongRekordboxController extends Controller
{
    public function __invoke(SongRekordboxRequest $request, Library $library, SongIndexQuery $query, RekordboxPlaylist $playlist): StreamedResponse
    {
        $tracks = $playlist->songTracks($query->ids($request), $library);
        abort_if($tracks === [], HttpResponse::HTTP_NOT_FOUND);
        $name = $request->playlistName();

        return response()->streamDownload(
            function () use ($playlist, $name, $tracks): void {
                echo $playlist->xml($name, $tracks);
            },
            (Str::slug($name) ?: 'songs').'.xml',
            ['Content-Type' => 'application/xml'],
        );
    }
}
