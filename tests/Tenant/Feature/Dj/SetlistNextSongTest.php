<?php

use App\Data\Dj\MixingRules;
use App\Enums\Dj\SetlistSongType;
use App\Enums\Dj\SongListVisibility;
use App\Enums\Dj\SongTagCategory;
use App\Enums\TenantModule;
use App\Models\Dj\CanonicalArtist;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\HistoryPlay;
use App\Models\Dj\HistorySession;
use App\Models\Dj\LibraryTrack;
use App\Models\Dj\SongList;
use App\Models\Dj\SongListItem;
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

/**
 * A public setlist with these songs, in order. An array is a song typed in by hand.
 *
 * @param  list<CanonicalTrack|array{string, string|null}>  $songs  The array is its artist and title
 */
function setlistWith(array $songs, ?CanonicalTrack $doNotPlay = null): SongList
{
    $setlist = SongList::factory()->create(['name' => 'Wedding', 'visibility' => SongListVisibility::Public]);

    foreach ($songs as $index => $song) {
        SongListItem::factory()->for($setlist)->create([
            'position' => $index + 1,
            'type' => SetlistSongType::Maybe,
            'note' => "Note {$index}",
            ...(is_array($song)
                ? ['canonical_track_id' => null, 'custom_artist' => $song[0], 'custom_title' => $song[1]]
                : ['canonical_track_id' => $song->id]),
        ]);
    }

    if ($doNotPlay !== null) {
        SongListItem::factory()->for($setlist)->create(['canonical_track_id' => $doNotPlay->id, 'type' => SetlistSongType::DoNotPlay, 'position' => count($songs) + 1, 'note' => null]);
    }

    return $setlist;
}

/**
 * @param  array<string, mixed>  $set
 */
function addToSetlist(SongList $setlist, array $set): TestResponse
{
    return test()->post(route('admin.dj.setlists.builder.store'), [
        'save_to' => 'existing',
        'setlist_id' => $setlist->id,
        'add_to_end' => true,
        'mixing_rules' => (new MixingRules)->toArray(),
        ...$set,
    ]);
}

/**
 * @return list<array{int|null, SetlistSongType|null, string|null}>
 */
function songsOn(SongList $setlist): array
{
    return $setlist->items()->get()->map(fn (SongListItem $item) => [$item->canonical_track_id, $item->type, $item->note])->all();
}

test('the builder offers song by song, for a new set or to carry on a setlist', function () {
    $setlist = SongList::factory()->create();

    foreach ([[], ['setlist' => $setlist->id]] as $query) {
        $this->get(route('admin.dj.setlists.builder.show', ['type' => 'song_by_song', ...$query]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('type', 'song_by_song')
                ->has('types', 3)
                ->where('defaults.suggestions', 5)
                ->where('suggestionCounts', [3, 5, 10, 15])
            );
    }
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

test('suggestions can be filtered by song or artist, best mixes first', function () {
    $rihanna = CanonicalArtist::factory()->create(['name' => 'Rihanna']);
    $last = librarySongs(1)->first()->id;
    $clash = librarySongs(1, ['title' => 'We Found Love', 'canonical_artist_id' => $rihanna->id, 'bpm' => 170])->first()->id;
    $good = librarySongs(1, ['title' => 'Umbrella', 'canonical_artist_id' => $rihanna->id])->first()->id;
    $titled = librarySongs(1, ['title' => 'Dear Rihanna'])->first()->id;
    librarySongs(3);

    $response = nextAfter([$last], ['search' => ' rihanna ']);
    $suggested = suggestedIds($response);

    expect($suggested)->toHaveCount(3)->toContain($good, $titled)
        ->and($suggested[2])->toBe($clash)
        ->and($response->json('mixing_count'))->toBe(2)
        // The words can be in the title or artist, and a small typo is allowed
        ->and(suggestedIds(nextAfter([$last], ['search' => 'rihanna umbrella'])))->toBe([$good])
        ->and(suggestedIds(nextAfter([$last], ['search' => 'umbrela'])))->toBe([$good])
        ->and(suggestedIds(nextAfter([$last], ['search' => 'zzzzzz'])))->toBe([])
        ->and(suggestedIds(nextAfter([$last], ['search' => null])))->toHaveCount(5);
});

test('the song or artist filter works with the others', function () {
    $rihanna = CanonicalArtist::factory()->create(['name' => 'Rihanna']);
    $tagged = librarySongs(1, ['canonical_artist_id' => $rihanna->id])->first()->id;
    librarySongs(1, ['canonical_artist_id' => $rihanna->id]);
    $tag = SongTag::factory()->create();
    SongTagAssignment::factory()->create(['canonical_track_id' => $tagged, 'song_tag_id' => $tag->id]);
    SongTagAssignment::factory()->create(['canonical_track_id' => librarySongs(1)->first()->id, 'song_tag_id' => $tag->id]);

    expect(suggestedIds(nextAfter([], ['search' => 'Rihanna', 'tags' => [$tag->id]])))->toBe([$tagged]);
});

test('the most used tags are offered to filter by, leaving out energy and hidden ones', function () {
    $songs = librarySongs(3);
    $tag = fn (int $count, array $attributes = []): SongTag => tap(
        SongTag::factory()->create($attributes),
        fn (SongTag $tag) => $songs->take($count)->each(fn (CanonicalTrack $song) => SongTagAssignment::factory()->create(['canonical_track_id' => $song->id, 'song_tag_id' => $tag->id])),
    );
    $less = $tag(1);
    $most = $tag(3);
    $tag(2, ['is_hidden' => true]);
    $tag(0);
    SongTagAssignment::factory()->create(['canonical_track_id' => $songs[0]->id, 'song_tag_id' => SongTag::query()->where('category', SongTagCategory::Energy)->value('id')]);

    $this->get(route('admin.dj.setlists.builder.show'))
        ->assertInertia(fn (Assert $page) => $page->where('quickTags', [
            ['id' => $most->id, 'name' => $most->name],
            ['id' => $less->id, 'name' => $less->name],
        ]));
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

test('a setlist is carried on from its last song, and its songs count towards the length', function () {
    [$first, $picked, $next] = librarySongs(3)->all();
    $last = librarySongs(1, ['bpm' => 90])->sole();
    $good = librarySongs(1, ['bpm' => 91])->sole();
    $setlist = setlistWith([$first, $last]);

    // Songs are played for 130 seconds each
    $response = nextAfter([], ['setlist_id' => $setlist->id, 'minutes' => 7])
        ->assertJsonPath('set.songs.*.id', [$first->id, $last->id])
        ->assertJsonPath('set.songs.*.item_id', $setlist->items->modelKeys())
        ->assertJsonPath('set.length', 260)
        ->assertJsonPath('set.is_short', true)
        ->assertJsonPath('mixing_count', 1);

    expect(suggestedIds($response)[0])->toBe($good->id);

    nextAfter([$picked->id], ['setlist_id' => $setlist->id, 'minutes' => 7])
        ->assertJsonPath('set.songs.*.id', [$first->id, $last->id, $picked->id])
        ->assertJsonPath('set.songs.2.item_id', null)
        ->assertJsonPath('set.songs.2.starts_at', 260)
        ->assertJsonPath('set.songs.*.is_must_play', [false, false, true])
        ->assertJsonPath('set.mixes.*.rating', ['clash', 'clash'])
        ->assertJsonPath('set.is_short', false)
        ->assertJsonPath('suggestions.0.id', $next->id);
});

test('songs already on the setlist and its do not plays are never suggested', function () {
    [$onIt, $banned, $other] = librarySongs(3)->all();
    $oasis = CanonicalArtist::factory()->create(['name' => 'Oasis']);
    $typedIn = librarySongs(1, ['canonical_artist_id' => $oasis->id, 'title' => 'Wonderwall', 'match_key' => 'wonderwall'])->sole();
    $sameArtist = librarySongs(1, ['canonical_artist_id' => $oasis->id, 'title' => 'Supersonic', 'match_key' => 'supersonic'])->sole();
    // An artist without a title doesn't rule out all of their songs
    $setlist = setlistWith([['Oasis', 'Wonderwall'], ['Oasis', null], $onIt], $banned);

    expect(suggestedIds(nextAfter([], ['setlist_id' => $setlist->id, 'suggestions' => 10])))
        ->toEqualCanonicalizing([$other->id, $sameArtist->id])
        ->not->toContain($typedIn->id);

    nextAfter([$banned->id], ['setlist_id' => $setlist->id])->assertJsonValidationErrorFor('song_ids');
});

test('a setlist can have the same song twice, and end on one typed in by hand', function () {
    [$song, $other] = librarySongs(2)->all();
    $setlist = setlistWith([$song, $song, ['Oasis', 'Wonderwall']]);

    nextAfter([], ['setlist_id' => $setlist->id])
        ->assertOk()
        ->assertJsonPath('set.songs.*.id', [$song->id, $song->id, null])
        ->assertJsonPath('set.songs.2.title', 'Wonderwall')
        ->assertJsonPath('set.songs.2.artist', 'Oasis')
        ->assertJsonPath('set.mixes.*.rating', ['good', 'unknown'])
        ->assertJsonPath('suggestions.*.id', [$other->id])
        ->assertJsonPath('suggestions.0.mix.rating', 'unknown')
        ->assertJsonPath('mixing_count', 0);
});

test('an artist typed in by hand counts towards how many in a row they can have', function () {
    $oasis = CanonicalArtist::factory()->create(['name' => 'Oasis']);
    librarySongs(1, ['canonical_artist_id' => $oasis->id]);
    $other = librarySongs(1)->sole();
    $setlist = setlistWith([['Oasis', 'Wonderwall']]);

    expect(suggestedIds(nextAfter([], ['setlist_id' => $setlist->id, 'max_artist_run' => 1])))->toBe([$other->id]);
});

test('songs are added after a setlist\'s own, which don\'t change', function () {
    [$first, $second, $banned, $new, $addedSince] = librarySongs(5)->all();
    $setlist = setlistWith([$second, ['Oasis', 'Wonderwall'], $first, $second], $banned);
    $before = $setlist->items()->get()->toArray();

    // Someone else added one of them in the meantime
    SongListItem::factory()->for($setlist)->create(['canonical_track_id' => $addedSince->id, 'type' => SetlistSongType::Maybe, 'position' => 6, 'note' => 'Please!']);

    addToSetlist($setlist, ['song_ids' => [$addedSince->id, $new->id], 'must_play' => [$addedSince->id, $new->id], 'remove_item_ids' => [$before[0]['id']]])
        ->assertRedirect(route('admin.dj.setlists.show', $setlist));

    expect($setlist->items()->get()->take(5)->toArray())->toBe($before)
        ->and(array_slice(songsOn($setlist), 5))->toBe([
            [$addedSince->id, SetlistSongType::Maybe, 'Please!'],
            [$new->id, SetlistSongType::MustPlay, null],
        ])
        ->and($setlist->fresh())->name->toBe('Wedding')->visibility->toBe(SongListVisibility::Public);
});

test('a setlist carried on can be saved as a new one, leaving the original alone', function () {
    [$first, $banned, $new] = librarySongs(3)->all();
    $setlist = setlistWith([$first, ['Oasis', 'Wonderwall']], $banned);
    $before = $setlist->items()->get()->toArray();

    addToSetlist($setlist, ['save_to' => 'new', 'name' => 'Longer', 'song_ids' => [$new->id], 'must_play' => [$new->id]])->assertSessionHasNoErrors();

    $copy = SongList::query()->whereKeyNot($setlist->id)->sole();

    expect($setlist->items()->get()->toArray())->toBe($before)
        ->and($copy)->name->toBe('Longer')->visibility->toBe(SongListVisibility::Private)
        ->and(songsOn($copy))->toBe([
            [$first->id, SetlistSongType::Maybe, 'Note 0'],
            [null, SetlistSongType::Maybe, 'Note 1'],
            [$banned->id, SetlistSongType::DoNotPlay, null],
            [$new->id, SetlistSongType::MustPlay, null],
        ]);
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

    $setlist = setlistWith([librarySongs(1)->sole()]);
    $new = librarySongs(1)->sole();

    nextAfter([])->assertForbidden();
    addToSetlist($setlist, ['song_ids' => [$new->id]])->assertForbidden();

    $this->actingAs($this->createUserWithPermissions([DjPermission::ViewGigs, DjPermission::ManageSetlists]));
    tenant()->update(['modules' => [TenantModule::Cms]]);

    nextAfter([])->assertNotFound();
    addToSetlist($setlist, ['song_ids' => [$new->id]])->assertNotFound();
    expect($setlist->items()->count())->toBe(1);
});
