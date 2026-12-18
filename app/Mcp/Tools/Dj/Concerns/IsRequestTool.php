<?php

namespace App\Mcp\Tools\Dj\Concerns;

use App\Enums\Api\ApiTokenAbility;
use App\Enums\TenantModule;
use App\Models\Dj\SongListItem;
use App\Models\User;

/**
 * The DJ song request tools: read-only, for a user who can see the request queue in the admin.
 * Requesters' names are left out: the tools are for what was asked for, not who asked.
 */
trait IsRequestTool
{
    public function ability(): ApiTokenAbility
    {
        return ApiTokenAbility::McpDjRequests;
    }

    protected function module(): TenantModule
    {
        return TenantModule::Dj;
    }

    protected function userCan(User $user): bool
    {
        return $user->can('viewRequests', SongListItem::class);
    }
}
