<?php

namespace App\Support;

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Http\Request;
use Inertia\ExceptionResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Shows the app's own error pages (the Error page in each app) in place of Laravel's plain ones.
 * People who are signed in see the error inside the admin, with its menu; anyone else sees a
 * standalone page. The tenant API and webhooks keep their JSON, and with APP_DEBUG on, crashes
 * keep Laravel's debug page.
 */
class ErrorPages
{
    /**
     * Statuses with their own wording in lang/en/errors.php. Others use the 'client' or 'server' wording.
     *
     * @var list<int>
     */
    public const array STATUSES_WITH_OWN_WORDING = [401, 402, 403, 404, 405, 410, 413, 429, 500, 503];

    public function __invoke(ExceptionResponse $exception): ?Response
    {
        $request = $exception->request;
        $status = $exception->statusCode();

        if (! $this->shouldRender($request, $status, $exception->exception)) {
            return null;
        }

        // An expired session or CSRF token: send them back to try again, as Inertia recommends
        if ($status === 419) {
            return back()->with('error', __('errors.419.message'));
        }

        $isSignedIn = $this->isSignedIn($request);

        try {
            return $exception->usingMiddleware(HandleInertiaRequests::class)
                ->withSharedData()
                ->render('Error', $this->props($status, $isSignedIn, withAdminLayout: $isSignedIn && $status !== 503))
                ->toResponse($request);
        } catch (Throwable) {
            // The shared data (menus, the tenant's branding) can fail for the same reason the
            // request did, e.g. the database is down, so show the page without them
        }

        try {
            return $exception->render('Error', $this->props($status, $isSignedIn, withAdminLayout: false))
                ->toResponse($request);
        } catch (Throwable) {
            return null;
        }
    }

    protected function shouldRender(Request $request, int $status, Throwable $exception): bool
    {
        if ($status < 400 || $status > 599) {
            return false;
        }

        // The tenant API is called by detached websites, and Stripe calls the webhooks: they get JSON
        if ($request->expectsJson() || $request->is('api', 'api/*', 'webhooks/*')) {
            return false;
        }

        // With APP_DEBUG on, keep the debug page for crashes, but not for deliberate ones like abort(503)
        return ! (config('app.debug') && ! $exception instanceof HttpExceptionInterface);
    }

    protected function isSignedIn(Request $request): bool
    {
        try {
            return $request->user() !== null;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * The wording is sent as props, not read with trans() on the page, as the shared translations
     * may be missing when the shared data failed
     *
     * @return array{status: int, title: string, description: string, backLabel: string, homeUrl: string|null, homeLabel: string|null, withAdminLayout: bool}
     */
    protected function props(int $status, bool $isSignedIn, bool $withAdminLayout): array
    {
        $wording = match (true) {
            in_array($status, self::STATUSES_WITH_OWN_WORDING, true) => (string) $status,
            $status >= 500 => 'server',
            default => 'client',
        };

        [$homeUrl, $homeLabel] = $this->homeLink($isSignedIn);

        return [
            'status' => $status,
            'title' => __("errors.{$wording}.title"),
            'description' => __("errors.{$wording}.description"),
            'backLabel' => __('errors.actions.back'),
            'homeUrl' => $homeUrl,
            'homeLabel' => $homeLabel,
            'withAdminLayout' => $withAdminLayout,
        ];
    }

    /**
     * Where to send them from the error: the admin's dashboard when signed in, or the central
     * marketing site's home page. A tenant's guests are its customers, whose home is the tenant's
     * own website, so they only get the page's back button.
     *
     * @return array{0: string|null, 1: string|null}
     */
    protected function homeLink(bool $isSignedIn): array
    {
        $isTenant = tenant() !== null;

        if ($isSignedIn) {
            $route = $isTenant ? 'admin.dashboard' : 'central.admin.dashboard';

            return [route($route, absolute: false), __('errors.actions.dashboard')];
        }

        if (! $isTenant) {
            return [route('central.home', absolute: false), __('errors.actions.home')];
        }

        return [null, null];
    }
}
