<?php

namespace App\Mcp\Tools\Dj;

use App\Enums\Dj\RequestStatus;
use App\Http\Queries\Tenant\Admin\Dj\RequestQueueQuery;
use App\Http\Resources\Tenant\Admin\Dj\RequestQueueItemResource;
use App\Mcp\Support\ToolCall;
use App\Mcp\Support\ToolRefused;
use App\Mcp\Tools\Dj\Concerns\IsRequestTool;
use App\Mcp\Tools\McpTool;
use App\Models\Dj\Gig;
use App\Models\Dj\SongListItem;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class ListGigRequests extends McpTool
{
    use IsRequestTool;

    protected string $name = 'list_gig_requests';

    protected string $description = 'A gig\'s song requests, as in the admin\'s request queue: pending (most votes first), accepted, played and declined. Each has its votes, the guest\'s message, whether the song is in the library, and its types on the gig\'s setlists (must_play, maybe, do_not_play). Without gig_id, it\'s the gig pinned as live, or else the latest gig that has started.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'gig_id' => $schema->integer()->description('Leave out for the gig pinned as live, or the latest one that has started'),
            'status' => $schema->string()->enum(array_map(fn (RequestStatus $status) => $status->value, RequestStatus::cases()))->description('Only requests with this status'),
        ];
    }

    protected function run(Request $request, User $user, ToolCall $call): Response|ResponseFactory
    {
        $validated = $request->validate([
            'gig_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::enum(RequestStatus::class)],
        ]);

        $gig = $this->gig(isset($validated['gig_id']) ? (int) $validated['gig_id'] : null);
        $call->target('gig', $gig);

        $queue = app(RequestQueueQuery::class)->handle($gig);
        $status = isset($validated['status']) ? RequestStatus::from($validated['status']) : null;

        $requests = collect($queue['items'])
            ->filter(fn ($items, string $itemStatus) => $status === null || $itemStatus === $status->value)
            ->flatten(1)
            ->map(fn (SongListItem $item) => [
                ...Arr::except((new RequestQueueItemResource($item, $queue['setlistTypes'][$item->id] ?? []))->resolve(), ['requester_name', 'song_url']),
                'song_id' => $item->canonical_track_id,
            ])
            ->values()
            ->all();

        return $this->result([
            'gig' => [
                'id' => $gig->id,
                'name' => $gig->name,
                'timezone' => $gig->timezone,
                'starts_at' => $gig->starts_at->toIso8601String(),
                'ends_at' => $gig->ends_at->toIso8601String(),
                'requests_open' => $gig->requestsOpenAt(now()),
            ],
            'counts' => collect($queue['items'])->map->count()->all(),
            'requests' => $requests,
        ]);
    }

    protected function gig(?int $id): Gig
    {
        if ($id !== null) {
            return Gig::query()->find($id) ?? throw new ToolRefused(__('mcp.errors.not_found', ['type' => 'gig']));
        }

        // Not CurrentGig::resolve(): its fallback is the next upcoming gig, which has no requests to review
        return Gig::query()->where('is_pinned', true)->first()
            ?? Gig::query()->where('starts_at', '<=', now())->latest('starts_at')->first()
            ?? throw new ToolRefused(__('mcp.errors.not_found', ['type' => 'gig']));
    }
}
