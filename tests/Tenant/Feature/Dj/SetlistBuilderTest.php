<?php

use App\Data\Dj\MixingRules;
use App\Enums\Dj\SetlistSongType;
use App\Enums\Dj\SongListVisibility;
use App\Enums\Dj\SongTagCategory;
use App\Models\Dj\CanonicalArtist;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\Gig;
use App\Models\Dj\HistoryPlay;
use App\Models\Dj\HistorySession;
use App\Models\Dj\LibraryPlaylist;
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
    $this->user = $this->createUserWithPermissions([DjPermission::ViewGigs, DjPermission::ManageSetlists]);
    $this->actingAs($this->user);
});

/**
 * Songs in a library that all mix perfectly, each by a different artist unless said
 *
 * @param  array<string, mixed>  $attributes
 * @return Collection<int, CanonicalTrack>
 */
function playableSongs(int $count, array $attributes = []): Collection
{
    return CanonicalTrack::factory()->count($count)->create(['bpm' => 120, 'key' => '8A', 'duration' => 200, ...$attributes])
        ->each(fn (CanonicalTrack $song) => LibraryTrack::factory()->create(['canonical_track_id' => $song->id]));
}

/**
 * @param  array<string, mixed>  $choices
 */
function buildFrom(array $choices): TestResponse
{
    return test()->postJson(route('admin.dj.setlists.builder.build'), [
        'tag_match' => 'any',
        'preference' => 'most_played',
        'max_artist_run' => 2,
        'mixing_rules' => (new MixingRules)->toArray(),
        ...(isset($choices['minutes']) ? [] : ['song_count' => 3]),
        ...$choices,
    ]);
}

/**
 * @param  array<string, mixed>  $choices
 */
function saveSetWith(array $choices): TestResponse
{
    return test()->post(route('admin.dj.setlists.builder.store'), [
        'save_to' => 'new',
        'name' => 'Built set',
        'mixing_rules' => (new MixingRules)->toArray(),
        ...$choices,
    ]);
}

function tagSongs(iterable $songs, SongTag $tag): void
{
    foreach ($songs as $song) {
        SongTagAssignment::factory()->create(['canonical_track_id' => $song->id, 'song_tag_id' => $tag->id]);
    }
}

test('the builder starts with the defaults, or a setlist\'s songs and rules', function () {
    $gig = Gig::factory()->create(['starts_at' => now(), 'ends_at' => now()->addHours(3)]);
    $setlist = SongList::factory()->forGig($gig)->create(['mixing_rules' => new MixingRules(max_bpm_change: 3)]);
    $item = SongListItem::factory()->for($setlist)->create(['type' => SetlistSongType::Maybe]);

    $this->get(route('admin.dj.setlists.builder.show'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/dj/setlist/Build')
            ->where('setlist', null)
            ->where('defaults', ['minutes' => 60, 'max_artist_run' => 2])
            ->where("gigMinutes.{$gig->id}", 180)
            ->where('mixingRules.max_bpm_change', 6)
        );

    $this->get(route('admin.dj.setlists.builder.show', ['setlist' => $setlist->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('setlist.gig_id', $gig->id)
            ->where('setlist.items.0.id', $item->id)
            ->where('mixingRules.max_bpm_change', 3)
        );

    $requests = SongList::factory()->forGig($gig)->requests()->create();
    $this->get(route('admin.dj.setlists.builder.show', ['setlist' => $requests->id]))->assertNotFound();
});

test('building and saving need permission to manage setlists', function () {
    $song = playableSongs(1)->sole();
    $this->actingAs($this->createUserWithPermissions([DjPermission::ViewGigs]));

    $this->get(route('admin.dj.setlists.builder.show'))->assertForbidden();
    buildFrom([])->assertForbidden();
    saveSetWith(['song_ids' => [$song->id]])->assertForbidden();

    expect(SongList::query()->exists())->toBeFalse();
});

test('a set is built without saving it', function () {
    playableSongs(5);

    buildFrom(['minutes' => 11])
        ->assertOk()
        ->assertJsonCount(5, 'songs')
        ->assertJsonCount(4, 'mixes')
        ->assertJsonPath('mixes.0.rating', 'good')
        ->assertJsonPath('songs.1.starts_at', 130)
        ->assertJsonPath('length', 650)
        ->assertJsonPath('matching_count', 5)
        ->assertJsonPath('warnings', []);

    expect(SongList::query()->exists())->toBeFalse();
});

test('songs with several tags chosen match any, one of each kind, or all of them', function (string $match, int $expected) {
    [$afro, $amapiano] = SongTag::factory()->count(2)->create(['category' => SongTagCategory::Genre]);
    $beach = SongTag::factory()->create(['category' => SongTagCategory::Setting]);
    [$one, $two, $three, $four] = playableSongs(5)->all();
    tagSongs([$one, $two], $afro);
    tagSongs([$one, $three], $amapiano);
    tagSongs([$one, $two, $four], $beach);

    buildFrom(['tags' => [$afro->id, $amapiano->id, $beach->id], 'tag_match' => $match])
        ->assertOk()
        ->assertJsonPath('matching_count', $expected);
})->with([
    'any' => ['any', 4],
    'one of each kind' => ['each_kind', 2],
    'all' => ['all', 1],
]);

test('songs are narrowed down by BPM, playlist, artist and past gigs', function () {
    $fast = playableSongs(1, ['bpm' => 150])->sole();
    $cole = CanonicalArtist::factory()->create(['name' => 'J. Cole']);
    $together = CanonicalArtist::factory()->create(['name' => 'Miguel ft. J. Cole']);
    $solo = playableSongs(1, ['canonical_artist_id' => $cole->id])->sole();
    $collaboration = playableSongs(1, ['canonical_artist_id' => $together->id])->sole();
    $listed = playableSongs(1)->sole();
    $playlist = LibraryPlaylist::factory()->create();
    $playlist->tracks()->attach($listed->libraryTracks()->sole(), ['position' => 1]);
    $gig = Gig::factory()->create();
    HistoryPlay::factory()->for(HistorySession::factory()->create(['gig_id' => $gig->id]), 'session')->create(['library_track_id' => $solo->libraryTracks()->sole()->id]);

    $ids = fn (array $choices) => collect(buildFrom($choices)->assertOk()->json('songs'))->pluck('id')->sort()->values()->all();

    expect($ids(['bpm_min' => 140, 'bpm_max' => 160]))->toBe([$fast->id])
        ->and($ids(['playlists' => [$playlist->id]]))->toBe([$listed->id])
        ->and($ids(['artists' => [$cole->id]]))->toBe([$solo->id, $collaboration->id])
        ->and($ids(['artists' => [$cole->id], 'exclude_gigs' => [$gig->id]]))->toBe([$collaboration->id]);
});

test('hidden songs, and songs no longer in a library, are never picked', function () {
    $playable = playableSongs(1)->sole();
    playableSongs(1, ['hidden_from_requests_at' => now()]);
    CanonicalTrack::factory()->create(['bpm' => 120, 'key' => '8A']);

    buildFrom([])
        ->assertJsonPath('matching_count', 1)
        ->assertJsonPath('songs.0.id', $playable->id)
        ->assertJsonPath('warnings', [__('dj.setlists.builder.warnings.short')]);
});

test('it favours the most or least played songs, the same way each time', function () {
    $songs = playableSongs(12);
    $played = $songs->take(3);
    $session = HistorySession::factory()->create();

    foreach ($played as $song) {
        HistoryPlay::factory()->count(2)->for($session, 'session')->create(['library_track_id' => $song->libraryTracks()->sole()->id]);
    }

    $ids = fn (string $preference) => array_column(buildFrom(['preference' => $preference])->json('songs'), 'id');

    expect($ids('most_played'))->toEqualCanonicalizing($played->modelKeys())->toBe($ids('most_played'))
        ->and(array_intersect($ids('rarely_played'), $played->modelKeys()))->toBeEmpty()
        ->and($ids('rarely_played'))->toBe($ids('rarely_played'));
});

test('a fresh mix is different from one build to the next', function () {
    playableSongs(30);

    $sets = collect(range(1, 5))->map(fn () => implode(',', array_column(buildFrom(['preference' => 'fresh'])->json('songs'), 'id')));

    expect($sets->unique()->count())->toBeGreaterThan(1);
});

test('must plays and kept songs are always in the set, but only must plays are marked', function () {
    playableSongs(10);
    [$must, $kept, $first] = playableSongs(3)->all();

    $songs = collect(buildFrom(['must_play' => [$must->id], 'keep' => [$kept->id], 'start_song_id' => $first->id, 'song_count' => 5])->assertOk()->json('songs'));

    expect($songs)->toHaveCount(5)
        ->and($songs->first()['id'])->toBe($first->id)
        ->and($songs->pluck('id'))->toContain($must->id, $kept->id)
        ->and($songs->where('is_must_play', true)->pluck('id')->sort()->values()->all())->toBe([$must->id, $first->id]);
});

test('building from a setlist favours its maybes and never picks its do not plays', function () {
    $songs = playableSongs(20);
    $setlist = SongList::factory()->create();
    $maybes = $songs->slice(10, 2);
    $banned = $songs->first();
    $bannedArtist = CanonicalArtist::factory()->create(['name' => 'Oasis']);
    playableSongs(1, ['canonical_artist_id' => $bannedArtist->id]);

    foreach ($maybes as $song) {
        SongListItem::factory()->for($setlist)->create(['canonical_track_id' => $song->id, 'type' => SetlistSongType::Maybe]);
    }

    SongListItem::factory()->for($setlist)->create(['canonical_track_id' => $banned->id, 'type' => SetlistSongType::DoNotPlay]);
    SongListItem::factory()->for($setlist)->create(['canonical_track_id' => null, 'custom_artist' => 'oasis', 'custom_title' => null, 'type' => SetlistSongType::DoNotPlay]);

    $response = buildFrom(['setlist_id' => $setlist->id, 'song_count' => 4])->assertOk()->assertJsonPath('matching_count', 19);

    expect(array_column($response->json('songs'), 'id'))->toContain(...$maybes->modelKeys());

    buildFrom(['setlist_id' => $setlist->id, 'must_play' => [$banned->id]])->assertJsonValidationErrors('must_play');
});

test('a maybe that clashes isn\'t picked over songs that mix well', function () {
    playableSongs(10);
    $clash = playableSongs(1, ['bpm' => 95])->sole();
    $setlist = SongList::factory()->create();
    SongListItem::factory()->for($setlist)->create(['canonical_track_id' => $clash->id, 'type' => SetlistSongType::Maybe]);

    expect(array_column(buildFrom(['setlist_id' => $setlist->id])->json('songs'), 'id'))->not->toContain($clash->id);
});

test('what to build from is checked', function (array $choices, string $error) {
    buildFrom($choices)->assertJsonValidationErrors($error);
})->with([
    'BPMs the wrong way round' => [['bpm_min' => 130, 'bpm_max' => 120], 'bpm_max'],
    'an unknown tag' => [['tags' => [999]], 'tags.0'],
    'an unknown song' => [['must_play' => [999]], 'must_play.0'],
    'too long' => [['minutes' => 721], 'minutes'],
    'no length' => [['song_count' => null], 'minutes'],
    'a mixing rule' => [['mixing_rules' => ['max_bpm_change' => 0]], 'mixing_rules.max_bpm_change'],
]);

test('a set is saved as a new private setlist, in running order', function () {
    [$first, $second] = playableSongs(2)->all();
    $gig = Gig::factory()->create();

    saveSetWith([
        'gig_id' => $gig->id,
        'song_ids' => [$second->id, $first->id],
        'must_play' => [$first->id],
        'mixing_rules' => (new MixingRules(play_percent: 50))->toArray(),
    ])->assertRedirect(route('admin.dj.setlists.show', SongList::sole()));

    $setlist = SongList::sole();

    expect($setlist)->name->toBe('Built set')->gig_id->toBe($gig->id)->visibility->toBe(SongListVisibility::Private)
        ->and($setlist->mixingRules()->play_percent)->toBe(50)
        ->and($setlist->items->map(fn (SongListItem $item) => [$item->canonical_track_id, $item->type])->all())->toBe([
            [$second->id, SetlistSongType::Maybe],
            [$first->id, SetlistSongType::MustPlay],
        ]);
});

/**
 * A setlist with a must play that has a note, two maybes and a do not play, all public
 *
 * @return array{SongList, Collection<int, CanonicalTrack>}
 */
function weddingSetlist(): array
{
    $songs = playableSongs(4);
    $setlist = SongList::factory()->create(['name' => 'Wedding', 'visibility' => SongListVisibility::Public]);
    $types = [SetlistSongType::MustPlay, SetlistSongType::Maybe, SetlistSongType::Maybe, SetlistSongType::DoNotPlay];

    foreach ($types as $index => $type) {
        SongListItem::factory()->for($setlist)->create([
            'canonical_track_id' => $songs[$index]->id, 'type' => $type, 'position' => $index + 1, 'note' => $index === 0 ? 'First dance' : null,
        ]);
    }

    return [$setlist, $songs];
}

test('updating a setlist puts the set first, keeps notes and do not plays, and drops only what\'s removed', function () {
    [$setlist, $songs] = weddingSetlist();
    $new = playableSongs(1)->sole();
    [, $removed] = $setlist->items->all();

    saveSetWith([
        'save_to' => 'existing',
        'name' => null,
        'setlist_id' => $setlist->id,
        'song_ids' => [$new->id, $songs[0]->id],
        'must_play' => [$songs[0]->id],
        // A do not play can't be removed this way
        'remove_item_ids' => [$removed->id, $setlist->items->last()->id],
    ])->assertRedirect(route('admin.dj.setlists.show', $setlist));

    expect($setlist->fresh())->name->toBe('Wedding')->visibility->toBe(SongListVisibility::Public)
        ->and($setlist->items()->get()->map(fn (SongListItem $item) => [$item->canonical_track_id, $item->type, $item->note])->all())->toBe([
            [$new->id, SetlistSongType::Maybe, null],
            [$songs[0]->id, SetlistSongType::MustPlay, 'First dance'],
            [$songs[2]->id, SetlistSongType::Maybe, null],
            [$songs[3]->id, SetlistSongType::DoNotPlay, null],
        ]);
});

test('saving a set built from a setlist as a new one leaves the original alone', function () {
    [$setlist, $songs] = weddingSetlist();
    $before = $setlist->items()->get()->toArray();

    saveSetWith([
        'setlist_id' => $setlist->id,
        'song_ids' => [$songs[1]->id, $songs[0]->id],
        'must_play' => [$songs[0]->id],
        'remove_item_ids' => [$setlist->items[2]->id],
    ])->assertRedirect();

    $copy = SongList::query()->whereKeyNot($setlist->id)->sole();

    expect($setlist->items()->get()->toArray())->toBe($before)
        ->and($copy)->name->toBe('Built set')->visibility->toBe(SongListVisibility::Private)
        ->and($copy->items()->get()->map(fn (SongListItem $item) => [$item->canonical_track_id, $item->type, $item->note])->all())->toBe([
            [$songs[1]->id, SetlistSongType::Maybe, null],
            [$songs[0]->id, SetlistSongType::MustPlay, 'First dance'],
            [$songs[3]->id, SetlistSongType::DoNotPlay, null],
        ]);
});

test('updating needs a setlist, and a new one needs a name', function () {
    $song = playableSongs(1)->sole();
    $requests = SongList::factory()->forGig(Gig::factory()->create())->requests()->create();

    saveSetWith(['save_to' => 'existing', 'song_ids' => [$song->id]])->assertSessionHasErrors('setlist_id');
    saveSetWith(['save_to' => 'existing', 'setlist_id' => $requests->id, 'song_ids' => [$song->id]])->assertSessionHasErrors('setlist_id');
    saveSetWith(['name' => '', 'song_ids' => [$song->id]])->assertSessionHasErrors('name');
    saveSetWith(['song_ids' => []])->assertSessionHasErrors('song_ids');
});
