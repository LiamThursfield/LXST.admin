<?php

namespace App\Services\Dj\Mixing;

use App\Data\Dj\Mix;
use App\Data\Dj\MixingRules;
use App\Data\Dj\NextSongSuggestions;
use App\Data\Dj\SongPool;
use App\Enums\Dj\TransitionRating;
use App\Models\Dj\CanonicalTrack;
use App\Services\Dj\Matching\ArtistCredits;

/**
 * Suggests what to play next, from the songs that mix well with the last one. It only needs the songs
 * played so far, so it works for a set being built, a setlist or a live set.
 */
class NextSongs
{
    /** How many songs are suggested at a time, unless the DJ says otherwise */
    public const int DEFAULT_COUNT = 5;

    /** @var list<int> */
    public const array COUNTS = [3, 5, 10, 15];

    /**
     * How far luck can move a song up or down, as a share of the songs that mix as well. The rest is by
     * which songs are favoured, so those come up more often without always being the same ones.
     */
    protected const float LUCK = 0.5;

    public function __construct(protected SongPicker $picker, protected TransitionRater $rater, protected ArtistCredits $credits) {}

    /**
     * @param  list<CanonicalTrack>  $played  In order, ending with the one to mix out of. Never suggested again. Songs that aren't in the library are models that aren't saved.
     * @param  int|null  $maxArtistRun  The most songs in a row by the same artist, or null for no limit
     * @param  list<int>  $seenIds  Songs already suggested, oldest first. They only come back once the others that mix as well run out.
     * @param  list<int>  $wantedIds  Songs to suggest before any others, e.g. those asked for, as long as they mix well
     */
    public function suggest(array $played, SongPool $pool, MixingRules $rules, ?int $maxArtistRun, int $count, array $seenIds = [], array $wantedIds = []): NextSongSuggestions
    {
        $last = $played === [] ? null : $played[count($played) - 1];
        $mixes = $this->rater->mixes($played, $rules);
        $shift = $mixes === [] ? 0 : $mixes[count($mixes) - 1]->key_shift;
        $playedIds = array_map(fn (CanonicalTrack $song) => $song->id, array_filter($played, fn (CanonicalTrack $song) => $song->exists));
        $candidates = $this->picker->songs(array_values(array_diff($this->picker->songIds($pool), $playedIds)));
        $candidates = $this->withinArtistRun($candidates, $played, $maxArtistRun);

        /** @var array<string, list<array{CanonicalTrack, Mix|null}>> $byRating */
        $byRating = [];

        foreach ($candidates as $song) {
            $mix = $last === null ? null : $this->rater->mix($last, $song, $rules, $shift);
            $byRating[($mix === null ? $this->ratingFirst($song, $rules) : $mix->rating)->value][] = [$song, $mix];
        }

        $first = [];
        $rest = [];
        $newlyWanted = array_flip(array_diff($wantedIds, $seenIds));

        // A clash is only ever for when there's nothing else
        foreach ([TransitionRating::Good, TransitionRating::Ok, TransitionRating::Unknown, TransitionRating::Clash] as $rating) {
            $mixesWell = $rating === TransitionRating::Good || $rating === TransitionRating::Ok;

            foreach ($this->mixedUp($byRating[$rating->value] ?? [], $seenIds) as $option) {
                if ($mixesWell && isset($newlyWanted[$option[0]->id])) {
                    $first[] = $option;
                } else {
                    $rest[] = $option;
                }
            }
        }

        $suggestions = array_slice([...$first, ...$rest], 0, $count);

        return new NextSongSuggestions(
            songs: array_column($suggestions, 0),
            mixes: array_column($suggestions, 1),
            mixingCount: count($byRating[TransitionRating::Good->value] ?? []) + count($byRating[TransitionRating::Ok->value] ?? []),
        );
    }

    /**
     * Leaves out songs by an artist who's had as many in a row as they can
     *
     * @param  list<CanonicalTrack>  $songs
     * @param  list<CanonicalTrack>  $played
     * @return list<CanonicalTrack>
     */
    protected function withinArtistRun(array $songs, array $played, ?int $maxArtistRun): array
    {
        if ($maxArtistRun === null || count($played) < $maxArtistRun) {
            return $songs;
        }

        $names = array_map(
            fn (CanonicalTrack $song) => $this->credits->names($song->artist?->name),
            array_slice($played, -$maxArtistRun),
        );
        $resting = count($names) === 1 ? $names[0] : array_values(array_intersect(...$names));

        if ($resting === []) {
            return $songs;
        }

        return array_values(array_filter(
            $songs,
            fn (CanonicalTrack $song) => array_intersect($this->credits->names($song->artist?->name), $resting) === [],
        ));
    }

    /**
     * A song that hasn't been analysed is a poor one to start with, as nothing is known to mix with it
     */
    protected function ratingFirst(CanonicalTrack $song, MixingRules $rules): TransitionRating
    {
        return $this->rater->isKnown($song, $rules) ? TransitionRating::Good : TransitionRating::Unknown;
    }

    /**
     * Songs that mix as well as each other: those not seen yet first, leaning towards the favoured ones
     *
     * @param  list<array{CanonicalTrack, Mix|null}>  $options  Those to favour first
     * @param  list<int>  $seenIds
     * @return list<array{CanonicalTrack, Mix|null}>
     */
    protected function mixedUp(array $options, array $seenIds): array
    {
        $seen = array_flip($seenIds);
        $order = [];

        foreach ($options as $place => [$song]) {
            $order[$place] = [
                isset($seen[$song->id]) ? $seen[$song->id] + 1 : 0,
                $place / count($options) + self::LUCK * mt_rand() / mt_getrandmax(),
            ];
        }

        asort($order);

        return array_map(fn (int $place) => $options[$place], array_keys($order));
    }
}
