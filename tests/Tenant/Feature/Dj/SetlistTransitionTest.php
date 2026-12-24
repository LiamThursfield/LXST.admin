<?php

use App\Data\Dj\MixingRules;
use App\Data\Dj\Transition;
use App\Enums\Dj\KeyMatch;
use App\Enums\Dj\KeyRule;
use App\Enums\Dj\SetlistSongType;
use App\Enums\Dj\TempoMatch;
use App\Enums\Dj\TransitionRating;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\SongList;
use App\Models\Dj\SongListItem;
use App\Services\Authorisation\Enums\DjPermission;
use App\Services\Dj\Mixing\TransitionRater;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * A setlist of songs with these BPMs and keys, in order
 *
 * @param  list<array{float|null, string|null}>  $songs
 */
function setlistOf(array $songs, ?MixingRules $rules = null): SongList
{
    $setlist = SongList::factory()->create(['mixing_rules' => $rules]);

    foreach ($songs as $index => [$bpm, $key]) {
        SongListItem::factory()->for($setlist)->create([
            'canonical_track_id' => CanonicalTrack::factory()->create(['bpm' => $bpm, 'key' => $key])->id,
            'position' => $index + 1,
        ]);
    }

    return $setlist;
}

/**
 * @return list<Transition>
 */
function transitionsOf(SongList $setlist): array
{
    return app(TransitionRater::class)->forSetlist($setlist->load('items.song'));
}

test('two songs are rated by their BPM and key', function (array $from, array $to, MixingRules $rules, TransitionRating $rating) {
    expect(transitionsOf(setlistOf([$from, $to], $rules))[0]->rating)->toBe($rating);
})->with([
    'close in BPM, with matching keys' => [[120, '8A'], [122, '9A'], new MixingRules, TransitionRating::Good],
    'right on the BPM limit' => [[100, '8A'], [106, '8A'], new MixingRules, TransitionRating::Good],
    'just over the BPM limit' => [[100, '8A'], [106.1, '8A'], new MixingRules, TransitionRating::Clash],
    'too much slower' => [[100, '8A'], [93, '8A'], new MixingRules, TransitionRating::Clash],
    'a diagonal key under the fuzzy rule' => [[120, '8A'], [120, '9B'], new MixingRules, TransitionRating::Good],
    'a diagonal key under the harmonic rule' => [[120, '8A'], [120, '9B'], new MixingRules(key_rule: KeyRule::Harmonic), TransitionRating::Ok],
    'clashing keys, only preferred' => [[120, '8A'], [120, '2A'], new MixingRules, TransitionRating::Ok],
    'clashing keys, required' => [[120, '8A'], [120, '2A'], new MixingRules(key_required: true), TransitionRating::Clash],
    'clashing keys, not looked at' => [[120, '8A'], [120, '2A'], new MixingRules(key_rule: KeyRule::Off, key_required: true), TransitionRating::Good],
    'half time' => [[140, '8A'], [70, '8A'], new MixingRules, TransitionRating::Ok],
    'double time, not allowed' => [[70, '8A'], [140, '8A'], new MixingRules(allow_half_time: false), TransitionRating::Clash],
    'no BPM' => [[120, '8A'], [null, '8A'], new MixingRules, TransitionRating::Unknown],
    'a BPM of 0, as Rekordbox gives before analysis' => [[0, '8A'], [120, '8A'], new MixingRules, TransitionRating::Unknown],
    'no key' => [[120, '8A'], [120, null], new MixingRules, TransitionRating::Unknown],
    'no key, not looked at' => [[120, '8A'], [120, null], new MixingRules(key_rule: KeyRule::Off), TransitionRating::Good],
    'no key, but too far apart in BPM anyway' => [[120, null], [160, '8A'], new MixingRules, TransitionRating::Clash],
]);

test('a BPM change is counted after half or double time', function () {
    [$half, $double] = transitionsOf(setlistOf([[140, '8A'], [71.4, '8A'], [140, '8A']]));

    expect($half)->tempo->toBe(TempoMatch::Half)->bpm_change->toBe(2.0)
        ->and($double)->tempo->toBe(TempoMatch::Double)->bpm_change->toBe(-2.0);
});

test('a song is shifted as little as its key needs, and stays shifted into the next one', function () {
    // 2A up a semitone is 9A, which goes with 8A. The next song is then mixed out of 9A, not 2A.
    [$into, $outOf] = transitionsOf(setlistOf([[120, '8A'], [120, '2A'], [120, '10A']], new MixingRules(key_required: true, key_shift: 2)));

    expect($into)->rating->toBe(TransitionRating::Ok)->key_match->toBe(KeyMatch::Shifted)->key_shift->toBe(1)
        ->and($outOf)->rating->toBe(TransitionRating::Good)->key_match->toBe(KeyMatch::Compatible)->key_shift->toBe(0);
});

test('a key further away than the shift allowed is still a clash', function () {
    // 11A only goes with 8A two semitones down
    $setlist = setlistOf([[120, '8A'], [120, '11A']], new MixingRules(key_shift: 1));

    expect(transitionsOf($setlist)[0]->key_match)->toBe(KeyMatch::Clash);

    $setlist->update(['mixing_rules' => new MixingRules(key_shift: 2)]);

    expect(transitionsOf($setlist)[0])->key_match->toBe(KeyMatch::Shifted)->key_shift->toBe(-2);
});

test('do not plays are left out of the running order, and custom songs can\'t be rated', function () {
    $setlist = setlistOf([[120, '8A'], [170, '2A'], [121, '8A']]);
    [$first, $skipped, $last] = $setlist->items;
    $skipped->update(['type' => SetlistSongType::DoNotPlay]);
    $custom = SongListItem::factory()->for($setlist)->custom('Cousin Dave')->create(['position' => 4]);

    $transitions = transitionsOf($setlist->fresh());

    expect($transitions)->toHaveCount(2)
        ->and($transitions[0])->from_item_id->toBe($first->id)->to_item_id->toBe($last->id)->rating->toBe(TransitionRating::Good)
        ->and($transitions[1])->to_item_id->toBe($custom->id)->rating->toBe(TransitionRating::Unknown);
});

test('a setlist with one song, or none, has no transitions', function () {
    expect(transitionsOf(setlistOf([])))->toBe([])
        ->and(transitionsOf(setlistOf([[120, '8A']])))->toBe([]);
});

test('the setlist page shows the transitions and the rules they\'re rated by', function () {
    $this->actingAs($this->createUserWithPermissions([DjPermission::ViewGigs]));
    $setlist = setlistOf([[120, '8A'], [130, '8A']]);

    $this->get(route('admin.dj.setlists.show', $setlist))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('transitions', 1)
            ->where('transitions.0.rating', 'clash')
            ->where('transitions.0.bpm_change', 8.3)
            ->where('mixingRules.key_rule', 'fuzzy')
            ->where('mixingRules.key_required', false)
            ->where('mixingRules.key_shift', 0)
            ->where('mixingRules.max_bpm_change', 6)
            ->where('mixingRules.allow_half_time', true)
            ->where('mixingRules.play_percent', 65)
            ->where('mixingRules.play_seconds', null)
        );
});

test('a setlist\'s mixing rules can be changed, and are copied with it', function () {
    $this->actingAs($this->createUserWithPermissions([DjPermission::ViewGigs, DjPermission::ManageSetlists]));
    $setlist = SongList::factory()->create();
    $rules = ['key_rule' => 'harmonic', 'key_required' => true, 'key_shift' => 1, 'max_bpm_change' => 3.5, 'allow_half_time' => false, 'play_percent' => 50, 'play_seconds' => 90];

    $this->put(route('admin.dj.setlists.mixing-rules.update', $setlist), $rules)
        ->assertRedirect()->assertSessionHas('success', __('dj.setlists.flash.mixing_rules_updated'));
    $this->post(route('admin.dj.setlists.duplicate', $setlist), ['name' => 'Copy'])->assertRedirect();

    expect($setlist->fresh()->mixingRules()->toArray())->toBe($rules)
        ->and(SongList::query()->where('name', 'Copy')->sole()->mixingRules()->toArray())->toBe($rules);
});

test('mixing rules need sensible values', function (array $change, string $error) {
    $this->actingAs($this->createUserWithPermissions([DjPermission::ViewGigs, DjPermission::ManageSetlists]));
    $setlist = SongList::factory()->create();

    $this->put(route('admin.dj.setlists.mixing-rules.update', $setlist), [...(new MixingRules)->toArray(), ...$change])->assertSessionHasErrors($error);

    expect($setlist->fresh()->mixing_rules)->toBeNull();
})->with([
    'an unknown key rule' => [['key_rule' => 'vibes'], 'key_rule'],
    'a shift past two semitones' => [['key_shift' => 3], 'key_shift'],
    'no BPM change at all' => [['max_bpm_change' => 0], 'max_bpm_change'],
    'more than all of a song' => [['play_percent' => 101], 'play_percent'],
    'no time at all' => [['play_seconds' => 0], 'play_seconds'],
]);

test('only people who manage setlists can change their mixing rules, and not on a gig\'s requests', function () {
    $rules = (new MixingRules)->toArray();

    $this->actingAs($this->createUserWithPermissions([DjPermission::ViewGigs]));
    $this->put(route('admin.dj.setlists.mixing-rules.update', SongList::factory()->create()), $rules)->assertForbidden();

    $this->actingAs($this->createUserWithPermissions([DjPermission::ViewGigs, DjPermission::ManageSetlists, DjPermission::ManageGigs]));
    $this->put(route('admin.dj.setlists.mixing-rules.update', SongList::factory()->requests()->forGig()->create()), $rules)->assertNotFound();
});

test('a setlist is as long as its songs are played for, not end to end', function () {
    $setlist = setlistOf([[120, '8A'], [120, '8A'], [120, '8A']]);
    CanonicalTrack::query()->update(['duration' => 200]);
    $setlist->items->last()->update(['type' => SetlistSongType::DoNotPlay]);

    expect($setlist->fresh()->playingTime())->toBe(260);

    // A song shorter than the time given only plays for its length
    CanonicalTrack::query()->whereKey($setlist->items->first()->canonical_track_id)->update(['duration' => 45]);
    $setlist->update(['mixing_rules' => new MixingRules(play_seconds: 60)]);

    expect($setlist->fresh()->playingTime())->toBe(105);

    $this->actingAs($this->createUserWithPermissions([DjPermission::ViewGigs]));
    $this->get(route('admin.dj.setlists.show', $setlist))->assertInertia(fn (Assert $page) => $page->where('playingTime', 105));
});

test('a custom song counts as a typical length, as its own isn\'t known', function () {
    $setlist = SongList::factory()->create();
    SongListItem::factory()->for($setlist)->custom('Cousin Dave')->create();

    expect($setlist->playingTime())->toBe((int) round(MixingRules::TYPICAL_DURATION * 0.65));
});
