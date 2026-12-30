<?php

use App\Data\Dj\MixingRules;
use App\Enums\Dj\HistorySource;
use App\Enums\Dj\MusicalKey;
use App\Enums\Dj\RequestStatus;
use App\Enums\Dj\SetlistSongType;
use App\Enums\TenantModule;
use App\Models\Dj\CanonicalArtist;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\Gig;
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
    $this->actingAs($this->createUserWithPermissions([DjPermission::ManageRequests, DjPermission::ViewLibrary]));

    $this->gig = Gig::factory()->create(['starts_at' => now()->subHour(), 'ends_at' => now()->addHours(3)]);
    $this->session = HistorySession::factory()->create(['gig_id' => $this->gig->id, 'library_id' => null, 'source' => HistorySource::Cli]);
});

/**
 * Songs in a library that all mix perfectly, each by a different artist unless said
 *
 * @param  array<string, mixed>  $attributes
 * @return Collection<int, CanonicalTrack>
 */
function liveSongs(int $count, array $attributes = []): Collection
{
    return CanonicalTrack::factory()->count($count)->create(['bpm' => 120, 'key' => '8A', 'duration' => 200, ...$attributes])
        ->each(fn (CanonicalTrack $song) => LibraryTrack::factory()->create(['canonical_track_id' => $song->id]));
}

function liveSong(string $title, array $attributes = []): CanonicalTrack
{
    return liveSongs(1, ['title' => $title, ...$attributes])->first();
}

/**
 * Reports a song as played, or a title that isn't in the library
 */
function played(CanonicalTrack|string $song, int $minutesAgo, ?HistorySession $session = null): HistoryPlay
{
    return HistoryPlay::factory()->for($session ?? test()->session, 'session')->create([
        'library_track_id' => null,
        'canonical_track_id' => is_string($song) ? null : $song->id,
        'title' => is_string($song) ? $song : $song->title,
        'played_at' => now()->subMinutes($minutesAgo),
    ]);
}

function onSetlist(CanonicalTrack $song, SetlistSongType $type): SongListItem
{
    $setlist = SongList::query()->setlists()->where('gig_id', test()->gig->id)->first() ?? SongList::factory()->forGig(test()->gig)->create();

    return SongListItem::factory()->for($setlist)->create(['canonical_track_id' => $song->id, 'type' => $type]);
}

function requested(CanonicalTrack $song, RequestStatus $status = RequestStatus::Pending): SongListItem
{
    $list = test()->gig->requestsList()->first() ?? SongList::factory()->requests()->forGig(test()->gig)->create();

    return SongListItem::factory()->for($list)->create(['canonical_track_id' => $song->id, 'type' => null, 'status' => $status]);
}

/**
 * @param  array<string, mixed>  $options
 */
function whatNext(array $options = []): TestResponse
{
    return test()->postJson(route('admin.dj.gigs.next-songs', test()->gig), [
        'tag_match' => 'any',
        'preference' => 'fresh',
        'max_artist_run' => 2,
        'suggestions' => 5,
        'mixing_rules' => (new MixingRules)->toArray(),
        ...$options,
    ]);
}

test('songs that mix well with the one playing are suggested, but none already played', function () {
    $opener = liveSong('Opener');
    $playing = liveSong('Playing now');
    $good = liveSongs(2);
    $clash = liveSong('Far too fast', ['bpm' => 170]);
    played($opener, 8);
    $play = played($playing, 3);

    $response = whatNext()->assertOk()
        ->assertJsonPath('play_id', $play->id)
        ->assertJsonPath('after.title', 'Playing now')
        ->assertJsonPath('is_after_latest', true)
        ->assertJsonPath('mixing_count', 2)
        ->assertJsonPath('suggestions.0.mix.rating', 'good')
        ->assertJsonPath('suggestions.2.id', $clash->id);

    expect($response->json('suggestions.*.id'))->toHaveCount(3)->toContain(...$good->modelKeys());
});

test('songs planned or asked for come first when they mix well', function () {
    played(liveSong('Playing now'), 3);
    liveSongs(12);
    $mustPlay = liveSong('Must play');
    $maybe = liveSong('Maybe, in half time', ['bpm' => 60]);
    $asked = liveSong('Asked for');
    onSetlist($mustPlay, SetlistSongType::MustPlay);
    onSetlist($maybe, SetlistSongType::Maybe);
    requested($asked);
    $clash = liveSong('Asked for, but clashes', ['bpm' => 170]);
    requested($clash);
    $declined = liveSong('Declined', ['bpm' => 170]);
    requested($declined, RequestStatus::Declined);

    $response = whatNext()->assertOk();
    $suggested = $response->json('suggestions.*.id');

    expect(array_slice($suggested, 0, 3))->toEqualCanonicalizing([$mustPlay->id, $asked->id, $maybe->id])
        ->and($suggested)->toHaveCount(5)->not->toContain($clash->id, $declined->id)
        ->and(collect($response->json('suggestions'))->pluck('setlist_type', 'id')->only($mustPlay->id, $maybe->id, $asked->id)->all())
        ->toEqual([$mustPlay->id => 'must_play', $maybe->id => 'maybe', $asked->id => null]);

    // Shuffling moves on from them
    expect(whatNext(['seen' => $suggested])->json('suggestions.*.id'))->not->toContain($mustPlay->id, $maybe->id, $asked->id);
});

test('do not plays, and requests marked played by hand, are never suggested', function () {
    played(liveSong('Playing now'), 3);
    $left = liveSong('Still to play');
    onSetlist(liveSong('Banned'), SetlistSongType::DoNotPlay);
    $setlist = SongList::query()->setlists()->sole();
    liveSong('Macarena', ['match_key' => 'macarena', 'canonical_artist_id' => CanonicalArtist::factory()->create(['name' => 'Los del Rio'])->id]);
    SongListItem::factory()->for($setlist)->custom('Los del Rio', 'Macarena')->create(['type' => SetlistSongType::DoNotPlay]);
    requested(liveSong('Played by hand'), RequestStatus::Played);

    // Another gig's setlist doesn't matter
    SongListItem::factory()->for(SongList::factory()->forGig()->create())->create(['canonical_track_id' => $left->id, 'type' => SetlistSongType::DoNotPlay]);

    expect(whatNext()->assertOk()->json('suggestions.*.id'))->toBe([$left->id]);
});

test('they follow the last known song when the one playing isn\'t in the library or hasn\'t been analysed', function (CanonicalTrack|string $playing) {
    played(liveSong('Known'), 8);
    $play = played($playing, 3);
    $good = liveSong('Good');

    whatNext()->assertOk()
        ->assertJsonPath('play_id', $play->id)
        ->assertJsonPath('after.title', 'Known')
        ->assertJsonPath('is_after_latest', false)
        ->assertJsonCount(1, 'suggestions')
        ->assertJsonPath('suggestions.0.id', $good->id)
        ->assertJsonPath('suggestions.0.mix.rating', 'good');
})->with([
    'not in the library' => fn () => 'ID - ID',
    'not analysed' => fn () => liveSong('No BPM', ['bpm' => 0]),
]);

test('a library track without a song is still mixed out of by its own BPM and key', function () {
    $track = LibraryTrack::factory()->create(['canonical_track_id' => null, 'title' => 'Unmatched', 'bpm' => 120, 'key' => '8A']);
    HistoryPlay::factory()->for($this->session, 'session')->create(['library_track_id' => $track->id, 'played_at' => now()->subMinutes(3)]);
    liveSong('Good');

    whatNext()->assertOk()
        ->assertJsonPath('after.id', null)
        ->assertJsonPath('after.title', 'Unmatched')
        ->assertJsonPath('is_after_latest', true)
        ->assertJsonPath('suggestions.0.mix.rating', 'good');
});

test('a song that isn\'t in the library is mixed out of by its reported BPM and key', function () {
    played(liveSong('Known', ['bpm' => 90, 'key' => '3A']), 8);
    HistoryPlay::factory()->for($this->session, 'session')->reported('Streamed tonight', 120, MusicalKey::AMinor)->create(['played_at' => now()->subMinutes(3)]);
    $good = liveSong('Mixes well');

    whatNext()->assertOk()
        ->assertJsonPath('after.id', null)
        ->assertJsonPath('after.title', 'Streamed tonight')
        ->assertJsonPath('after.bpm', 120)
        ->assertJsonPath('after.key.camelot', '8A')
        ->assertJsonPath('is_after_latest', true)
        ->assertJsonPath('suggestions.0.id', $good->id)
        ->assertJsonPath('suggestions.0.mix.rating', 'good');
});

test('a song can be chosen to follow instead', function () {
    played(liveSong('Slow'), 3);
    $chosen = liveSong('Fast', ['bpm' => 170]);
    $fast = liveSong('Fast too', ['bpm' => 170]);

    whatNext(['after_song_id' => $chosen->id])->assertOk()
        ->assertJsonPath('after.id', $chosen->id)
        ->assertJsonPath('is_after_latest', false)
        ->assertJsonCount(1, 'suggestions')
        ->assertJsonPath('suggestions.0.id', $fast->id)
        ->assertJsonPath('mixing_count', 1);
});

test('before anything\'s played, songs to start with are suggested', function () {
    liveSongs(2);

    whatNext()->assertOk()
        ->assertJsonPath('play_id', null)
        ->assertJsonPath('after', null)
        ->assertJsonCount(2, 'suggestions')
        ->assertJsonPath('suggestions.0.mix', null);
});

test('only this gig\'s plays count, leaving out a live session an import covers', function () {
    $elsewhere = liveSong('Played elsewhere');
    played($elsewhere, 1, HistorySession::factory()->create(['gig_id' => Gig::factory()->create()->id]));
    $covered = liveSong('Covered');
    played($covered, 2, HistorySession::factory()->create(['gig_id' => $this->gig->id, 'is_superseded' => true]));
    played(liveSong('Playing now'), 3);

    expect(whatNext()->assertOk()->assertJsonPath('after.title', 'Playing now')->json('suggestions.*.id'))
        ->toEqualCanonicalizing([$elsewhere->id, $covered->id]);
});

test('the options narrow down what\'s suggested', function () {
    played(liveSong('Playing now'), 3);
    $fast = liveSong('Faster', ['bpm' => 124]);
    $elsewhere = liveSong('Played last week', ['bpm' => 124]);
    $lastWeek = Gig::factory()->create();
    played($elsewhere, 10000, HistorySession::factory()->create(['gig_id' => $lastWeek->id]));
    liveSongs(3);
    $long = liveSong('Extended', ['duration' => 420]);

    expect(whatNext(['duration_min' => 5])->assertOk()->json('suggestions.*.id'))->toBe([$long->id]);
    expect(whatNext(['bpm_min' => 122, 'exclude_gigs' => [$lastWeek->id]])->assertOk()->json('suggestions.*.id'))->toBe([$fast->id])
        ->and(whatNext(['bpm_min' => 122, 'mixing_rules' => [...(new MixingRules)->toArray(), 'max_bpm_change' => 1]])->json('mixing_count'))->toBe(0);
});

test('they can be filtered by song or artist, with those planned or asked for still first', function () {
    played(liveSong('Playing now'), 3);
    $rihanna = CanonicalArtist::factory()->create(['name' => 'Rihanna']);
    liveSongs(8, ['canonical_artist_id' => $rihanna->id]);
    $planned = liveSong('Umbrella', ['canonical_artist_id' => $rihanna->id]);
    $asked = liveSong('Work', ['canonical_artist_id' => $rihanna->id]);
    $askedElse = liveSong('No Scrubs');
    onSetlist($planned, SetlistSongType::MustPlay);
    requested($asked);
    requested($askedElse);

    $suggested = whatNext(['search' => ' rihanna '])->assertOk()->assertJsonPath('mixing_count', 10)->json('suggestions.*.id');

    expect($suggested)->toHaveCount(5)->not->toContain($askedElse->id)
        ->and(array_slice($suggested, 0, 2))->toEqualCanonicalizing([$planned->id, $asked->id])
        ->and(whatNext(['search' => 'umbrella'])->json('suggestions.*.id'))->toBe([$planned->id])
        ->and(whatNext(['search' => 'nobody at all'])->json('suggestions'))->toBe([]);
});

test('the options are checked', function () {
    whatNext(['search' => str_repeat('a', 256), 'suggestions' => 4, 'preference' => 'loudest', 'after_song_id' => 0, 'bpm_min' => 130, 'bpm_max' => 120, 'mixing_rules' => []])
        ->assertJsonValidationErrors(['search', 'suggestions', 'preference', 'after_song_id', 'bpm_max', 'mixing_rules']);
});

test('booth mode shows what\'s playing, and starts with the gig\'s mixing rules', function () {
    played(liveSong('Playing now'), 3);
    // The first setlist has no rules of its own
    SongList::factory()->forGig($this->gig)->create();
    SongList::factory()->forGig($this->gig)->create(['mixing_rules' => new MixingRules(max_bpm_change: 3)]);
    $tag = SongTag::factory()->create();
    SongTagAssignment::factory()->create(['song_tag_id' => $tag->id]);

    $this->get(route('admin.dj.requests.booth', ['gig' => $this->gig->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/dj/requests/Booth')
            ->where('playing.title', 'Playing now')
            ->where('playing.bpm', 120)
            ->where('playing.is_on_now', true)
            ->where('suggestionOptions.mixing_rules.max_bpm_change', 3)
            ->where('suggestionOptions.suggestions', 5)
            ->where('suggestionOptions.quick_tags', [['id' => $tag->id, 'name' => $tag->name]])
        );

    $this->travel(20)->minutes();

    $this->get(route('admin.dj.requests.booth', ['gig' => $this->gig->id]))
        ->assertInertia(fn (Assert $page) => $page->where('playing.title', 'Playing now')->where('playing.is_on_now', false));
});

test('booth mode lists everything the gig has played, latest first', function () {
    $this->freezeSecond();

    $opener = liveSong('Opener');
    played($opener, 30);
    HistoryPlay::factory()->for($this->session, 'session')->reported('Streamed tonight', 124, MusicalKey::AMinor)->create(['played_at' => now()->subMinutes(3)]);
    $byHand = played(liveSong('Added by hand'), 0);
    $byHand->update(['played_at' => null]);
    // Neither another gig's plays nor a live session an import covers
    played(liveSong('Played elsewhere'), 1, HistorySession::factory()->create(['gig_id' => Gig::factory()->create()->id]));
    played(liveSong('Covered'), 2, HistorySession::factory()->create(['gig_id' => $this->gig->id, 'is_superseded' => true]));

    $this->get(route('admin.dj.requests.booth', ['gig' => $this->gig->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('plays', 3)
            ->where('plays.0.id', null)
            ->where('plays.0.title', 'Streamed tonight')
            ->where('plays.0.bpm', 124)
            ->where('plays.0.key.camelot', '8A')
            ->where('plays.1.id', $opener->id)
            ->where('plays.1.played_at', now()->subMinutes(30)->toIso8601String())
            ->where('plays.2.title', 'Added by hand')
            ->where('plays.2.played_at', null)
        );
});

test('suggestions need the library as well as requests, and booth mode works without them', function () {
    played(liveSong('Playing now'), 3);
    $this->actingAs($this->createUserWithPermissions([DjPermission::ManageRequests]));

    whatNext()->assertForbidden();
    $this->get(route('admin.dj.requests.booth'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('playing', null)->where('plays', null)->where('suggestionOptions', null)->has('requests'));

    $this->actingAs($this->createUserWithPermissions([DjPermission::ViewLibrary]));

    whatNext()->assertForbidden();
});

test('suggestions need the DJ module', function () {
    tenant()->update(['modules' => [TenantModule::Cms]]);

    whatNext()->assertNotFound();
});
