<?php

namespace App\Policies\Dj;

use App\Models\Dj\TagSet;
use App\Models\User;
use App\Services\Authorisation\Enums\DjPermission;

/**
 * Tag sets are part of setting up gigs, so they follow the gig permissions
 */
class TagSetPolicy
{
    /**
     * Whether the user can list tag sets.
     */
    public function viewAny(User $user): bool
    {
        return $user->can(DjPermission::ViewGigs);
    }

    /**
     * Whether the user can create tag sets.
     */
    public function create(User $user): bool
    {
        return $user->can(DjPermission::ManageGigs);
    }

    /**
     * Whether the user can update the given tag set.
     */
    public function update(User $user, TagSet $tagSet): bool
    {
        return $user->can(DjPermission::ManageGigs);
    }

    /**
     * Whether the user can delete the given tag set.
     */
    public function delete(User $user, TagSet $tagSet): bool
    {
        return $user->can(DjPermission::ManageGigs);
    }
}
