<?php

namespace App\Http\Queries\Tenant\Admin\Dj;

use App\Enums\Dj\RequestStatus;
use App\Models\Dj\Gig;
use App\Models\Dj\HistoryPlay;
use App\Models\Dj\HistorySession;
use App\Models\Dj\SongList;
use App\Models\Dj\SongListItem;
use App\Models\User;
use App\Services\Dj\CurrentGig;
use App\Services\Dj\NowPlaying\LiveSet;
use Carbon\CarbonImmutable;

/**
 * The DJ dashboard's top card, for whichever comes first: a gig on now, one starting within a day,
 * one that's just finished, the next one, or nothing booked. Links and numbers the user can't see
 * are null.
 */
class DashboardTopCardQuery
{
    /** A gig starting within this many hours comes before one that's just finished */
    protected const int SOON_HOURS = 24;

    /** How long after a gig ends it counts as just finished */
    protected const int FINISHED_HOURS = 48;

    public function __construct(
        protected CurrentGig $currentGig,
        protected LiveSet $liveSet,
        protected GigStatsQuery $stats,
    ) {}

    /**
     * @return array<string, mixed> With `state`: live, upcoming, finished or nothing
     */
    public function handle(User $user): array
    {
        $now = CarbonImmutable::now();
        $current = $this->currentGig->resolve($now);

        if ($current !== null && $this->currentGig->isLive($current, $now)) {
            return $this->live($current, $user);
        }

        if ($current !== null && $current->starts_at->lessThanOrEqualTo($now->addHours(self::SOON_HOURS))) {
            return $this->upcoming($current, $user, $now);
        }

        $last = Gig::query()->where('ends_at', '<=', $now)->where('is_pinned', false)->latest('ends_at')->first();

        if ($last !== null && $last->ends_at->greaterThanOrEqualTo($now->subHours(self::FINISHED_HOURS))) {
            return $this->finished($last, $user);
        }

        return $current !== null ? $this->upcoming($current, $user, $now) : $this->nothing($last, $user);
    }

    /**
     * @return array<string, mixed>
     */
    protected function live(Gig $gig, User $user): array
    {
        $played = null;

        if ($user->can('viewStats', $gig)) {
            $plays = $this->liveSet->plays($gig);
            $latest = $plays->last(fn (HistoryPlay $play) => $play->played_at !== null);
            $played = [
                'count' => $plays->count(),
                'latest' => $latest === null ? null : ['title' => $latest->displayTitle(), 'artist' => $latest->displayArtist()],
            ];
        }

        $handlesRequests = $user->can('viewRequests', SongListItem::class);

        return [
            'state' => 'live',
            'gig' => $this->gig($gig),
            'played' => $played,
            'pending_requests' => $handlesRequests
                ? SongListItem::query()->whereIn('song_list_id', $gig->requestsList()->select('id'))->where('status', RequestStatus::Pending)->count()
                : null,
            'booth_url' => $handlesRequests ? route('admin.dj.requests.booth', ['gig' => $gig->id]) : null,
            'stats_url' => $this->statsUrl($gig, $user),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function upcoming(Gig $gig, User $user, CarbonImmutable $now): array
    {
        $venue = DashboardSetsQuery::venueKey($gig->venue);
        // Venues are compared here, as GigStatsQuery's gigs are, rather than by the database's rules
        $lastThere = $venue === null ? null : Gig::query()
            ->where('ends_at', '<=', $now)
            ->whereNotNull('venue')
            ->latest('starts_at')
            ->get()
            ->first(fn (Gig $other) => DashboardSetsQuery::venueKey($other->venue) === $venue);

        return [
            'state' => 'upcoming',
            'gig' => $this->gig($gig),
            'requests_open' => $gig->requestsOpenAt($now),
            'setlists' => SongList::query()->setlists()->where('gig_id', $gig->id)->withCount('items')->orderBy('name')->get()
                ->map(fn (SongList $setlist) => [
                    'name' => $setlist->name,
                    'songs' => $setlist->items_count,
                    'url' => route('admin.dj.setlists.show', $setlist),
                ])
                ->all(),
            'last_there' => $lastThere === null ? null : [
                'starts_at' => $lastThere->starts_at->toIso8601String(),
                'timezone' => $lastThere->timezone,
                'url' => $this->statsUrl($lastThere, $user) ?? $this->editUrl($lastThere, $user),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function finished(Gig $gig, User $user): array
    {
        $linked = $gig->historySessions()->exists();
        $recap = null;

        if ($linked && $user->can('viewStats', $gig)) {
            $plays = $this->stats->handle($gig)['plays'];
            $recap = ['tracks' => $plays['count'], 'minutes' => $plays['minutes']];
        }

        return [
            'state' => 'finished',
            'gig' => $this->gig($gig),
            'linked' => $linked,
            'recap' => $recap,
            'history_url' => ! $linked && $user->can('viewAny', HistorySession::class) ? route('admin.dj.history.index') : null,
            'stats_url' => $linked ? $this->statsUrl($gig, $user) : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function nothing(?Gig $last, User $user): array
    {
        return [
            'state' => 'nothing',
            'create_url' => $user->can('create', Gig::class) ? route('admin.dj.gigs.create') : null,
            'last' => $last === null ? null : $this->gig($last),
        ];
    }

    /**
     * @return array{name: string, venue: string|null, location: string|null, timezone: string, starts_at: string}
     */
    protected function gig(Gig $gig): array
    {
        return [
            'name' => $gig->name,
            'venue' => $gig->venue,
            'location' => $gig->location,
            'timezone' => $gig->timezone,
            'starts_at' => $gig->starts_at->toIso8601String(),
        ];
    }

    protected function statsUrl(Gig $gig, User $user): ?string
    {
        return $user->can('viewStats', $gig) ? route('admin.dj.gigs.stats', $gig) : null;
    }

    protected function editUrl(Gig $gig, User $user): ?string
    {
        return $user->can('update', $gig) ? route('admin.dj.gigs.edit', $gig) : null;
    }
}
