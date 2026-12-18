<?php

namespace App\Mcp\Tools\Dj;

use App\Http\Requests\Tenant\Admin\Dj\GigStoreRequest;
use App\Mcp\Support\AdminRequest;
use App\Mcp\Support\ToolCall;
use App\Mcp\Tools\Dj\Concerns\EditsGigs;
use App\Mcp\Tools\Dj\Concerns\IsHistoryTool;
use App\Mcp\Tools\McpTool;
use App\Models\Dj\Gig;
use App\Models\Dj\TagSet;
use App\Models\Settings\DjSettings;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;

/**
 * Creates a gig, e.g. an upcoming show, as the admin's gig form does. Its request settings follow
 * the DJ settings; a person changes them in the admin.
 */
class CreateGig extends McpTool
{
    use EditsGigs;
    use IsHistoryTool;

    protected string $name = 'create_gig';

    protected string $description = 'Creates a gig, e.g. an upcoming show, with its times on its own clock. It is listed on the DJ\'s website unless is_listed is false, and starts with the default tag set\'s tags unless tags are given. Its request settings follow the DJ settings. Other gigs at the same time are returned, as it may already exist: check list_gigs first when adding several.';

    public function schema(JsonSchema $schema): array
    {
        return $this->gigFieldsSchema($schema, creating: true);
    }

    protected function userCan(User $user): bool
    {
        return $user->can('viewAny', Gig::class) && $user->can('create', Gig::class);
    }

    protected function changesContent(): bool
    {
        return true;
    }

    protected function run(Request $request, User $user, ToolCall $call): Response|ResponseFactory
    {
        $input = [
            'timezone' => app(DjSettings::class)->default_timezone,
            'is_listed' => true,
            'tags' => TagSet::defaultTags(),
            ...Arr::only($request->all(), self::GIG_FIELDS),
            'request_settings' => null,
        ];

        $store = AdminRequest::validate(GigStoreRequest::class, $input, $user);
        $gig = Gig::query()->create($store->gigAttributes());

        $call->target('gig', $gig);
        $after = $this->gigSnapshot($gig);
        $call->changed(null, $after);

        return $this->result([
            'gig' => [...$after, 'url' => route('admin.dj.gigs.edit', $gig)],
            'overlaps' => $this->overlaps($gig),
        ]);
    }
}
