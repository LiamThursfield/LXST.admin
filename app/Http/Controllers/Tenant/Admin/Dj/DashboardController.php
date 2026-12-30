<?php

namespace App\Http\Controllers\Tenant\Admin\Dj;

use App\Http\Controllers\Controller;
use App\Http\Queries\Tenant\Admin\Dj\DashboardSetsQuery;
use App\Http\Queries\Tenant\Admin\Dj\DashboardTopCardQuery;
use App\Http\Queries\Tenant\Admin\Dj\DashboardToSortQuery;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\Gig;
use App\Models\User;
use App\Services\Authorisation\Enums\DjPermission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * What the DJ needs to do or know right now. Detailed stats are on each gig and The Annual Drop.
 */
class DashboardController extends Controller
{
    public function index(Request $request, DashboardTopCardQuery $topCard, DashboardToSortQuery $toSort, DashboardSetsQuery $sets): Response
    {
        Gate::authorize('viewAny', Gig::class);

        /** @var User $user */
        $user = $request->user();
        $viewsStats = $user->can(DjPermission::ViewStats);

        // Null, rather than deferred, for what the user can't see, so there's no placeholder for it
        return Inertia::render('admin/dj/Dashboard', [
            'top' => fn () => $topCard->handle($user),
            'toSort' => $user->can('create', Gig::class) ? Inertia::defer(fn () => $toSort->handle()) : null,
            'tagging' => $user->can('viewAny', CanonicalTrack::class) ? Inertia::defer(fn () => $toSort->tagging()) : null,
            'lastGig' => $viewsStats ? Inertia::defer(fn () => $sets->lastGig(), 'sets') : null,
            'repeats' => $viewsStats ? Inertia::defer(fn () => $sets->venueRepeats(), 'sets') : null,
            'annualDropUrl' => $viewsStats ? route('admin.dj.annual-drop') : null,
        ]);
    }
}
