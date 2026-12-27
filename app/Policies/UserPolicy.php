<?php

namespace App\Policies;

use App\Models\User;
use App\Services\Authorisation\Enums\CorePermission;
use App\Services\Authorisation\Enums\Role;

/**
 * Who can manage a tenant's users. Changing someone means being able to change their email address,
 * and so take over their account, which is why it depends on their role and not only on permission.
 * Super Admins skip these checks (see AuthorisationServiceProvider), so they can manage everyone.
 */
class UserPolicy
{
    /**
     * Whether the user can list users.
     */
    public function viewAny(User $user): bool
    {
        return $user->can(CorePermission::ViewUsers);
    }

    /**
     * Whether the user can view the given user.
     */
    public function view(User $user, User $other): bool
    {
        return $user->can(CorePermission::ViewUsers);
    }

    /**
     * Whether the user can create users. The roles they can give are User::assignableRoles().
     */
    public function create(User $user): bool
    {
        return $user->can(CorePermission::ManageUsers);
    }

    /**
     * Whether the user can update the given user: only someone whose role is below their own.
     */
    public function update(User $user, User $other): bool
    {
        return $user->can(CorePermission::ManageUsers) && $this->outranks($user, $other);
    }

    /**
     * Whether the user can delete the given user: only someone whose role is below their own.
     */
    public function delete(User $user, User $other): bool
    {
        return $user->can(CorePermission::ManageUsers) && $this->outranks($user, $other);
    }

    protected function outranks(User $user, User $other): bool
    {
        return $user->highestRole()?->canManage($other->highestRole()) ?? false;
    }
}
