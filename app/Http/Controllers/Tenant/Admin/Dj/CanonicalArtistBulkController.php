<?php

namespace App\Http\Controllers\Tenant\Admin\Dj;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\Admin\Dj\CanonicalArtistBulkDeleteRequest;
use App\Services\Dj\Matching\ArtistDeleter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

/**
 * Bulk actions on artists selected on a page
 */
class CanonicalArtistBulkController extends Controller
{
    /**
     * What deleting the selected artists would do, to confirm first: how many would go, how many are
     * kept as they're in a library, and what else would be deleted
     */
    public function deletePreview(CanonicalArtistBulkDeleteRequest $request, ArtistDeleter $deleter): JsonResponse
    {
        $artists = $request->artists();
        $deletable = $deleter->deletable($artists);

        return response()->json([
            'deletable' => $deletable->count(),
            'kept' => $artists->count() - $deletable->count(),
            'counts' => $deleter->counts(...$deletable->all()),
        ]);
    }

    /**
     * Deletes the selected artists in no library's latest import, with their songs. The rest are kept.
     */
    public function destroy(CanonicalArtistBulkDeleteRequest $request, ArtistDeleter $deleter): RedirectResponse
    {
        $artists = $request->artists();
        $deleted = $deleter->deleteMany($artists);
        $kept = $artists->count() - $deleted;

        if ($deleted === 0) {
            return redirect()->back()->with('error', trans_choice('dj.canonical_artists.bulk.kept', $kept, ['count' => $kept]));
        }

        return redirect()->back()->with('success', implode(' ', array_filter([
            trans_choice('dj.canonical_artists.bulk.flash.deleted', $deleted, ['count' => $deleted]),
            $kept > 0 ? trans_choice('dj.canonical_artists.bulk.kept', $kept, ['count' => $kept]) : null,
        ])));
    }
}
