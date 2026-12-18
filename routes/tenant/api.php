<?php

declare(strict_types=1);

use App\Http\Controllers\Tenant\Api\V1\Catalogue\CatalogueController;
use App\Http\Controllers\Tenant\Api\V1\Cms\MenuController;
use App\Http\Controllers\Tenant\Api\V1\Cms\PageController;
use App\Http\Controllers\Tenant\Api\V1\Cms\PageViewController;
use App\Http\Controllers\Tenant\Api\V1\Crm\FormController;
use App\Http\Controllers\Tenant\Api\V1\Crm\FormSubmissionController;
use App\Http\Controllers\Tenant\Api\V1\Crm\LocationController;
use App\Http\Controllers\Tenant\Api\V1\Dj\GigController as DjGigController;
use App\Http\Controllers\Tenant\Api\V1\Dj\GigRequestController;
use App\Http\Controllers\Tenant\Api\V1\Dj\GigTracklistController;
use App\Http\Controllers\Tenant\Api\V1\Dj\GuestSetlistController;
use App\Http\Controllers\Tenant\Api\V1\Dj\GuestSetlistItemController;
use App\Http\Controllers\Tenant\Api\V1\Dj\GuestTokenController;
use App\Http\Controllers\Tenant\Api\V1\Dj\NowPlayingController;
use App\Http\Controllers\Tenant\Api\V1\Dj\SongRequestController;
use App\Http\Controllers\Tenant\Api\V1\Dj\TrackController;
use App\Http\Controllers\Tenant\Api\V1\PingController;
use App\Http\Controllers\Tenant\Api\V1\SiteController;
use App\Mcp\Servers\TenantContentServer;
use App\Mcp\Servers\TenantDjServer;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;

/*
|--------------------------------------------------------------------------
| Tenant API Routes
|--------------------------------------------------------------------------
|
| The public, headless API that detached tenant websites call, e.g. to fetch
| pages or submit forms. The tenant is identified by the request domain.
|
| Every route is versioned (/api/v1/...), rate limited by the `tenant-api`
| limiter, and module routes should use the `tenant.module:{module}` middleware.
|
*/

Route::prefix('v1')
    ->name('v1.')
    ->middleware('throttle:tenant-api')
    ->group(function () {
        Route::get('/', PingController::class)->name('ping');
        // Site-wide data for every page: name, branding, theme, GTM and menus
        Route::get('site', SiteController::class)->name('site');

        Route::prefix('cms')->name('cms.')->middleware('tenant.module:cms')->group(function () {
            // The page (or redirect) for a URL on the site: /cms/pages?url=/about/team
            Route::get('pages', [PageController::class, 'show'])->name('pages.show');
            Route::get('menus/{menu:slug}', [MenuController::class, 'show'])->name('menus.show');
            // Records a visit (queued), sent by the site with the visitor's details
            Route::post('page-views', [PageViewController::class, 'store'])
                ->middleware('throttle:page-views')
                ->name('page-views.store');
        });

        Route::prefix('crm')->name('crm.')->middleware('tenant.module:crm')->group(function () {
            // Forms are addressed by their slug
            Route::get('forms/{form:slug}', [FormController::class, 'show'])->name('forms.show');
            Route::post('forms/{form:slug}/submissions', [FormSubmissionController::class, 'store'])
                ->middleware('throttle:form-submissions')
                ->name('forms.submissions.store');
            // Where a location is and when it's open. Locations are addressed by their slug.
            Route::get('locations', [LocationController::class, 'index'])->name('locations.index');
            Route::get('locations/{location:slug}', [LocationController::class, 'show'])->name('locations.show');
        });

        // Published menus, price lists and products, addressed by their slug (#183)
        Route::prefix('catalogue')->name('catalogue.')->middleware('tenant.module:catalogue')->group(function () {
            Route::get('catalogues', [CatalogueController::class, 'index'])->name('catalogues.index');
            Route::get('catalogues/{catalogue:slug}', [CatalogueController::class, 'show'])->name('catalogues.show');
        });

        // Request context, song requests and now playing are added here as they're built
        Route::prefix('dj')->name('dj.')->middleware('tenant.module:dj')->group(function () {
            // Tracks the Rekordbox CLI tool reports as played, with a `dj:now-playing` token
            Route::post('now-playing', [NowPlayingController::class, 'store'])
                ->middleware(['auth.tenant-token:dj:now-playing', 'throttle:tenant-api-token'])
                ->name('now-playing.store');

            // The gigs a website lists: ?starts_at_after=…&ends_at_before=…&order_by=starts_at&order=asc&per_page=20
            Route::get('gigs', [DjGigController::class, 'index'])->name('gigs.index');
            // What a request form needs: the current gig or a given one (by its public ID), and library search
            Route::get('gigs/current', [DjGigController::class, 'current'])->name('gigs.current');
            // What's playing now, and what played before it, when the gig shows its tracklist
            Route::get('gigs/current/tracklist', [GigTracklistController::class, 'current'])->name('gigs.current.tracklist');
            Route::get('gigs/{gig:public_id}/tracklist', [GigTracklistController::class, 'show'])->name('gigs.tracklist');
            Route::get('gigs/{gig:public_id}', [DjGigController::class, 'show'])->name('gigs.show');
            // The public request list, and upvoting a request on it
            Route::get('gigs/{gig:public_id}/requests', [GigRequestController::class, 'index'])->name('gigs.requests.index');
            Route::post('gigs/{gig:public_id}/requests/{item}/upvote', [GigRequestController::class, 'upvote'])
                ->middleware('throttle:dj-upvotes')
                ->name('gigs.requests.upvote');
            Route::post('gigs/{gig:public_id}/requests', [SongRequestController::class, 'store'])
                ->middleware('throttle:dj-requests')
                ->name('gigs.requests.store');
            Route::get('tracks', [TrackController::class, 'index'])
                ->middleware('throttle:dj-search')
                ->name('tracks.index');

            // A guest pass's password, exchanged for a short-lived token sent as X-Guest-Token
            Route::post('song-lists/{songList:public_id}/guest-token', [GuestTokenController::class, 'store'])
                ->middleware('throttle:dj-guest-token')
                ->name('song-lists.guest-token.store');

            // A setlist for guests with a pass: view it, and add, change or remove their songs
            Route::middleware('dj.guest-pass')->prefix('setlists/{songList:public_id}')->name('setlists.')->group(function () {
                Route::get('/', [GuestSetlistController::class, 'show'])->name('show');
                Route::get('songs', [GuestSetlistController::class, 'songs'])->name('songs');
                Route::post('items', [GuestSetlistItemController::class, 'store'])->name('items.store');
                Route::patch('items/{item}', [GuestSetlistItemController::class, 'update'])->name('items.update');
                Route::delete('items/{item}', [GuestSetlistItemController::class, 'destroy'])->name('items.destroy');
            });
        });
    });

/*
| The MCP server, for an AI assistant to manage the site's content (docs/api/mcp.md). Only a tenant
| API token with an `mcp:*` ability gets in, rate limited per token; each tool checks its own ability.
| Registered here rather than in routes/ai.php, which laravel/mcp loads outside the tenant routes.
*/
Mcp::web('mcp', TenantContentServer::class)
    ->middleware(['auth.tenant-token.mcp', 'throttle:tenant-api-token'])
    ->name('mcp');

// The DJ's own MCP server, for matching play history to gigs, kept apart so its tools and instructions are about DJing
Mcp::web('mcp/dj', TenantDjServer::class)
    ->middleware(['auth.tenant-token.mcp', 'throttle:tenant-api-token'])
    ->name('mcp.dj');
