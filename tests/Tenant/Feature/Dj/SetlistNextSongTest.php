<?php

use App\Data\Dj\MixingRules;
use App\Enums\Dj\SetlistSongType;
use App\Enums\Dj\SongTagCategory;
use App\Enums\TenantModule;
use App\Models\Dj\CanonicalArtist;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\HistoryPlay;
use App\Models\Dj\HistorySession;
use App\Models\Dj\LibraryTrack;
use App\Models\Dj\SongList;
use App\Models\Dj\SongTag;
use App\Models\Dj\SongTagAssignment;
use App\Services\Authorisation\Enums\DjPermission;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->actingAs($this->createUserWithPermissions([DjPermission::ViewGigs, DjPermission::ManageSetlists]));
});

/**
 * Songs in a library that all mix perfectly, each by a different artist unless said
 *
 * @param  array<string, mixed>  $attributes
 * @return Collection<int, CanonicalTrack>
 */
function librarySongs(int $count, array $attributes = []): Collection
{
    return CanonicalTrack::factory()->count($count)->create(['bpm' => 120, 'key' => '8A', 'duration' => 200, ...$attributes])
        ->each(fn (CanonicalTrack $song) => LibraryTrack::factory()->create(['canonical_track_id' => $song->id]));
}

/**
 * @param  list<int>  $songIds  The set so far
 * @param  array<string, mixed>  $choices
 */
function nextAfter(array $songIds, array $choices = []): TestResponse
{
    return test()->postJson(route('admin.dj.setlists.builder.next'), [
        'tag_match' => 'any',
        'preference' => 'fresh',
        'max_artist_run' => 2,
        'mixing_rules' => (new MixingRules)->toArray(),
        'song_ids' => $songIds,
        'suggestions' => 5,
        ...(isset($choices['minutes']) ? [] : ['song_count' => 3]),
        ...$choices,
    ]);
}

/**
 * @return list<int>
 */
function suggestedIds(TestResponse $response): array
{
    return $response->assertOk()->json('suggestions.*.id');
}

test('the builder offers song by song, but not yet from a setlist', function () {
    $this->get(route('admin.dj.setlists.builder.show', ['type' => 'song_by_song']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('type', 'song_by_song')
            ->where('defaults.suggestions', 5)
            ->where('suggestionCounts', [3, 5, 10, 15])
        );

    $setlist = SongList::factory()->create();
    $this->get(route('admin.dj.setlists.builder.show', ['type' => 'song_by_song', 'setlist' => $setlist->id]))
        ->assertInertia(fn (Assert $page) => $page->where('type', null)->has('types', 2));
});

test('the first song is suggested from the songs to pick from, analysed ones first', function () {
    $unanalysed = librarySongs(3, ['bpm' => 0])->modelKeys();
    $known = librarySongs(3)->modelKeys();
    librarySongs(1, ['hidden_from_requests_at' => now()]);
    librarySongs(1, ['bpm' => 140]);

    $response = nextAfter([], ['bpm_max' => 130]);
    $suggested = suggestedIds($response);

    expect($suggested)->toHaveCount(5)
        ->and(array_slice($suggested, 0, 3))->toEqualCanonicalizing($known)
        ->and(array_diff(array_slice($suggested, 3), $unanalysed))->toBe([]);
    $response->assertJsonPath('suggestions.0.mix', null)->assertJsonPath('set.songs', [])->assertJsonPath('mixing_count', 3);
});

test('songs that mix well with the last one are suggested, and clashes only when nothing else is left', function () {
    [$first, $last] = librarySongs(2)->modelKeys();
    $good = librarySongs(2, ['bpm' => 122, 'key' => '9A'])->modelKeys();
    $needsCare = librarySongs(1, ['key' => '2B'])->modelKeys();
    $unknown = librarySongs(1, ['key' => null])->modelKeys();
    $clash = librarySongs(1, ['bpm' => 150])->modelKeys();

    $response = nextAfter([$first, $last], ['suggestions' => 10]);
    $suggested = suggestedIds($response);

    expect(array_slice($suggested, 0, 2))->toEqualCanonicalizing($good)
        ->and(array_slice($suggested, 2))->toBe([...$needsCare, ...$unknown, ...$clash]);
    $response->assertJsonPath('mixing_count', 3)
        ->assertJsonPath('suggestions.0.mix.rating', 'good')
        ->assertJsonPath('suggestions.4.mix.rating', 'clash');
});

test('a key shift carries on into the next mix', function () {
    $rules = (new MixingRules(key_shift: 1))->toArray();
    $first = librarySongs(1, ['key' => '8A'])->sole();
    // Only matches moved up a semitone, which makes it an 8A
    $shifted = librarySongs(1, ['key' => '1A'])->sole();
    $next = librarySongs(1, ['key' => '8A'])->sole();

    nextAfter([$first->id, $shifted->id], ['mixing_rules' => $rules])
        ->assertJsonPath('set.mixes.0.key_shift', 1)
        ->assertJsonPath('suggestions.0.id', $next->id)
        ->assertJsonPath('suggestions.0.mix.key_match', 'same');
});

test('shuffling gives other songs that mix as well, and only repeats once they run out', function () {
    $last = librarySongs(1)->sole();
    $good = librarySongs(6)->modelKeys();
    librarySongs(5, ['bpm' => 150]);

    $first = suggestedIds(nextAfter([$last->id], ['suggestions' => 3]));
    $second = suggestedIds(nextAfter([$last->id], ['suggestions' => 3, 'seen' => $first]));
    $third = suggestedIds(nextAfter([$last->id], ['suggestions' => 3, 'seen' => [...$first, ...$second]]));

    expect([...$first, ...$second])->toEqualCanonicalizing($good)
        ->and($third)->toBe($first);
});

test('suggestions lean towards the songs favoured, without always being the same', function () {
    $last = librarySongs(1)->sole();
    $songs = librarySongs(12);
    $session = HistorySession::factory()->create();

    foreach ($songs as $plays => $song) {
        HistoryPlay::factory()->count($plays)->for($session, 'session')->create(['canonical_track_id' => $song->id]);
    }

    $batches = array_map(fn () => suggestedIds(nextAfter([$last->id], ['preference' => 'most_played', 'suggestions' => 3])), range(1, 8));

    // Luck moves a song by half the list at most, so the least played quarter can't be in the first three
    expect(array_intersect($songs->take(3)->modelKeys(), array_merge(...$batches)))->toBe([])
        ->and(count(array_unique(array_map(serialize(...), $batches))))->toBeGreaterThan(1);
});

test('an artist at their limit rests, including on collaborations', function () {
    $cole = CanonicalArtist::factory()->create(['name' => 'J. Cole']);
    $together = CanonicalArtist::factory()->create(['name' => 'Miguel ft. J. Cole']);
    [$first, $second, $third] = librarySongs(3, ['canonical_artist_id' => $cole->id])->modelKeys();
    $collaboration = librarySongs(1, ['canonical_artist_id' => $together->id])->sole();
    $other = librarySongs(1)->sole();

    expect(suggestedIds(nextAfter([$first])))->toEqualCanonicalizing([$second, $third, $collaboration->id, $other->id])
        ->and(suggestedIds(nextAfter([$first, $collaboration->id])))->toBe([$other->id])
        ->and(suggestedIds(nextAfter([$first, $other->id, $second])))->toEqualCanonicalizing([$third, $collaboration->id])
        ->and(suggestedIds(nextAfter([$first, $second], ['max_artist_run' => null])))->toEqualCanonicalizing([$third, $collaboration->id, $other->id]);
});

test('the set so far has its mixes, times and whether it\'s long enough', function () {
    [$first, $second, $third] = librarySongs(3)->modelKeys();
    $tag = SongTag::factory()->create(['name' => 'Night Drive', 'category' => SongTagCategory::Mood]);
    SongTagAssignment::factory()->create(['canonical_track_id' => $third, 'song_tag_id' => $tag->id]);

    // Songs are played for 130 seconds each
    nextAfter([$second, $first], ['minutes' => 7])
        ->assertOk()
        ->assertJsonPath('set.songs.*.id', [$second, $first])
        ->assertJsonPath('set.songs.1.starts_at', 130)
        ->assertJsonPath('set.mixes.0.rating', 'good')
        ->assertJsonPath('set.length', 260)
        ->assertJsonPath('set.is_short', true)
        ->assertJsonPath('suggestions.0.id', $third)
        ->assertJsonPath('suggestions.0.tags.0.name', 'Night Drive');

    nextAfter([$second, $first, $third], ['minutes' => 7])
        ->assertJsonPath('set.is_short', false)
        ->assertJsonPath('suggestions', []);
});

test('songs picked by hand are saved as must plays', function () {
    $songs = librarySongs(2)->modelKeys();
    $set = nextAfter($songs)->json('set.songs');

    $this->post(route('admin.dj.setlists.builder.store'), [
        'save_to' => 'new',
        'name' => 'By hand',
        'mixing_rules' => (new MixingRules)->toArray(),
        'song_ids' => array_column($set, 'id'),
        'must_play' => array_column(array_filter($set, fn (array $song) => $song['is_must_play']), 'id'),
    ])->assertSessionHasNoErrors();

    $items = SongList::query()->sole()->items()->orderBy('position')->get();

    expect($items->pluck('canonical_track_id')->all())->toBe($songs)
        ->and($items->pluck('type')->unique()->all())->toBe([SetlistSongType::MustPlay]);
});

test('what\'s sent is checked', function (array $choices, string $error) {
    $song = librarySongs(1)->sole();
    $choices['song_ids'] = array_map(fn (string $id) => $id === 'song' ? $song->id : 999999, $choices['song_ids'] ?? []);

    nextAfter([], $choices)->assertJsonValidationErrorFor($error);
})->with([
    'a song that doesn\'t exist' => [['song_ids' => ['song', 'missing']], 'song_ids'],
    'the same song twice' => [['song_ids' => ['song', 'song']], 'song_ids.0'],
    'a number of suggestions that isn\'t offered' => [['suggestions' => 4], 'suggestions'],
    'the shared options' => [['bpm_min' => 130, 'bpm_max' => 120], 'bpm_max'],
]);

test('suggestions need permission to manage setlists, and the DJ module', function () {
    $this->actingAs($this->createUserWithPermissions([DjPermission::ViewGigs]));

    nextAfter([])->assertForbidden();

    $this->actingAs($this->createUserWithPermissions([DjPermission::ViewGigs, DjPermission::ManageSetlists]));
    tenant()->update(['modules' => [TenantModule::Cms]]);

    nextAfter([])->assertNotFound();
});
