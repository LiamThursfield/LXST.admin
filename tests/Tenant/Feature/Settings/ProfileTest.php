<?php

use App\Models\User;
use App\Services\Authorisation\Enums\Role;

test('profile page is displayed', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->get(route('admin.settings.profile.edit'));

    $response->assertOk();
});

test('profile information can be updated', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch(route('admin.settings.profile.update'), [
            'first_name' => 'Test',
            'last_name' => 'User',
            'email' => 'test@example.com',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.settings.profile.edit'));

    $user->refresh();

    expect($user->name)->toBe('Test User');
    expect($user->email)->toBe('test@example.com');
    expect($user->email_verified_at)->toBeNull();
});

test('email verification status is unchanged when the email address is unchanged', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch(route('admin.settings.profile.update'), [
            'first_name' => 'Test',
            'last_name' => 'User',
            'email' => $user->email,
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.settings.profile.edit'));

    expect($user->refresh()->email_verified_at)->not->toBeNull();
});

test('user can delete their account', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->delete(route('admin.settings.profile.destroy'), [
            'password' => 'password',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('home'));

    $this->assertGuest();
    expect($user->fresh())->toBeNull();
});

test('correct password must be provided to delete account', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from(route('admin.settings.profile.edit'))
        ->delete(route('admin.settings.profile.destroy'), [
            'password' => 'wrong-password',
        ]);

    $response
        ->assertSessionHasErrors('password')
        ->assertRedirect(route('admin.settings.profile.edit'));

    expect($user->fresh())->not->toBeNull();
});

test('the only super admin cannot delete their account', function () {
    $user = User::factory()->create();
    $user->assignRole(Role::SuperAdmin->value);
    $deleteAccount = fn () => $this->actingAs($user)->delete(route('admin.settings.profile.destroy'), ['password' => 'password']);

    $deleteAccount()->assertSessionHasErrors(['password' => 'There has to be at least one Super Admin. Make someone else one first.']);
    $this->assertAuthenticatedAs($user);
    expect($user->fresh())->not->toBeNull();

    User::factory()->create()->assignRole(Role::SuperAdmin->value);

    $deleteAccount()->assertSessionHasNoErrors();
    expect($user->fresh())->toBeNull();
});
