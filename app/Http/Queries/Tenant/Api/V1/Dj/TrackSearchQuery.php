<?php

namespace App\Http\Queries\Tenant\Api\V1\Dj;

use App\Models\Dj\CanonicalTrack;
use App\Services\Dj\Search\SongSearch;
use Illuminate\Database\Eloquent\Collection;

/**
 * Library songs a visitor can request, matching a search on title or artist. Songs hidden from
 * requests, by hidden artists, or no longer in a shown library are left out (#142).
 */
class TrackSearchQuery
{
    public function __construct(protected SongSearch $songSearch) {}

    /**
     * @return Collection<int, CanonicalTrack>
     */
    public function handle(string $search): Collection
    {
        return $this->songSearch->search(
            CanonicalTrack::query()->requestable()->with('artist'),
            $search,
            (int) config('dj.api.search_limit'),
        );
    }
}
