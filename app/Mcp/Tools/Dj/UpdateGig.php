<?php

namespace App\Mcp\Tools\Dj;

use App\Http\Requests\Tenant\Admin\Dj\GigUpdateRequest;
use App\Mcp\Support\AdminRequest;
use App\Mcp\Support\ToolCall;
use App\Mcp\Support\ToolRefused;
use App\Mcp\Tools\Dj\Concerns\IsHistoryTool;
use App\Mcp\Tools\McpTool;
use App\Models\Dj\Gig;
use App\Models\User;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use DateTimeZone;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

/**
 * Changes a gig's details, e.g. naming one created from history after its venue. Its times and
 * request settings are left to the admin, as they change what guests see on its request page.
 */
#[IsIdempotent]
class UpdateGig extends McpTool
{
    use IsHistoryTool;

    /** The attributes this tool can change */
    public const array ATTRIBUTES = ['name', 'venue', 'location', 'notes', 'timezone'];

    protected string $name = 'update_gig';

    protected string $description = 'Changes a gig\'s name, venue, location, notes or timezone, e.g. naming a gig created from history after where it was. Only what you send changes. Changing the timezone keeps the gig\'s times, as they came from its plays. Its times and request settings can only be changed in the admin.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required(),
            'name' => $schema->string()->max(255),
            'venue' => $schema->string()->max(255)->nullable(),
            'location' => $schema->string()->max(255)->nullable()->description('e.g. the town or city'),
            'notes' => $schema->string()->max(5000)->nullable(),
            'timezone' => $schema->string()->description('An IANA timezone, e.g. Europe/London'),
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
        $before = $this->snapshot($gig);
        $timezone = (string) ($request->get('timezone') ?? $gig->timezone);

        $input = [
            ...Arr::only($before, self::ATTRIBUTES),
            ...Arr::only($request->all(), self::ATTRIBUTES),
            // On the (new) timezone's clock, so the gig keeps the same instants
            'starts_at' => $this->onClock($gig->starts_at, $timezone),
            'ends_at' => $this->onClock($gig->ends_at, $timezone),
            'request_settings' => $gig->request_settings?->toArray(),
            // What a website shows, kept as it is
            'is_listed' => $gig->is_listed,
            'tags' => $gig->tags,
            'description' => $gig->description,
            'image_file_id' => $gig->image_file_id,
            'link_label' => $gig->link_label,
            'link_url' => $gig->link_url,
            'start_time_label' => $gig->start_time_label,
            'end_time_label' => $gig->end_time_label,
        ];

        $update = AdminRequest::validate(GigUpdateRequest::class, $input, $user, ['gig' => $gig]);
        $gig->update($update->gigAttributes());

        $after = $this->snapshot($gig->fresh() ?? $gig);
        $call->changed($before, $after);

        return $this->result(['gig' => [...$after, 'url' => route('admin.dj.gigs.edit', $gig)]]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function snapshot(Gig $gig): array
    {
        return [
            'id' => $gig->id,
            'name' => $gig->name,
            'venue' => $gig->venue,
            'location' => $gig->location,
            'notes' => $gig->notes,
            'timezone' => $gig->timezone,
            'starts_at' => $gig->starts_at->toIso8601String(),
            'ends_at' => $gig->ends_at->toIso8601String(),
        ];
    }

    /**
     * A time as the admin's gig form enters it: on the gig's clock, to the minute
     */
    protected function onClock(DateTimeInterface $time, string $timezone): string
    {
        return CarbonImmutable::instance($time)->setTimezone($this->validTimezone($timezone))->format('Y-m-d\\TH:i');
    }

    /**
     * The timezone, or UTC while an invalid one waits for validation to refuse it
     */
    protected function validTimezone(string $timezone): string
    {
        return in_array($timezone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true) ? $timezone : 'UTC';
    }
}
