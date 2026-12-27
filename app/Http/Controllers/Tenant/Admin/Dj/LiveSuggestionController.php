<?php

namespace App\Http\Controllers\Tenant\Admin\Dj;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\Admin\Dj\LiveSuggestionRequest;
use App\Http\Resources\Tenant\Admin\Dj\SongResource;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\Gig;
use App\Models\Dj\HistoryPlay;
use App\Services\Dj\Mixing\NextSongs;
use App\Services\Dj\Mixing\SongPicker;
use App\Services\Dj\Mixing\TransitionRater;
use App\Services\Dj\NowPlaying\LiveSet;
use Illuminate\Http\JsonResponse;

/**
 * Suggests what to play next during a gig, from what's playing now. Songs on its setlists and those
 * asked for come first when they mix well.
 */
class LiveSuggestionController extends Controller
{
    public function __invoke(LiveSuggestionRequest $request, Gig $gig, LiveSet $set, SongPicker $picker, TransitionRater $rater, NextSongs $nextSongs): JsonResponse
    {
        $rules = $request->mixingRules();
        $plays = $set->plays($gig);
        $played = array_values($plays->map(fn (HistoryPlay $play) => $set->song($play))->all());
        $setlists = $set->setlists($gig);
        $planned = $set->planned($setlists);

        $chosen = $request->afterSongId() === null ? null : $picker->songs([$request->afterSongId()])[0] ?? null;
        $before = $chosen === null ? $this->upToLastKnown($played, fn (CanonicalTrack $song) => $rater->isKnown($song, $rules)) : [...$played, $chosen];

        $suggested = $nextSongs->suggest(
            played: $before,
            pool: $request->pool($picker, [
                ...array_map(fn (CanonicalTrack $song) => $song->id, array_values(array_filter($played, fn (CanonicalTrack $song) => $song->exists))),
                ...$set->playedRequests($gig),
                ...$set->doNotPlays($setlists),
            ]),
            rules: $rules,
            maxArtistRun: $request->maxArtistRun(),
            count: (int) $request->validated('suggestions'),
            seenIds: $request->seenIds(),
            wantedIds: [...array_keys($planned), ...$set->openRequests($gig)],
        );

        return response()->json([
            // What was playing when these were suggested
            'play_id' => $plays->last(fn (HistoryPlay $play) => $play->played_at !== null)?->id,
            // The song they follow, which is an earlier one when too little is known about the one playing
            'after' => $before === [] ? null : SongResource::inSet($before[count($before) - 1]),
            'is_after_latest' => $chosen === null && count($before) === count($played),
            'suggestions' => array_map(fn (array $song) => [
                ...$song,
                'setlist_type' => ($planned[$song['id']] ?? null)?->value,
            ], SongResource::suggestions($suggested)),
            'mixing_count' => $suggested->mixingCount,
        ]);
    }

    /**
     * @param  list<CanonicalTrack>  $played
     * @param  callable(CanonicalTrack): bool  $isKnown
     * @return list<CanonicalTrack>
     */
    protected function upToLastKnown(array $played, callable $isKnown): array
    {
        while ($played !== [] && ! $isKnown($played[count($played) - 1])) {
            array_pop($played);
        }

        return $played;
    }
}
