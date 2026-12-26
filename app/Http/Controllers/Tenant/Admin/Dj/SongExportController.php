<?php

namespace App\Http\Controllers\Tenant\Admin\Dj;

use App\Http\Controllers\Controller;
use App\Models\Dj\CanonicalTrack;
use App\Services\Dj\SongExporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Downloads every song in the DJ's libraries as JSON, for other tools to read
 */
class SongExportController extends Controller
{
    public function __invoke(SongExporter $exporter): JsonResponse
    {
        Gate::authorize('viewAny', CanonicalTrack::class);

        return response()->json(
            $exporter->export(CanonicalTrack::query()),
            HttpResponse::HTTP_OK,
            ['Content-Disposition' => 'attachment; filename="songs-'.now()->format('Y-m-d').'.json"'],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );
    }
}
