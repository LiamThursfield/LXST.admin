<?php

namespace App\Services\Dj;

use App\Models\Dj\HistoryPlay;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * How often songs have been played, and when they last were, from the play history recorded here
 * rather than Rekordbox's own counts
 */
class SongPlays
{
    /** A play's song: the one it was recorded as, or its library track's */
    protected const string SONG_ID = 'coalesce(dj_history_plays.canonical_track_id, dj_library_tracks.canonical_track_id)';

    /**
     * How many times each song has been played
     *
     * @return array<int, int> By song ID. Songs never played are left out.
     */
    public function counts(): array
    {
        return $this->query()
            ->selectRaw(self::SONG_ID.' as song_id, count(*) as plays')
            ->pluck('plays', 'song_id')
            ->map(intval(...))
            ->all();
    }

    /**
     * When each song was last played (UTC). Null when none of its plays have a time.
     *
     * @return array<int, string|null> By song ID. Songs never played are left out.
     */
    public function lastPlayed(): array
    {
        return $this->query()
            ->selectRaw(self::SONG_ID.' as song_id, max(dj_history_plays.played_at) as last_played_at')
            ->pluck('last_played_at', 'song_id')
            ->all();
    }

    protected function query(): Builder
    {
        return HistoryPlay::query()
            ->counted()
            ->leftJoin('dj_library_tracks', 'dj_library_tracks.id', '=', 'dj_history_plays.library_track_id')
            ->toBase()
            ->whereNotNull(DB::raw(self::SONG_ID))
            ->groupBy(DB::raw(self::SONG_ID));
    }
}
