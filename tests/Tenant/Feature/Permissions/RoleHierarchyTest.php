<?php

use App\Models\User;
use App\Services\Authorisation\Enums\Role;

/**
 * A user with the role, or with no role at all
 */
function userWithRole(?Role $role): User
{
    $user = User::factory()->create();

    if ($role !== null) {
        $user->assignRole($role->value);
    }

    return $user;
}

test('users can only manage people whose role is below their own', function (Role $role, array $manageable) {
    $user = userWithRole($role);

    foreach ([...Role::cases(), null] as $otherRole) {
        $other = userWithRole($otherRole);
        $expected = in_array($otherRole, $manageable, true);
        $description = "{$role->value} managing ".($otherRole->value ?? 'a user with no role');

        expect($user->can('update', $other))->toBe($expected, $description)
            ->and($user->can('delete', $other))->toBe($expected, $description);
    }
})->with([
    'super admin' => [Role::SuperAdmin, [Role::SuperAdmin, Role::Admin, Role::Editor, Role::Viewer, null]],
    'admin' => [Role::Admin, [Role::Editor, Role::Viewer, null]],
    'editor' => [Role::Editor, []],
    'viewer' => [Role::Viewer, []],
]);

test('a user is as senior as their highest role', function () {
    $admin = userWithRole(Role::Admin);
    $other = userWithRole(Role::Viewer);

    expect($admin->can('update', $other))->toBeTrue();

    $other->assignRole(Role::SuperAdmin->value);

    expect($admin->can('update', $other))->toBeFalse();
});

test('users can only give roles below their own', function (?Role $role, array $assignable) {
    expect(userWithRole($role)->assignableRoles())->toBe($assignable);
})->with([
    'super admin' => [Role::SuperAdmin, Role::cases()],
    'admin' => [Role::Admin, [Role::Editor, Role::Viewer]],
    'no role' => [null, []],
]);
