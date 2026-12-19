<?php

use App\Models\Tenant;
use Illuminate\Support\Facades\Exceptions;
use Stancl\Tenancy\Contracts\TenantCouldNotBeIdentifiedException;

test('a domain no tenant has is not found', function () {
    $this->get('http://nobody.example.test/')->assertNotFound();
    $this->get('http://nobody.example.test/admin')->assertNotFound();
});

test('the server\'s bare ip address is not found and not reported as an error', function () {
    Exceptions::fake();

    $this->get('http://178.62.78.7/')->assertNotFound();

    Exceptions::assertNotReported(TenantCouldNotBeIdentifiedException::class);
});

test('the api on a domain no tenant has answers not found as json', function () {
    $this->get('http://nobody.example.test/api/v1')
        ->assertNotFound()
        ->assertJsonStructure(['message']);
});

test('a tenant\'s own domain still reaches the tenant', function () {
    $tenant = Tenant::factory()->create();
    $tenant->domains()->create(['domain' => 'acme.example.test']);

    $this->get('http://acme.example.test/api/v1')->assertOk();
});
