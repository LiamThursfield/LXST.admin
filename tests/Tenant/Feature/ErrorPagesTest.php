<?php

use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    // A page that answers with any status, as the tenant's own pages would
    Route::middleware('web')->get('error-pages-test/{status}', fn (int $status) => abort($status));
});

test('a signed-in user sees an unknown admin address as a 404 inside the admin', function () {
    $this->actingAs($this->createUserWithPermissions([]));

    $this->get('/admin/no-such-page')
        ->assertNotFound()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Error')
            ->where('status', 404)
            ->where('title', __('errors.404.title'))
            ->where('withAdminLayout', true)
            ->where('homeUrl', route('admin.dashboard', absolute: false))
            ->has('menus.main')
            ->where('site.name', fn ($name) => filled($name))
        );
});

test('a guest sees an unknown address as a standalone 404 with no home link', function () {
    $this->get('/no-such-page')
        ->assertNotFound()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Error')
            ->where('status', 404)
            ->where('withAdminLayout', false)
            ->where('homeUrl', null)
        );
});

test('a signed-in user sees a forbidden page inside the admin', function () {
    $this->actingAs($this->createUserWithPermissions([]));

    $this->get('/error-pages-test/403')
        ->assertForbidden()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Error')
            ->where('title', __('errors.403.title'))
            ->where('withAdminLayout', true)
        );
});

test('statuses without their own wording use the client or server wording', function (int $status, string $wording) {
    config(['app.debug' => false]);

    $this->get("/error-pages-test/{$status}")
        ->assertStatus($status)
        ->assertInertia(fn (Assert $page) => $page
            ->component('Error')
            ->where('status', $status)
            ->where('title', __("errors.{$wording}.title"))
        );
})->with([
    'a 4xx' => [418, 'client'],
    'a 5xx' => [502, 'server'],
]);

test('crashes show the error page without debug, and the debug page with it', function () {
    Route::middleware('web')->get('error-pages-test-exception', fn () => throw new RuntimeException('Broken'));

    config(['app.debug' => false]);

    $this->get('/error-pages-test-exception')
        ->assertInternalServerError()
        ->assertInertia(fn (Assert $page) => $page->component('Error')->where('status', 500));

    config(['app.debug' => true]);

    $this->get('/error-pages-test-exception')
        ->assertInternalServerError()
        ->assertDontSee('"component":"Error"', false);
});

test('a disabled tenant shows a standalone 503, even to a signed-in user', function () {
    $this->actingAs($this->createUserWithPermissions([]));
    tenant()->update(['disabled_at' => now()]);

    $this->get(route('admin.dashboard'))
        ->assertServiceUnavailable()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Error')
            ->where('title', __('errors.503.title'))
            ->where('withAdminLayout', false)
        );
});

test('an expired page sends them back to try again', function () {
    $this->actingAs($this->createUserWithPermissions([]));

    $this->from(route('admin.dashboard'))
        ->get('/error-pages-test/419')
        ->assertRedirect(route('admin.dashboard'))
        ->assertSessionHas('error', __('errors.419.message'));
});

test('the api keeps answering errors with json', function () {
    $this->get('/api/no-such-endpoint')
        ->assertNotFound()
        ->assertJsonStructure(['message']);

    $this->getJson('/error-pages-test/404')
        ->assertNotFound()
        ->assertJsonStructure(['message']);
});
