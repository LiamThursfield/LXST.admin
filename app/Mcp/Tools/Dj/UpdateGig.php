<?php

namespace App\Mcp\Tools\Dj;

use App\Http\Requests\Tenant\Admin\Dj\GigUpdateRequest;
use App\Mcp\Support\AdminRequest;
use App\Mcp\Support\ToolCall;
use App\Mcp\Support\ToolRefused;
use App\Mcp\Tools\Dj\Concerns\EditsGigs;
use App\Mcp\Tools\Dj\Concerns\IsHistoryTool;
use App\Mcp\Tools\McpTool;
use App\Models\Dj\Gig;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

/**
 * Changes a gig's details, times or what the website shows about it, e.g. naming one created from
 * history after its venue. Its request settings are left to the admin, as they change what guests
 * can do on its request page.
 */
#[IsIdempotent]
class UpdateGig extends McpTool
{
    use EditsGigs;
    use IsHistoryTool;

    protected string $name = 'update_gig';

    protected string $description = 'Changes a gig\'s details, times or what the DJ\'s website shows about it (is_listed, tags, description, image, link button, time labels), e.g. naming a gig created from history after where it was. Only what you send changes; tags replace the gig\'s tags. Times are on the gig\'s own clock: changing only the timezone keeps the gig\'s times, as they came from its plays. Its request settings can only be changed in the admin.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required(),
            ...$this->gigFieldsSchema($schema, creating: false),
        ];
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
        $validated = $request->validate(['id' => ['required', 'integer']]);
        $gig = Gig::query()->find((int) $validated['id']);

        if (! $gig instanceof Gig) {
            throw new ToolRefused(__('mcp.errors.not_found', ['type' => 'gig']));
        }

        $call->target('gig', $gig);
        $before = $this->gigSnapshot($gig);
        $timezone = (string) ($request->get('timezone') ?? $gig->timezone);

        $input = [
            ...Arr::only($before, self::GIG_FIELDS),
            // On the (new) timezone's clock, so a gig whose times aren't given keeps the same instants
            'starts_at' => $this->onClock($gig->starts_at, $timezone),
            'ends_at' => $this->onClock($gig->ends_at, $timezone),
            ...Arr::only($request->all(), self::GIG_FIELDS),
            'request_settings' => $gig->request_settings?->toArray(),
        ];

        $update = AdminRequest::validate(GigUpdateRequest::class, $input, $user, ['gig' => $gig]);
        $gig->update($update->gigAttributes());

        $after = $this->gigSnapshot($gig->fresh() ?? $gig);
        $call->changed($before, $after);

        return $this->result([
            'gig' => [...$after, 'url' => route('admin.dj.gigs.edit', $gig)],
            'overlaps' => $this->overlaps($gig),
        ]);
    }
}
