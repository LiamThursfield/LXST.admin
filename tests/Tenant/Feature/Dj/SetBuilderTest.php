<?php

use App\Data\Dj\BuiltSet;
use App\Data\Dj\Mix;
use App\Data\Dj\MixingRules;
use App\Data\Dj\SetBrief;
use App\Enums\Dj\KeyRule;
use App\Enums\Dj\MusicalKey;
use App\Enums\Dj\TransitionRating;
use App\Models\Dj\CanonicalTrack;
use App\Services\Dj\Mixing\SetBuilder;
use App\Services\Dj\Mixing\TransitionRater;

/**
 * Songs with these BPMs and keys, by different artists and 200 seconds long, without saving them
 *
 * @param  list<array{0: float|null, 1: string|null, 2?: int, 3?: int}>  $songs  BPM, key, duration and artist ID
 * @return list<CanonicalTrack>
 */
function songsOf(array $songs): array
{
    return array_map(fn (array $song, int $index) => (new CanonicalTrack)->forceFill([
        'id' => $index + 1,
        'title' => 'Song '.($index + 1),
        'bpm' => $song[0],
        'key' => $song[1],
        'duration' => $song[2] ?? 200,
        'canonical_artist_id' => $song[3] ?? $index + 1,
    ]), $songs, array_keys($songs));
}

/**
 * The same made-up library every time
 *
 * @return list<CanonicalTrack>
 */
function libraryOf(int $count, int $fromBpm, int $toBpm, int $seed = 1): array
{
    mt_srand($seed);
    $keys = array_column(MusicalKey::cases(), 'value');

    return songsOf(array_map(fn () => [
        mt_rand($fromBpm * 10, $toBpm * 10) / 10,
        $keys[mt_rand(0, count($keys) - 1)],
        mt_rand(150, 420),
    ], range(1, $count)));
}

function buildSet(SetBrief $brief): BuiltSet
{
    return app(SetBuilder::class)->build($brief);
}

/**
 * @return list<int>
 */
function songIds(BuiltSet $set): array
{
    return array_map(fn (CanonicalTrack $song) => $song->id, $set->songs);
}

function ratedAs(BuiltSet $set, TransitionRating $rating): int
{
    return count(array_filter($set->mixes, fn (Mix $mix) => $mix->rating === $rating));
}

/**
 * The most good transitions any order of these songs has
 *
 * @param  list<CanonicalTrack>  $songs
 */
function mostGoodMixes(array $songs, MixingRules $rules, ?CanonicalTrack $last = null): int
{
    $most = 0;

    foreach ($songs as $index => $song) {
        $rest = $songs;
        unset($rest[$index]);
        $good = $last !== null && app(TransitionRater::class)->mix($last, $song, $rules)->rating === TransitionRating::Good ? 1 : 0;
        $most = max($most, $good + mostGoodMixes(array_values($rest), $rules, $song));
    }

    return $most;
}

test('a set fills its time with songs that mix well, with every must play once', function (int $minutes) {
    $songs = libraryOf(120, 116, 130);
    $set = buildSet(new SetBrief(new MixingRules, mustPlay: array_slice($songs, 0, 4), candidates: $songs, minutes: $minutes));

    expect(songIds($set))->toBe(array_values(array_unique(songIds($set))))
        ->and(array_diff([1, 2, 3, 4], songIds($set)))->toBe([])
        ->and($set->length())->toBeGreaterThan($minutes * 60 - 150)->toBeLessThan($minutes * 60 + 150)
        ->and(ratedAs($set, TransitionRating::Clash))->toBe(0)
        ->and(ratedAs($set, TransitionRating::Good))->toBeGreaterThanOrEqual((int) floor(count($set->mixes) * 0.9))
        ->and($set)->isShort->toBeFalse()->isLong->toBeFalse();
})->with([30, 60, 120]);

test('when every song is played, the order is as good as the best there is', function (int $seed) {
    $songs = libraryOf(7, 118, 128, $seed);
    $rules = new MixingRules;

    $set = buildSet(new SetBrief($rules, mustPlay: $songs, songs: 7));

    expect($set->songs)->toHaveCount(7)
        ->and(ratedAs($set, TransitionRating::Good))->toBe(mostGoodMixes($songs, $rules));
})->with(range(1, 6));

test('it starts and ends with the songs asked for, working up to a much faster one', function () {
    $songs = libraryOf(100, 98, 130);
    [$start, $end] = songsOf([[98, '8A'], [130, '8A']]);
    $start->id = 1001;
    $end->id = 1002;

    $set = buildSet(new SetBrief(new MixingRules(allow_half_time: false), candidates: $songs, start: $start, end: $end, songs: 20));

    expect($set->songs)->toHaveCount(20)
        ->and($set->songs[0]->id)->toBe(1001)
        ->and($set->songs[19]->id)->toBe(1002)
        ->and($set->isMustPlay($start))->toBeTrue()
        ->and(ratedAs($set, TransitionRating::Clash))->toBe(0);
});

test('must plays are spread through the set, rather than bunched at one end', function () {
    $songs = libraryOf(100, 120, 126);
    $set = buildSet(new SetBrief(new MixingRules, mustPlay: array_slice($songs, 0, 6), candidates: $songs, songs: 24));
    $places = array_keys(array_filter($set->songs, fn (CanonicalTrack $song) => $set->isMustPlay($song)));

    expect($places)->toHaveCount(6)
        ->and(count(array_filter($places, fn (int $place) => $place < 12)))->toBeGreaterThanOrEqual(2)->toBeLessThanOrEqual(4);
});

test('how much of each song is played decides how many fit', function (MixingRules $rules, int $count) {
    $songs = songsOf(array_fill(0, 40, [120, '8A']));

    expect(buildSet(new SetBrief($rules, candidates: $songs, minutes: 30))->songs)->toHaveCount($count);
})->with([
    'the usual 65%' => [new MixingRules, 14],
    'half of each' => [new MixingRules(play_percent: 50), 18],
    'end to end' => [new MixingRules(play_percent: 100), 9],
    'a minute each' => [new MixingRules(play_seconds: 60), 30],
]);

test('it says when the songs don\'t fill the set, or the must plays don\'t fit in it', function () {
    $songs = songsOf(array_fill(0, 6, [120, '8A']));

    expect(buildSet(new SetBrief(new MixingRules, candidates: $songs, songs: 10)))->songs->toHaveCount(6)->isShort->toBeTrue()->isLong->toBeFalse()
        ->and(buildSet(new SetBrief(new MixingRules, mustPlay: $songs, songs: 3)))->songs->toHaveCount(6)->isShort->toBeFalse()->isLong->toBeTrue()
        ->and(buildSet(new SetBrief(new MixingRules, songs: 3)))->songs->toBe([])->isShort->toBeTrue();
});

test('earlier candidates are picked when they mix just as well', function () {
    $songs = songsOf(array_fill(0, 40, [120, '8A']));

    expect(max(songIds(buildSet(new SetBrief(new MixingRules, candidates: $songs, songs: 10)))))->toBe(10);
});

test('the same artist isn\'t played twice in a row when it can be helped', function () {
    $songs = songsOf([[120, '8A', 200, 1], [120, '8A', 200, 1], [120, '8A', 200, 2], [120, '8A', 200, 2]]);
    $set = buildSet(new SetBrief(new MixingRules, mustPlay: $songs, songs: 4));
    $artists = array_map(fn (CanonicalTrack $song) => $song->canonical_artist_id, $set->songs);

    expect($artists[0])->not->toBe($artists[1])
        ->and($artists[1])->not->toBe($artists[2])
        ->and($artists[2])->not->toBe($artists[3]);
});

test('it goes by the mixing rules it\'s given', function () {
    $songs = libraryOf(150, 100, 130);
    $harmonic = buildSet(new SetBrief(new MixingRules(key_rule: KeyRule::Harmonic, key_required: true, max_bpm_change: 3, allow_half_time: false), candidates: $songs, songs: 20));

    expect(ratedAs($harmonic, TransitionRating::Good))->toBe(19)
        ->and(max(array_map(fn (Mix $mix) => abs((float) $mix->bpm_change), $harmonic->mixes)))->toBeLessThanOrEqual(3);
});

test('songs with no BPM or key are only used when they have to be', function () {
    $songs = [...songsOf([[null, null]]), ...array_slice(songsOf(array_fill(0, 12, [120, '8A'])), 1)];

    expect(songIds(buildSet(new SetBrief(new MixingRules, candidates: $songs, songs: 10))))->not->toContain(1)
        ->and(songIds(buildSet(new SetBrief(new MixingRules, mustPlay: [$songs[0]], candidates: $songs, songs: 10))))->toContain(1);
});
