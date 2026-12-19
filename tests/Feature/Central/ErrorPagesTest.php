<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('a guest sees an unknown address as a standalone 404 linking to the home page', function () {
    $this->get('/no-such-page')
        ->assertNotFound()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Error')
            ->where('status', 404)
            ->where('withAdminLayout', false)
            ->where('homeUrl', route('central.home', absolute: false))
        );
});

test('a signed-in user sees an unknown admin address as a 404 inside the admin', function () {
    $this->actingAs(User::factory()->create());

    $this->get('/admin/no-such-page')
        ->assertNotFound()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Error')
            ->where('withAdminLayout', true)
            ->where('homeUrl', route('central.admin.dashboard', absolute: false))
            ->has('menus.main')
        );
});
