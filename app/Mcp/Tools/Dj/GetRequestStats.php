<?php

namespace App\Mcp\Tools\Dj;

use App\Enums\Dj\RequestStatus;
use App\Enums\Dj\SongListKind;
use App\Mcp\Support\ToolCall;
use App\Mcp\Tools\Dj\Concerns\IsRequestTool;
use App\Mcp\Tools\McpTool;
use App\Models\Dj\Gig;
use App\Models\Dj\SongList;
use App\Models\Dj\SongListItem;
use App\Models\Settings\DjSettings;
use App\Models\User;
use App\Services\Dj\Requests\SongKeys;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Collection;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class GetRequestStats extends McpTool
{
    use IsRequestTool;

    protected string $name = 'get_request_stats';

    protected string $description = 'Song requests across every gig starting between two days: the most requested songs, requested songs not in the library (a shopping list), and the most declined (maybe worth hiding from request search). The same song is counted once across gigs. For one gig, use list_gig_requests.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'from' => $schema->string()->format('date')->required()->description('The first day (Y-m-d, in the DJ\'s timezone)'),
            'to' => $schema->string()->format('date')->required()->description('The last day'),
            'limit' => $schema->integer()->min(1)->max(50)->default(20)->description('Songs in each list'),
        ];
    }

    protected function run(Request $request, User $user, ToolCall $call): Response|ResponseFactory
    {
        $validated = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $limit = (int) ($validated['limit'] ?? 20);
        $timezone = app(DjSettings::class)->default_timezone;
        $appTimezone = config('app.timezone');

        $gigs = Gig::query()->whereBetween('starts_at', [
            CarbonImmutable::parse($validated['from'], $timezone)->startOfDay()->setTimezone($appTimezone),
            CarbonImmutable::parse($validated['to'], $timezone)->endOfDay()->setTimezone($appTimezone),
        ]);

        $requests = SongListItem::query()
            ->whereIn('song_list_id', SongList::query()->where('kind', SongListKind::Requests)->whereIn('gig_id', $gigs->clone()->select('id'))->select('id'))
            ->whereNotNull('status')
            ->with(['song.artist', 'songList'])
            ->withCount('votes')
            // Oldest first, so the first request's spelling names each song, whatever order the database returns
            ->orderBy('id')
            ->get();

        $songs = $this->bySong($requests);

        return $this->result([
            'gigs' => $gigs->count(),
            'received' => $requests->count(),
            'votes' => (int) $requests->sum('votes_count'),
            'statuses' => collect(RequestStatus::cases())->mapWithKeys(fn (RequestStatus $status) => [$status->value => $requests->where('status', $status)->count()])->all(),
            'most_requested' => $songs->sortBy([['requests', 'desc'], ['votes', 'desc']])->take($limit)->values()->all(),
            'not_in_library' => $songs->where('in_library', false)->sortBy([['requests', 'desc'], ['votes', 'desc']])->take($limit)->values()->all(),
            'most_declined' => $songs->where('declined', '>', 0)->sortBy([['declined', 'desc'], ['requests', 'desc']])->take($limit)->values()->all(),
        ]);
    }

    /**
     * Requests grouped as the same song (see SongKeys)
     *
     * @param  Collection<int, SongListItem>  $requests
     * @return \Illuminate\Support\Collection<string, array{title: string, artist: string|null, song_id: int|null, in_library: bool, requests: int, votes: int, gigs: int, played: int, declined: int}>
     */
    protected function bySong(Collection $requests): \Illuminate\Support\Collection
    {
        $keys = app(SongKeys::class);

        return $requests->toBase()
            ->groupBy(fn (SongListItem $item) => $keys->forItem($item))
            ->map(function (\Illuminate\Support\Collection $items): array {
                /** @var SongListItem $first */
                $first = $items->first();

                return [
                    'title' => $first->title(),
                    'artist' => $first->artist(),
                    'song_id' => $first->canonical_track_id,
                    'in_library' => $first->canonical_track_id !== null,
                    'requests' => $items->count(),
                    'votes' => (int) $items->sum('votes_count'),
                    'gigs' => $items->pluck('songList.gig_id')->unique()->count(),
                    'played' => $items->where('status', RequestStatus::Played)->count(),
                    'declined' => $items->where('status', RequestStatus::Declined)->count(),
                ];
            });
    }
}
