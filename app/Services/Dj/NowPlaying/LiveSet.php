<?php

namespace App\Services\Dj\NowPlaying;

use App\Data\Dj\MixingRules;
use App\Enums\Dj\RequestStatus;
use App\Enums\Dj\SetlistSongType;
use App\Models\Dj\CanonicalArtist;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\Gig;
use App\Models\Dj\HistoryPlay;
use App\Models\Dj\SongList;
use App\Models\Dj\SongListItem;
use App\Services\Dj\Mixing\SongPicker;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * What a gig has played so far and what it was planned to play, for suggesting what's next
 */
class LiveSet
{
    public function __construct(protected SongPicker $picker) {}

    /**
     * The song playing, or the last one that was
     */
    public function latest(Gig $gig): ?HistoryPlay
    {
        return $this->query($gig)->whereNotNull('played_at')->latest('played_at')->latest('id')->first();
    }

    /**
     * Everything played, ending with the latest. Plays added by hand without a time come first.
     *
     * @return Collection<int, HistoryPlay>
     */
    public function plays(Gig $gig): Collection
    {
        return $this->query($gig)->orderBy('played_at')->orderBy('id')->get();
    }

    /**
     * The song played, or an unsaved one with what's known about it when it isn't one of the DJ's
     * songs: from its library track, or else as it was reported
     */
    public function song(HistoryPlay $play): CanonicalTrack
    {
        return $play->playedSong() ?? new CanonicalTrack([
            'title' => $play->displayTitle(),
            'bpm' => $play->track->bpm ?? $play->bpm,
            'key' => $play->track->key ?? $play->key,
        ])->setRelation('artist', new CanonicalArtist(['name' => $play->displayArtist()]));
    }

    /**
     * The gig's setlists, with their songs
     *
     * @return Collection<int, SongList>
     */
    public function setlists(Gig $gig): Collection
    {
        return SongList::query()->setlists()->where('gig_id', $gig->id)->with('items')->orderBy('id')->get();
    }

    /**
     * How the gig's songs should mix: as its first setlist with rules of its own says, or the defaults
     */
    public function mixingRules(Gig $gig): MixingRules
    {
        return SongList::query()->setlists()->where('gig_id', $gig->id)->whereNotNull('mixing_rules')->orderBy('id')->first()?->mixingRules()
            ?? new MixingRules;
    }

    /**
     * The songs on the setlists to play or maybe play, each with which of those it is. One that's both
     * is a must play.
     *
     * @param  Collection<int, SongList>  $setlists
     * @return array<int, SetlistSongType> By song ID
     */
    public function planned(Collection $setlists): array
    {
        $types = [];

        foreach ([SetlistSongType::Maybe, SetlistSongType::MustPlay] as $type) {
            foreach ($setlists as $setlist) {
                foreach ($this->picker->plannedAs($setlist, $type) as $songId) {
                    $types[$songId] = $type;
                }
            }
        }

        return $types;
    }

    /**
     * @param  Collection<int, SongList>  $setlists
     * @return list<int>
     */
    public function doNotPlays(Collection $setlists): array
    {
        return array_values($setlists->flatMap(fn (SongList $setlist) => $this->picker->doNotPlays($setlist))->unique()->all());
    }

    /**
     * The songs asked for that haven't been played or declined
     *
     * @return list<int>
     */
    public function openRequests(Gig $gig): array
    {
        return $this->requested($gig, RequestStatus::open());
    }

    /**
     * The songs marked as played in the request queue, which now playing might not have reported
     *
     * @return list<int>
     */
    public function playedRequests(Gig $gig): array
    {
        return $this->requested($gig, [RequestStatus::Played]);
    }

    /**
     * @param  array<int, RequestStatus>  $statuses
     * @return list<int>
     */
    protected function requested(Gig $gig, array $statuses): array
    {
        return array_values(SongListItem::query()
            ->whereIn('song_list_id', $gig->requestsList()->select('id'))
            ->whereIn('status', $statuses)
            ->whereNotNull('canonical_track_id')
            ->pluck('canonical_track_id')
            ->map(intval(...))
            ->unique()
            ->all());
    }

    /**
     * @return Builder<HistoryPlay>
     */
    protected function query(Gig $gig): Builder
    {
        return HistoryPlay::query()
            ->counted()
            ->whereHas('session', fn (Builder $sessions) => $sessions->where('gig_id', $gig->id))
            ->with(['song.artist', 'track.artist', 'track.canonicalTrack.artist']);
    }
}
