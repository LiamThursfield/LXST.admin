<?php

use App\Data\Dj\Mix;
use App\Data\Dj\MixingRules;
use App\Enums\Dj\KeyRule;
use App\Enums\Dj\MusicalKey;
use App\Models\Dj\CanonicalArtist;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\LibraryTrack;
use App\Services\Dj\Mixing\Shortlist;
use App\Services\Dj\Mixing\TransitionRater;
use App\Services\Dj\SongExporter;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

/**
 * The build-setlist skill's script (.agents/skills/build-setlist) works on its own, away from the app,
 * so it has its own copy of how mixes are rated. These keep the two the same.
 */
beforeEach(function () {
    $this->library = tempnam(sys_get_temp_dir(), 'songs-');
});

afterEach(function () {
    File::delete($this->library);
});

/**
 * @param  list<string|int>  $arguments
 */
function runSetlistScript(string $library, array $arguments): string
{
    file_put_contents($library, json_encode(app(SongExporter::class)->export(CanonicalTrack::query()), JSON_THROW_ON_ERROR));

    return Process::run(['python3', base_path('.agents/skills/build-setlist/scripts/setlist.py'), $library, ...array_map(strval(...), $arguments)])
        ->throw()
        ->output();
}

test('the script rates mixes and lengths as the app does', function (MixingRules $rules, array $arguments) {
    // The same made-up songs every time, some with no BPM, key or length
    mt_srand(328);
    $keys = array_column(MusicalKey::cases(), 'value');
    $songs = CanonicalTrack::factory()->count(150)->sequence(fn () => [
        'bpm' => mt_rand(0, 14) === 0 ? 0 : [70, 100, 120, 140][mt_rand(0, 3)] + mt_rand(0, 800) / 100,
        'key' => mt_rand(0, 14) === 0 ? null : $keys[mt_rand(0, 23)],
        'duration' => mt_rand(0, 14) === 0 ? null : mt_rand(90, 420),
    ])->create();
    $songs->each(fn (CanonicalTrack $song) => LibraryTrack::factory()->create(['canonical_track_id' => $song->id]));
    $songs = $songs->fresh()->all();

    $checked = json_decode(runSetlistScript($this->library, ['check', ...array_column($songs, 'id'), '--json', ...$arguments]), true, flags: JSON_THROW_ON_ERROR);

    $rater = app(TransitionRater::class);
    $expected = [];
    $shift = 0;

    foreach (array_slice($songs, 1) as $index => $song) {
        $expected[] = $mix = $rater->mix($songs[$index], $song, $rules, $shift);
        $shift = $mix->key_shift;
    }

    $withoutChange = fn (array $mix) => array_diff_key($mix, ['bpm_change' => true]);
    expect(array_map($withoutChange, $checked['mixes']))
        ->toEqual(array_map(fn (Mix $mix) => $withoutChange($mix->toArray()), $expected))
        ->and($checked['length'])->toBe(array_sum(array_map(fn (CanonicalTrack $song) => $rules->playTime($song->duration), $songs)));

    foreach ($expected as $index => $mix) {
        expect($checked['mixes'][$index]['bpm_change'])->toEqualWithDelta($mix->bpm_change, 0.001);
    }
})->with([
    'the defaults' => [new MixingRules, []],
    'harmonic, with keys required' => [new MixingRules(key_rule: KeyRule::Harmonic, key_required: true), ['--key-rule', 'harmonic', '--key-required']],
    'shifting keys' => [new MixingRules(key_rule: KeyRule::Harmonic, key_shift: 2), ['--key-rule', 'harmonic', '--key-shift', '2']],
    'no keys or half time, and the same time each' => [
        new MixingRules(key_rule: KeyRule::Off, max_bpm_change: 3.5, allow_half_time: false, play_seconds: 120),
        ['--key-rule', 'off', '--max-bpm-change', '3.5', '--no-half-time', '--play-seconds', '120'],
    ],
]);

test('the setlist it writes out is read back by the builder, with the copies chosen', function () {
    $halo = CanonicalTrack::factory()->for(CanonicalArtist::factory()->create(['name' => 'Beyoncé']), 'artist')->create(['title' => 'Halo']);
    $crush = CanonicalTrack::factory()->create(['title' => '#1 Crush | Live']);
    LibraryTrack::factory()->create(['canonical_track_id' => $crush->id]);
    [, $intro] = LibraryTrack::factory()->count(2)->sequence(
        ['title' => 'Halo', 'location' => '/Music/halo.mp3'],
        ['title' => 'Halo (Intro)', 'location' => '/Music/halo-intro.mp3'],
    )->create(['canonical_track_id' => $halo->id, 'service' => null])->all();

    $reply = app(Shortlist::class)->read(runSetlistScript($this->library, ['check', "{$halo->id}/{$intro->id}", $crush->id]));

    expect($reply->songIds)->toBe([$halo->id, $crush->id])
        ->and($reply->copies)->toBe([$halo->id => $intro->id])
        ->and($reply->unread)->toBe([]);
});

test('it finds songs that fit, and suggests those that mix well ahead of those that clash', function () {
    $artist = CanonicalArtist::factory()->create(['name' => 'J. Cole, Miguel']);
    [$last, $clash, $good, $hidden] = CanonicalTrack::factory()->count(4)->sequence(
        ['title' => 'Last', 'bpm' => 120, 'key' => '8A'],
        ['title' => 'Clash', 'bpm' => 150, 'key' => '8A'],
        ['title' => 'Good', 'bpm' => 121, 'key' => '9A', 'canonical_artist_id' => $artist->id],
        ['title' => 'Hidden', 'bpm' => 120, 'key' => '8A', 'hidden_from_requests_at' => now()],
    )->create()->all();

    foreach ([$last, $clash, $good, $hidden] as $song) {
        LibraryTrack::factory()->create(['canonical_track_id' => $song->id]);
    }

    preg_match_all('/^#(\d+)/m', runSetlistScript($this->library, ['next', '--after', $last->id]), $next);
    preg_match_all('/^#(\d+)/m', runSetlistScript($this->library, ['search', '--artist', 'j cole']), $found);

    expect(array_map(intval(...), $next[1]))->toBe([$good->id, $clash->id])
        ->and(array_map(intval(...), $found[1]))->toBe([$good->id]);
});
