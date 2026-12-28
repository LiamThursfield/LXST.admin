<?php

namespace App\Http\Controllers\Tenant\Admin\Dj;

use App\Data\Dj\GigRequestSettings;
use App\Data\Dj\SetBrief;
use App\Enums\Dj\KeyRule;
use App\Enums\Dj\RequestsMode;
use App\Enums\Dj\RequestStatus;
use App\Enums\Dj\SongPreference;
use App\Enums\Dj\TagMatch;
use App\Http\Controllers\Controller;
use App\Http\Queries\Tenant\Admin\Dj\RequestQueueQuery;
use App\Http\Requests\Tenant\Admin\Dj\RequestsModeUpdateRequest;
use App\Http\Requests\Tenant\Admin\Dj\RequestStatusUpdateRequest;
use App\Http\Resources\Tenant\Admin\Dj\RequestQueueItemResource;
use App\Http\Resources\Tenant\Admin\Dj\SongResource;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\Gig;
use App\Models\Dj\HistoryPlay;
use App\Models\Dj\SongListItem;
use App\Models\Settings\DjSettings;
use App\Services\Dj\CurrentGig;
use App\Services\Dj\Mixing\NextSongs;
use App\Services\Dj\NowPlaying\LiveSet;
use App\Services\Dj\SongFilterOptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The DJ's request queue during a gig, in the admin or full screen in the booth
 */
class RequestQueueController extends Controller
{
    public function __construct(
        protected CurrentGig $currentGig,
        protected RequestQueueQuery $query,
        protected DjSettings $settings,
    ) {}

    public function index(Request $request): Response
    {
        return $this->render('admin/dj/requests/Index', $request, $this->gig($request));
    }

    /**
     * Big text and buttons, without the sidebar, to leave open in the booth
     */
    public function booth(Request $request, LiveSet $set, SongFilterOptions $options): Response
    {
        $gig = $this->gig($request);

        // What's played and suggested are the library's songs, so they're only for those who can see it
        if ($gig === null || Gate::denies('viewAny', CanonicalTrack::class)) {
            return $this->render('admin/dj/requests/Booth', $request, $gig, ['playing' => null, 'plays' => null, 'suggestionOptions' => null]);
        }

        return $this->render('admin/dj/requests/Booth', $request, $gig, [
            'playing' => fn () => $this->playing($set, $gig),
            'plays' => fn () => $this->plays($set, $gig),
            // Only needed once: the page asks for everything else again every few seconds
            'suggestionOptions' => fn () => [
                'mixing_rules' => $set->mixingRules($gig),
                'key_rules' => KeyRule::asSelectItems(),
                'preferences' => SongPreference::asSelectItems(),
                'tag_matches' => TagMatch::asSelectItems(),
                'tag_categories' => $options->tags(),
                'quick_tags' => $options->mostUsedTags(),
                'playlist_libraries' => $options->playlists(),
                'max_artist_run' => SetBrief::ARTIST_RUN,
                'suggestions' => NextSongs::DEFAULT_COUNT,
                'suggestion_counts' => NextSongs::COUNTS,
            ],
        ]);
    }

    /**
     * The latest song reported, which might have finished
     *
     * @return array<string, mixed>|null
     */
    protected function playing(LiveSet $set, Gig $gig): ?array
    {
        $play = $set->latest($gig);

        return $play === null ? null : [
            ...$this->play($set, $play),
            'is_on_now' => $play->played_at?->addMinutes((int) config('dj.now_playing.current_minutes'))->isFuture() ?? false,
        ];
    }

    /**
     * Everything played at the gig, latest first. Plays added by hand without a time come last.
     *
     * @return list<array<string, mixed>>
     */
    protected function plays(LiveSet $set, Gig $gig): array
    {
        return array_values($set->plays($gig)->reverse()->map(fn (HistoryPlay $play) => $this->play($set, $play))->all());
    }

    /**
     * @return array<string, mixed>
     */
    protected function play(LiveSet $set, HistoryPlay $play): array
    {
        return [
            'play_id' => $play->id,
            ...SongResource::inSet($set->song($play)),
            'played_at' => $play->played_at?->toIso8601String(),
        ];
    }

    /**
     * Accepting, declining or marking played; pending again undoes any of them
     */
    public function updateStatus(RequestStatusUpdateRequest $request, SongListItem $item): RedirectResponse
    {
        $status = $request->status();

        // The DJ API's cached request lists refresh with any DJ admin change (content.changed:dj)
        $item->update([
            'status' => $status,
            'played_at' => $status === RequestStatus::Played ? now() : null,
        ]);

        return redirect()->back();
    }

    /**
     * Opens or closes the gig's requests, overriding DJ settings, or follows them again
     */
    public function updateMode(RequestsModeUpdateRequest $request, Gig $gig): RedirectResponse
    {
        $gig->update([
            'request_settings' => GigRequestSettings::from([
                ...($gig->request_settings?->toArray() ?? []),
                'requests_mode' => $request->mode(),
            ]),
        ]);

        return redirect()->back()->with('success', __($gig->requestsOpenAt(now()) ? 'dj.queue.flash.opened' : 'dj.queue.flash.closed'));
    }

    /**
     * The gig asked for, or the current one
     */
    protected function gig(Request $request): ?Gig
    {
        Gate::authorize('viewRequests', SongListItem::class);

        $validated = $request->validate(['gig' => ['nullable', 'integer']]);

        return isset($validated['gig'])
            ? Gig::query()->whereKey((int) $validated['gig'])->firstOrFail()
            : $this->currentGig->resolve();
    }

    /**
     * @param  array<string, mixed>  $props  Only for this page
     */
    protected function render(string $component, Request $request, ?Gig $gig, array $props = []): Response
    {
        $settings = $this->settings;
        $queue = $gig === null ? null : $this->query->handle($gig);

        return Inertia::render($component, [
            'gig' => $gig === null ? null : [
                'id' => $gig->id,
                'name' => $gig->name,
                'timezone' => $gig->timezone,
                'starts_at' => $gig->starts_at->toIso8601String(),
                'ends_at' => $gig->ends_at->toIso8601String(),
                'requests_open' => $gig->requestsOpenAt(now()),
                // The gig's own override: open, closed, or null to follow DJ settings
                'requests_mode' => $gig->request_settings?->requests_mode?->value,
                // What "back to default" means, from DJ settings
                'default_requests_mode' => $settings->requests_mode->label(),
                'edit_url' => route('admin.dj.gigs.edit', $gig),
            ],
            'requests' => $queue === null ? null : collect($queue['items'])->map(
                fn ($items) => $items->map(fn (SongListItem $item) => (new RequestQueueItemResource($item, $queue['setlistTypes'][$item->id] ?? []))->resolve($request))->all()
            ),
            'gigs' => Gig::selectItems(),
            'modes' => [RequestsMode::Open->toSelectItem(), RequestsMode::Closed->toSelectItem()],
            ...$props,
        ]);
    }
}
