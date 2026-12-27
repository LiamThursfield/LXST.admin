<?php

use App\Models\User;
use App\Services\Authorisation\Enums\CorePermission;
use App\Services\Authorisation\Enums\Role;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * A signed-in user whose name and email can't match the filters below (a random "Johnson" would match "Joh")
 */
const FIXED_ACTING_USER = ['first_name' => 'Acting', 'last_name' => 'Tester', 'email' => 'acting.tester@test.example'];

test('guests are redirected to the login page when trying to access user index', function () {
    $response = $this->get(route('admin.users.index'));

    $response->assertRedirect(route('login'));
});

test('authenticated users cannot visit the user index if they do not have the required permission', function () {
    $user = $this->createUserWithPermissions([]);
    $this->actingAs($user);

    $response = $this->get(route('admin.users.index'));

    $response->assertForbidden();
});

test('authenticated users can visit the user index if they have the required permission', function () {
    $user = $this->createUserWithPermissions([CorePermission::ViewUsers]);
    $this->actingAs($user);

    $response = $this->get(route('admin.users.index'));

    $response->assertOk();

    $response->assertInertia(fn (Assert $page) => $page
        ->component('admin/user/Index')
        ->has('users.data')
    );
});

test('user index can be filtered by first name', function () {
    $user = $this->createUserWithPermissions([CorePermission::ViewUsers], FIXED_ACTING_USER);
    $this->actingAs($user);

    User::factory()->create(['first_name' => 'John', 'last_name' => 'Doe']);
    User::factory()->create(['first_name' => 'Jane', 'last_name' => 'Doe']);

    $response = $this->get(route('admin.users.index', ['filter[first_name]' => 'Joh']));

    $response->assertOk();

    $response->assertInertia(fn (Assert $page) => $page
        ->component('admin/user/Index')
        ->has('users.data', 1)
        ->where('users.data.0.first_name', 'John')
    );
});

test('user index can be filtered by last name', function () {
    $user = $this->createUserWithPermissions([CorePermission::ViewUsers], FIXED_ACTING_USER);
    $this->actingAs($user);

    User::factory()->create(['first_name' => 'John', 'last_name' => 'Smith']);
    User::factory()->create(['first_name' => 'Jane', 'last_name' => 'Doe']);

    $response = $this->get(route('admin.users.index', ['filter[last_name]' => 'Smi']));

    $response->assertOk();

    $response->assertInertia(fn (Assert $page) => $page
        ->component('admin/user/Index')
        ->has('users.data', 1)
        ->where('users.data.0.last_name', 'Smith')
    );
});

test('user index can be filtered by email', function () {
    $user = $this->createUserWithPermissions([CorePermission::ViewUsers], FIXED_ACTING_USER);
    $this->actingAs($user);

    User::factory()->create(['first_name' => 'John', 'last_name' => 'Smith', 'email' => 'john@example.com']);
    User::factory()->create(['first_name' => 'Jane', 'last_name' => 'Doe', 'email' => 'jane@example.com']);

    $response = $this->get(route('admin.users.index', ['filter[email]' => 'john@e']));

    $response->assertOk();

    $response->assertInertia(fn (Assert $page) => $page
        ->component('admin/user/Index')
        ->has('users.data', 1)
        ->where('users.data.0.email', 'john@example.com')
    );
});

test('user index can be filtered by role', function () {
    $user = $this->createUserWithPermissions([CorePermission::ViewUsers]);
    $this->actingAs($user);

    $admin = User::factory()->create(['first_name' => 'Admin']);
    $admin->assignRole('Admin');

    $editor = User::factory()->create(['first_name' => 'Viewer']);
    $editor->assignRole('Viewer');

    $response = $this->get(route('admin.users.index', ['filter[role]' => ['Admin']]));

    $response->assertOk();

    $response->assertInertia(fn (Assert $page) => $page
        ->component('admin/user/Index')
        ->has('users.data', 1)
        ->where('users.data.0.first_name', 'Admin')
    );
});

test('user index can be sorted by first name', function () {
    $user = $this->createUserWithPermissions([CorePermission::ViewUsers], ['first_name' => 'Mister']);
    $this->actingAs($user);

    User::factory()->create(['first_name' => 'Zebra']);
    User::factory()->create(['first_name' => 'Apple']);

    $response = $this->get(route('admin.users.index', ['sort' => 'first_name']));

    $response->assertOk();

    $response->assertInertia(fn (Assert $page) => $page
        ->component('admin/user/Index')
        ->where('users.data.0.first_name', 'Apple')
        ->where('users.data.2.first_name', 'Zebra')
    );
});

test('authenticated users cannot view a user if they do not have the required permission', function () {
    $user = $this->createUserWithPermissions([]);
    $this->actingAs($user);

    $otherUser = User::factory()->create();

    $response = $this->get(route('admin.users.show', $otherUser));

    $response->assertForbidden();
});

test('authenticated users can view a user if they have the required permission', function () {
    $user = $this->createUserWithPermissions([CorePermission::ViewUsers]);
    $this->actingAs($user);

    $otherUser = User::factory()->create([
        'first_name' => 'Jane',
        'last_name' => 'Doe',
        'email' => 'jane@example.com',
    ]);

    $response = $this->get(route('admin.users.show', $otherUser));

    $response->assertOk();

    $response->assertInertia(fn (Assert $page) => $page
        ->component('admin/user/Show')
        ->where('user.data.first_name', 'Jane')
        ->where('user.data.last_name', 'Doe')
        ->where('user.data.email', 'jane@example.com')
    );
});

test('authenticated users cannot edit a user if they do not have the required permission', function () {
    $user = $this->createUserWithPermissions([CorePermission::ViewUsers]);
    $this->actingAs($user);

    $otherUser = User::factory()->create();

    $response = $this->get(route('admin.users.edit', $otherUser));

    $response->assertForbidden();
});

test('authenticated users can edit a user if they have the required permission', function () {
    $user = User::factory()->create();
    $user->assignRole(Role::Admin->value);
    $this->actingAs($user);

    $otherUser = User::factory()->create([
        'first_name' => 'Jane',
        'last_name' => 'Doe',
        'email' => 'jane@example.com',
    ]);

    $response = $this->get(route('admin.users.edit', $otherUser));

    $response->assertOk();

    $response->assertInertia(fn (Assert $page) => $page
        ->component('admin/user/Edit')
        ->where('user.data.first_name', 'Jane')
        ->where('user.data.last_name', 'Doe')
        ->where('user.data.email', 'jane@example.com')
    );
});

test('authenticated users cannot update a user if they do not have the required permission', function () {
    $user = $this->createUserWithPermissions([CorePermission::ViewUsers]);
    $this->actingAs($user);

    $otherUser = User::factory()->create();

    $response = $this->put(route('admin.users.update', $otherUser), [
        'first_name' => 'Updated',
        'last_name' => 'User',
        'email' => 'updated@example.com',
    ]);

    $response->assertForbidden();
});

test('authenticated users can update a user if they have the required permission', function () {
    $user = User::factory()->create();
    $user->assignRole(Role::Admin->value);
    $this->actingAs($user);

    $otherUser = User::factory()->create([
        'first_name' => 'Jane',
        'last_name' => 'Doe',
        'email' => 'jane@example.com',
    ]);

    $response = $this->put(route('admin.users.update', $otherUser), [
        'first_name' => 'Jane Updated',
        'last_name' => 'Doe Updated',
        'email' => 'jane.updated@example.com',
    ]);

    $response->assertRedirect(route('admin.users.index'));
    $response->assertSessionHas('success', 'User updated successfully.');

    $otherUser->refresh();
    expect($otherUser->first_name)->toBe('Jane Updated');
    expect($otherUser->last_name)->toBe('Doe Updated');
    expect($otherUser->email)->toBe('jane.updated@example.com');
});

test('updating a user can sync roles', function () {
    $user = User::factory()->create();
    $user->assignRole(Role::Admin->value);
    $this->actingAs($user);

    $otherUser = User::factory()->create();
    $otherUser->assignRole(Role::Viewer->value);

    expect($otherUser->hasRole(Role::Viewer->value))->toBeTrue();
    expect($otherUser->hasRole(Role::Editor->value))->toBeFalse();

    $response = $this->put(route('admin.users.update', $otherUser), [
        'first_name' => $otherUser->first_name,
        'last_name' => $otherUser->last_name,
        'email' => $otherUser->email,
        'roles' => [Role::Editor->value],
    ]);

    $response->assertRedirect(route('admin.users.index'));

    $otherUser->refresh();
    expect($otherUser->hasRole(Role::Editor->value))->toBeTrue();
    expect($otherUser->hasRole(Role::Viewer->value))->toBeFalse();
});

test('updating a user without roles does not change existing roles', function () {
    $user = User::factory()->create();
    $user->assignRole(Role::Admin->value);
    $this->actingAs($user);

    $otherUser = User::factory()->create();
    $otherUser->assignRole(Role::Viewer->value);

    $response = $this->put(route('admin.users.update', $otherUser), [
        'first_name' => 'Updated',
        'last_name' => 'User',
        'email' => 'updated@example.com',
    ]);

    $response->assertRedirect(route('admin.users.index'));

    $otherUser->refresh();
    expect($otherUser->hasRole(Role::Viewer->value))->toBeTrue();
});

test('updating a user validates unique email', function () {
    $user = User::factory()->create();
    $user->assignRole(Role::Admin->value);
    $this->actingAs($user);

    User::factory()->create(['email' => 'existing@example.com']);
    $otherUser = User::factory()->create(['email' => 'other@example.com']);

    $response = $this->put(route('admin.users.update', $otherUser), [
        'first_name' => 'Updated',
        'last_name' => 'User',
        'email' => 'existing@example.com',
    ]);

    $response->assertSessionHasErrors(['email']);
});

test('authenticated users cannot delete a user if they do not have the required permission', function () {
    $user = $this->createUserWithPermissions([CorePermission::ViewUsers]);
    $this->actingAs($user);

    $otherUser = User::factory()->create();

    $response = $this->delete(route('admin.users.destroy', $otherUser));

    $response->assertForbidden();
});

test('authenticated users can delete a user if they have the required permission', function () {
    $user = User::factory()->create();
    $user->assignRole(Role::Admin->value);
    $this->actingAs($user);

    $otherUser = User::factory()->create();

    $response = $this->delete(route('admin.users.destroy', $otherUser));

    $response->assertRedirect();
    $response->assertSessionHas('success', 'User deleted successfully.');

    expect(User::find($otherUser->id))->toBeNull();
});

test('an admin cannot change or delete someone as senior as them', function (Role $role) {
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin->value);
    $this->actingAs($admin);

    $otherUser = User::factory()->create(['email' => 'senior@example.com']);
    $otherUser->assignRole($role->value);

    $this->get(route('admin.users.edit', $otherUser))->assertForbidden();
    $this->put(route('admin.users.update', $otherUser), [
        'first_name' => 'Taken',
        'last_name' => 'Over',
        'email' => 'taken.over@example.com',
        'roles' => [],
    ])->assertForbidden();
    $this->delete(route('admin.users.destroy', $otherUser))->assertForbidden();

    $otherUser = $otherUser->fresh();
    expect($otherUser?->email)->toBe('senior@example.com')
        ->and($otherUser?->hasExactRoles([$role->value]))->toBeTrue();
})->with([
    'super admin' => Role::SuperAdmin,
    'another admin' => Role::Admin,
]);

test('an admin cannot raise their own role', function () {
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin->value);

    $this->actingAs($admin)->put(route('admin.users.update', $admin), [
        'first_name' => $admin->first_name,
        'last_name' => $admin->last_name,
        'email' => $admin->email,
        'roles' => [Role::SuperAdmin->value],
    ])->assertForbidden();

    expect($admin->fresh()?->hasExactRoles([Role::Admin->value]))->toBeTrue();
});

test('an admin cannot give a role that is not below their own', function (string $role) {
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin->value);
    $this->actingAs($admin);

    $viewer = User::factory()->create();
    $viewer->assignRole(Role::Viewer->value);
    $error = ['roles.0' => 'You can\'t give someone this role.'];

    $this->put(route('admin.users.update', $viewer), [
        'first_name' => $viewer->first_name,
        'last_name' => $viewer->last_name,
        'email' => $viewer->email,
        'roles' => [$role],
    ])->assertSessionHasErrors($error);
    $this->post(route('admin.users.store'), [
        'first_name' => 'New',
        'last_name' => 'Person',
        'email' => 'new.person@example.com',
        'roles' => [$role],
    ])->assertSessionHasErrors($error);

    expect($viewer->fresh()?->hasExactRoles([Role::Viewer->value]))->toBeTrue()
        ->and(User::query()->where('email', 'new.person@example.com')->exists())->toBeFalse();
})->with([
    'super admin' => Role::SuperAdmin->value,
    'admin' => Role::Admin->value,
    'a role that does not exist' => 'owner',
]);

test('an admin can create a user with a role below their own', function () {
    Notification::fake();
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin->value);

    $this->actingAs($admin)->post(route('admin.users.store'), [
        'first_name' => 'New',
        'last_name' => 'Person',
        'email' => 'new.person@example.com',
        'roles' => [Role::Editor->value],
    ])->assertSessionHasNoErrors()->assertRedirect(route('admin.users.index'));

    expect(User::query()->firstWhere('email', 'new.person@example.com')?->hasExactRoles([Role::Editor->value]))->toBeTrue();
});

test('a super admin can change, promote and delete anyone', function () {
    $superAdmin = User::factory()->create();
    $superAdmin->assignRole(Role::SuperAdmin->value);
    $this->actingAs($superAdmin);

    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin->value);

    $this->put(route('admin.users.update', $admin), [
        'first_name' => $admin->first_name,
        'last_name' => $admin->last_name,
        'email' => $admin->email,
        'roles' => [Role::SuperAdmin->value],
    ])->assertSessionHasNoErrors();
    expect($admin->fresh()?->hasExactRoles([Role::SuperAdmin->value]))->toBeTrue();

    $this->delete(route('admin.users.destroy', $admin))->assertSessionHasNoErrors();
    expect($admin->fresh())->toBeNull();
});

test('the only super admin cannot be demoted or deleted', function () {
    $superAdmin = User::factory()->create();
    $superAdmin->assignRole(Role::SuperAdmin->value);
    $this->actingAs($superAdmin);

    $this->put(route('admin.users.update', $superAdmin), [
        'first_name' => $superAdmin->first_name,
        'last_name' => $superAdmin->last_name,
        'email' => $superAdmin->email,
        'roles' => [Role::Admin->value],
    ])->assertSessionHasErrors(['roles' => 'There has to be at least one Super Admin. Make someone else one first.']);
    $this->delete(route('admin.users.destroy', $superAdmin))
        ->assertSessionHasErrors(['user' => 'There has to be at least one Super Admin. Make someone else one first.']);

    expect($superAdmin->fresh()?->hasExactRoles([Role::SuperAdmin->value]))->toBeTrue();
});

test('the user pages only offer the roles and actions an admin can use', function () {
    $admin = User::factory()->create(['email' => 'a@example.com']);
    $admin->assignRole(Role::Admin->value);
    User::factory()->create(['email' => 'b@example.com'])->assignRole(Role::SuperAdmin->value);
    $editor = User::factory()->create(['email' => 'c@example.com']);
    $editor->assignRole(Role::Editor->value);
    $this->actingAs($admin);

    $roles = [Role::Editor->toSelectItem(), Role::Viewer->toSelectItem()];
    $this->get(route('admin.users.create'))->assertInertia(fn (Assert $page) => $page->where('roles', $roles));
    $this->get(route('admin.users.edit', $editor))->assertInertia(fn (Assert $page) => $page->where('roles', $roles));

    $this->get(route('admin.users.index'))->assertInertia(fn (Assert $page) => $page
        ->has('users.data', 3)
        // Themselves and the super admin can only be viewed
        ->has('users.data.0.actions', 1)
        ->where('users.data.0.actions.0.label', __('common.actions.view'))
        ->has('users.data.1.actions', 1)
        ->where('users.data.1.actions.0.label', __('common.actions.view'))
        ->has('users.data.2.actions', 2)
        ->where('users.data.2.actions.0.label', __('common.actions.edit'))
        ->where('users.data.2.actions.1.label', __('common.actions.delete'))
        // The list can still be filtered by every role
        ->has('roles', count(Role::cases()))
    );
});
