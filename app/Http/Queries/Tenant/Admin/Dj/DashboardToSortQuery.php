<?php

namespace App\Http\Queries\Tenant\Admin\Dj;

use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\Gig;
use App\Services\Dj\HistoryLinker;
use App\Services\Dj\Tags\SongTagLookup;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The DJ dashboard's jobs to do, and how far song tagging has got. Match suggestions aren't
 * counted, as finding them compares every song.
 */
class DashboardToSortQuery
{
    /** The most possible gigs counted in the history: more shows as "20+" */
    protected const int SUGGESTED_GIGS = 20;

    public function __construct(protected HistoryLinker $linker) {}

    /**
     * @return list<array{key: string, count: int, capped: bool, url: string}> Only what has something to do
     */
    public function handle(): array
    {
        $withoutHistory = Gig::query()
            ->where('ends_at', '<=', CarbonImmutable::now())
            ->where('is_pinned', false)
            ->whereDoesntHave('historySessions')
            ->pluck('id');
        $suggested = $this->linker->suggestedGigs(self::SUGGESTED_GIGS + 1)->count();

        return array_values(array_filter([
            [
                'key' => 'without_history',
                'count' => $withoutHistory->count(),
                'capped' => false,
                // One goes straight to it; more to the past gigs
                'url' => $withoutHistory->count() === 1
                    ? route('admin.dj.gigs.edit', $withoutHistory->first())
                    : route('admin.dj.gigs.index', ['filter' => ['when' => 'past']]),
            ],
            [
                'key' => 'unlinked',
                'count' => min($suggested, self::SUGGESTED_GIGS),
                'capped' => $suggested > self::SUGGESTED_GIGS,
                'url' => route('admin.dj.history.index'),
            ],
        ], fn (array $row) => $row['count'] > 0));
    }

    /**
     * Songs in a library with a tag in every category expected of them. Null with nothing to tag.
     *
     * @return array{tagged: int, total: int, url: string}|null
     */
    public function tagging(): ?array
    {
        $categories = (new SongTagLookup)->categoriesToTag();
        $songs = CanonicalTrack::query()->whereHas('libraryTracks', fn (Builder $tracks) => $tracks->present());
        $total = (clone $songs)->count();

        if ($total === 0 || $categories === []) {
            return null;
        }

        return [
            'tagged' => $total - $songs->missingTagsIn($categories)->count(),
            'total' => $total,
            'url' => route('admin.dj.songs.index'),
        ];
    }
}
