<?php

use App\Models\User;
use App\Services\Authorisation\Enums\Role as RoleEnum;
use Database\Seeders\RoleUserSeeder;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\Console\Exception\InvalidOptionException;

test('the command needs a tenant that exists', function () {
    app()->detectEnvironment(fn () => 'local');

    $this->artisan('tenants:make-super-admin', ['tenant' => 'nope'])
        ->expectsOutputToContain('No tenant with the ID nope.')
        ->assertFailed();
});

test('the command only runs in the local environment', function (string $environment) {
    app()->detectEnvironment(fn () => $environment);

    $this->artisan('tenants:make-super-admin', ['tenant' => tenant()->getTenantKey()])
        ->expectsOutputToContain('only runs in the local environment')
        ->assertFailed();

    expect(User::query()->where('email', 'superadmin@example.com')->exists())->toBeFalse();
})->with(['production', 'staging', 'testing']);

test('the command has no option to force it outside the local environment', function () {
    app()->detectEnvironment(fn () => 'production');

    expect(fn () => $this->artisan('tenants:make-super-admin', ['tenant' => tenant()->getTenantKey(), '--force' => true])->run())
        ->toThrow(InvalidOptionException::class);

    expect(User::query()->where('email', 'superadmin@example.com')->exists())->toBeFalse();
});

test('the command makes the default super admin, and resets it when run again', function () {
    app()->detectEnvironment(fn () => 'local');

    $this->artisan('tenants:make-super-admin', ['tenant' => tenant()->getTenantKey()])
        ->expectsOutputToContain('superadmin@example.com')
        ->assertSuccessful();

    $user = User::query()->where('email', 'superadmin@example.com')->sole();
    $user->forceFill(['password' => Hash::make('ChangedPassword')])->save();
    $user->syncRoles([RoleEnum::Viewer->value]);

    $this->artisan('tenants:make-super-admin', ['tenant' => tenant()->getTenantKey()])->assertSuccessful();

    $user = User::query()->where('email', 'superadmin@example.com')->sole();
    expect(Hash::check(RoleUserSeeder::USERS[RoleEnum::SuperAdmin->value]['password'], $user->password))->toBeTrue()
        ->and($user->hasExactRoles([RoleEnum::SuperAdmin->value]))->toBeTrue()
        ->and($user->email_verified_at)->not->toBeNull();
});
