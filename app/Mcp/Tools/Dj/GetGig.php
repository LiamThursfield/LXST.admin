<?php

namespace App\Mcp\Tools\Dj;

use App\Http\Resources\Tenant\Admin\Dj\PlayedTrackResource;
use App\Mcp\Support\ToolCall;
use App\Mcp\Support\ToolRefused;
use App\Mcp\Tools\Dj\Concerns\IsHistoryTool;
use App\Mcp\Tools\McpTool;
use App\Models\Dj\Gig;
use App\Models\Dj\HistoryPlay;
use App\Models\Dj\HistorySession;
use App\Models\Dj\SongList;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class GetGig extends McpTool
{
    use IsHistoryTool;

    protected string $name = 'get_gig';

    protected string $description = 'A gig with its details, setlists, linked history sessions and what it played, in time order (up to 500 plays), e.g. to plan a setlist from a past gig at the same venue.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required(),
        ];
    }

    protected function userCan(User $user): bool
    {
        return $user->can('viewAny', Gig::class);
    }

    protected function run(Request $request, User $user, ToolCall $call): Response|ResponseFactory
    {
        $validated = $request->validate(['id' => ['required', 'integer']]);
        $gig = Gig::query()->find((int) $validated['id']) ?? throw new ToolRefused(__('mcp.errors.not_found', ['type' => 'gig']));
        $call->target('gig', $gig);

        $plays = HistoryPlay::query()
            ->whereHas('session', fn ($sessions) => $sessions->where('gig_id', $gig->id)->counted())
            ->with(['session', 'song.artist', 'track.artist', 'track.canonicalTrack'])
            ->orderBy('played_at')
            ->orderBy('position')
            ->limit(500)
            ->get();

        return $this->result([
            'gig' => [
                'id' => $gig->id,
                'name' => $gig->name,
                'venue' => $gig->venue,
                'location' => $gig->location,
                'notes' => $gig->notes,
                'starts_at' => $gig->starts_at->toIso8601String(),
                'ends_at' => $gig->ends_at->toIso8601String(),
                'timezone' => $gig->timezone,
                // What the DJ's website shows
                'is_listed' => $gig->is_listed,
                'tags' => $gig->tags ?? [],
                'description' => $gig->description,
                'image_file_id' => $gig->image_file_id,
                'link_label' => $gig->link_label,
                'link_url' => $gig->link_url,
                'start_time_label' => $gig->start_time_label,
                'end_time_label' => $gig->end_time_label,
                'url' => route('admin.dj.gigs.edit', $gig),
                'setlists' => SongList::query()->setlists()->where('gig_id', $gig->id)->withCount('items')->orderBy('name')->get()
                    ->map(fn (SongList $setlist) => ['id' => $setlist->id, 'name' => $setlist->name, 'items_count' => (int) $setlist->getAttribute('items_count')])
                    ->values()->all(),
                'sessions' => $gig->historySessions()->with(['gig', 'library'])->withCount('plays')->orderBy('started_at')->get()
                    ->map(fn (HistorySession $session) => $this->sessionData($session))
                    ->values()->all(),
                'played' => $plays->map(fn (HistoryPlay $play) => (new PlayedTrackResource($play))->resolve())->values()->all(),
            ],
        ]);
    }
}
