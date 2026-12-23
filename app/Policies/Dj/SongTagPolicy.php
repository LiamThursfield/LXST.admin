<?php

namespace App\Policies\Dj;

use App\Models\Dj\SongTag;
use App\Models\User;
use App\Services\Authorisation\Enums\DjPermission;

/**
 * The list of song tags is part of the library, so it follows the library permissions
 */
class SongTagPolicy
{
    /**
     * Whether the user can see the list of song tags.
     */
    public function viewAny(User $user): bool
    {
        return $user->can(DjPermission::ViewLibrary);
    }

    /**
     * Whether the user can add song tags.
     */
    public function create(User $user): bool
    {
        return $user->can(DjPermission::ManageLibrary);
    }

    /**
     * Whether the user can rename, hide, merge or reorder song tags.
     */
    public function update(User $user, ?SongTag $songTag = null): bool
    {
        return $user->can(DjPermission::ManageLibrary);
    }
}
