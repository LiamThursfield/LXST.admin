<?php

namespace App\Mcp\Tools\Dj\Concerns;

use App\Enums\Api\ApiTokenAbility;
use App\Enums\Api\ContentScope;
use App\Enums\TenantModule;
use App\Http\Resources\Tenant\Admin\Dj\HistorySessionResource;
use App\Models\Dj\HistorySession;
use App\Models\Settings\DjSettings;
use Carbon\CarbonImmutable;

/**
 * The DJ play history tools: their ability and module, the API they refresh, and how they show a session
 */
trait IsHistoryTool
{
    public function ability(): ApiTokenAbility
    {
        return ApiTokenAbility::McpDjHistory;
    }

    protected function module(): TenantModule
    {
        return TenantModule::Dj;
    }

    protected function contentScope(): ContentScope
    {
        return ContentScope::Dj;
    }

    /**
     * A session as the admin lists it. Expects `gig` and `library` loaded and `plays_count` counted.
     *
     * @return array<string, mixed>
     */
    protected function sessionData(HistorySession $session): array
    {
        return (new HistorySessionResource($session))->resolve();
    }

    /**
     * The start of a day (Y-m-d) in the DJ's default timezone, in the app's timezone the database
     * stores times in, for filtering by date
     */
    protected function startOfDay(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date, app(DjSettings::class)->default_timezone)->startOfDay()->setTimezone(config('app.timezone'));
    }
}
