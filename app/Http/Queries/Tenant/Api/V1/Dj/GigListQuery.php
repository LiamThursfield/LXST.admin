<?php

namespace App\Http\Queries\Tenant\Api\V1\Dj;

use App\Http\Requests\Tenant\Api\V1\Dj\GigListRequest;
use App\Models\Dj\Gig;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * The gigs listed on the website, filtered by their start and end times
 */
class GigListQuery
{
    /**
     * @return LengthAwarePaginator<int, Gig>
     */
    public function handle(GigListRequest $request): LengthAwarePaginator
    {
        $query = Gig::query()->where('is_listed', true)->with('image');

        foreach ($request->timeFilters() as $filter => $time) {
            [$column, $comparison] = match ($filter) {
                'starts_at_before' => ['starts_at', '<'],
                'starts_at_after' => ['starts_at', '>'],
                'ends_at_before' => ['ends_at', '<'],
                default => ['ends_at', '>'],
            };

            $query->where($column, $comparison, $time);
        }

        return $query
            ->orderBy($request->orderBy(), $request->direction())
            // Gigs at the same time stay in the same order from page to page
            ->orderBy('id', $request->direction())
            ->paginate($request->perPage(), page: $request->page());
    }
}
