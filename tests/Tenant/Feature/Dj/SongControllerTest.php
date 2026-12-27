<?php

use App\Enums\Dj\MusicalKey;
use App\Enums\TenantModule;
use App\Models\Dj\CanonicalArtist;
use App\Models\Dj\CanonicalMerge;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\HistoryPlay;
use App\Models\Dj\Library;
use App\Models\Dj\LibraryArtist;
use App\Models\Dj\LibraryTrack;
use App\Models\Dj\SongListItem;
use App\Services\Authorisation\Enums\DjPermission;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->actingAs($this->createUserWithPermissions([DjPermission::ViewLibrary, DjPermission::ManageLibrary]));
});

/**
 * @param  array<string, mixed>  $query
 * @return list<string>
 */
function listedSongs(mixed $test, array $query = []): array
{
    $titles = [];

    $test->get(route('admin.dj.songs.index', $query))
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$titles) {
            $page->component('admin/dj/song/Index');
            $titles = array_column($page->toArray()['props']['songs']['data'], 'title');
        });

    return $titles;
}

test('songs are listed with their artist and how many libraries they are in', function () {
    $artist = CanonicalArtist::factory()->create(['name' => 'Bicep']);
    $glue = CanonicalTrack::factory()->create(['title' => 'Glue', 'canonical_artist_id' => $artist->id]);
    LibraryTrack::factory()->for(Library::factory())->create(['canonical_track_id' => $glue->id]);
    LibraryTrack::factory()->for(Library::factory())->create(['canonical_track_id' => $glue->id]);

    $this->get(route('admin.dj.songs.index', ['filter' => ['search' => 'bicep']]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('songs.data', 1)
            ->where('songs.data.0.title', 'Glue')
            ->where('songs.data.0.artist.name', 'Bicep')
            ->where('songs.data.0.library_tracks_count', 2)
            ->where('songs.data.0.libraries_count', 2)
            ->where('songs.data.0.url', route('admin.dj.songs.show', $glue))
            ->where('canManage', true)
        );
});

test('songs can be filtered by verified, shared, orphaned, key and artist', function () {
    $artist = CanonicalArtist::factory()->create();
    $verified = CanonicalTrack::factory()->verified()->create(['title' => 'Verified', 'key' => MusicalKey::AMinor, 'canonical_artist_id' => $artist->id]);
    $shared = CanonicalTrack::factory()->create(['title' => 'Shared', 'key' => MusicalKey::CMajor]);
    $orphan = CanonicalTrack::factory()->create(['title' => 'Orphan', 'key' => MusicalKey::CMajor]);
    LibraryTrack::factory()->create(['canonical_track_id' => $verified->id]);
    LibraryTrack::factory()->create(['canonical_track_id' => $shared->id]);
    LibraryTrack::factory()->create(['canonical_track_id' => $shared->id]);
    LibraryTrack::factory()->missing()->create(['canonical_track_id' => $orphan->id]);

    expect(listedSongs($this, ['filter' => ['verified' => 'yes']]))->toBe(['Verified'])
        ->and(listedSongs($this, ['filter' => ['verified' => 'no']]))->toBe(['Orphan', 'Shared'])
        ->and(listedSongs($this, ['filter' => ['shared' => '1']]))->toBe(['Shared'])
        ->and(listedSongs($this, ['filter' => ['orphaned' => '1']]))->toBe(['Orphan'])
        ->and(listedSongs($this, ['filter' => ['key' => '8B']]))->toBe(['Orphan', 'Shared'])
        ->and(listedSongs($this, ['filter' => ['artist_id' => $artist->id]]))->toBe(['Verified']);
});

test('songs can be filtered by length in minutes, leaving out those of unknown length', function () {
    CanonicalTrack::factory()->create(['title' => 'Intro', 'duration' => 45]);
    CanonicalTrack::factory()->create(['title' => 'Edit', 'duration' => 210]);
    CanonicalTrack::factory()->create(['title' => 'Extended', 'duration' => 420]);
    CanonicalTrack::factory()->create(['title' => 'Unknown', 'duration' => null]);

    expect(listedSongs($this, ['filter' => ['duration_min' => '3.5']]))->toBe(['Edit', 'Extended'])
        ->and(listedSongs($this, ['filter' => ['duration_max' => '3.5']]))->toBe(['Edit', 'Intro'])
        ->and(listedSongs($this, ['filter' => ['duration_min' => '1', 'duration_max' => '5']]))->toBe(['Edit']);
});

test('the song length filter is validated', function (array $filter, string $error) {
    $this->get(route('admin.dj.songs.index', ['filter' => $filter]))->assertSessionHasErrors($error);
})->with([
    'a range the wrong way round' => [['duration_min' => 5, 'duration_max' => 3], 'filter.duration_max'],
    'a negative length' => [['duration_min' => -1], 'filter.duration_min'],
]);

test('a song shows its library tracks, combined play history and merge history', function () {
    $song = CanonicalTrack::factory()->create(['title' => 'Glue']);
    $home = LibraryTrack::factory()->for(Library::factory()->create(['name' => 'Home']))->create(['canonical_track_id' => $song->id]);
    $laptop = LibraryTrack::factory()->for(Library::factory()->create(['name' => 'Laptop']))->create(['canonical_track_id' => $song->id]);
    HistoryPlay::factory()->create(['library_track_id' => $home->id]);
    HistoryPlay::factory()->create(['library_track_id' => $laptop->id]);
    CanonicalMerge::query()->create(['record' => 'track', 'action' => 'merge', 'target_id' => $song->id, 'target_name' => 'Glue', 'source_id' => 999, 'source_name' => 'Glu', 'moved_count' => 1]);
    CanonicalMerge::query()->create(['record' => 'track', 'action' => 'merge', 'target_id' => 555, 'target_name' => 'Other', 'source_id' => 556, 'source_name' => 'Another', 'moved_count' => 1]);

    $this->get(route('admin.dj.songs.show', $song))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/dj/song/Show')
            ->where('song.title', 'Glue')
            ->has('libraryTracks.data', 2)
            ->where('playsCount', 2)
            ->has('merges.data', 1)
            ->where('merges.data.0.source_name', 'Glu')
        );
});

test('a song has an edit page with its details and the keys to choose from', function () {
    $artist = CanonicalArtist::factory()->create(['name' => 'Bicep']);
    $song = CanonicalTrack::factory()->create(['title' => 'Glue', 'canonical_artist_id' => $artist->id, 'key' => MusicalKey::FSharpMinor]);

    $this->get(route('admin.dj.songs.edit', $song))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/dj/song/Edit')
            ->where('song.title', 'Glue')
            ->where('song.artist.name', 'Bicep')
            ->where('song.key.value', '11A')
            ->has('keys', count(MusicalKey::cases()))
        );
});

test('editing a song saves its details and verifies it', function () {
    $artist = CanonicalArtist::factory()->create();
    $song = CanonicalTrack::factory()->create(['title' => 'Glue (Dirty)']);

    $this->patch(route('admin.dj.songs.update', $song), [
        'title' => 'Glue',
        'canonical_artist_id' => $artist->id,
        'bpm' => 129.5,
        'key' => '11A',
        'duration' => '4:29',
    ])->assertRedirect(route('admin.dj.songs.show', $song))->assertSessionHas('success', __('dj.songs.flash.updated'));

    expect($song->fresh())
        ->title->toBe('Glue')
        ->match_key->toBe('glue')
        ->canonical_artist_id->toBe($artist->id)
        ->bpm->toBe('129.50')
        ->key->toBe(MusicalKey::FSharpMinor)
        ->duration->toBe(269)
        ->and($song->fresh()->isVerified())->toBeTrue();
});

test('song edits are validated', function (array $data, string $error) {
    $song = CanonicalTrack::factory()->create();

    $this->patch(route('admin.dj.songs.update', $song), ['title' => 'Glue', ...$data])->assertSessionHasErrors($error);
})->with([
    'no title' => [['title' => ''], 'title'],
    'a length that is not minutes and seconds' => [['duration' => '269'], 'duration'],
    'too many seconds' => [['duration' => '4:75'], 'duration'],
    'an unknown key' => [['key' => '13A'], 'key'],
    'an artist that does not exist' => [['canonical_artist_id' => 999], 'canonical_artist_id'],
]);

test('cleaning up deletes songs and artists nothing links to, but keeps verified ones', function () {
    $linked = CanonicalTrack::factory()->create();
    LibraryTrack::factory()->create(['canonical_track_id' => $linked->id]);
    $orphan = CanonicalTrack::factory()->create();
    $verifiedOrphan = CanonicalTrack::factory()->verified()->create();
    $artistInUse = CanonicalArtist::factory()->create();
    LibraryTrack::factory()->for(LibraryArtist::factory()->for($artistInUse, 'canonicalArtist'), 'artist')->create();
    $orphanArtist = CanonicalArtist::factory()->create();

    $this->post(route('admin.dj.songs.cleanup'))->assertRedirect();

    expect($linked->fresh())->not->toBeNull()
        ->and($orphan->fresh())->toBeNull()
        ->and($verifiedOrphan->fresh())->not->toBeNull()
        ->and($artistInUse->fresh())->not->toBeNull()
        ->and($orphanArtist->fresh())->toBeNull();
});

test('cleaning up deletes exactly the songs it counted, with their missing library tracks and artists', function () {
    $artist = CanonicalArtist::factory()->create();
    $libraryArtist = LibraryArtist::factory()->for($artist, 'canonicalArtist')->create();
    $gone = CanonicalTrack::factory()->for($artist, 'artist')->create();
    $goneTrack = LibraryTrack::factory()->missing()->for($libraryArtist, 'artist')->create(['canonical_track_id' => $gone->id]);
    $artistWithoutTracks = LibraryArtist::factory()->for(CanonicalArtist::factory(), 'canonicalArtist')->create()->canonicalArtist;

    $this->get(route('admin.dj.songs.index'))->assertInertia(fn (Assert $page) => $page->where('removableCount', 1));
    $this->post(route('admin.dj.songs.cleanup'))->assertRedirect();

    expect($gone->fresh())->toBeNull()
        ->and($goneTrack->fresh())->toBeNull()
        ->and($artist->fresh())->toBeNull()
        ->and($libraryArtist->fresh())->toBeNull()
        ->and($artistWithoutTracks->fresh())->toBeNull();

    $this->get(route('admin.dj.songs.index'))->assertInertia(fn (Assert $page) => $page->where('removableCount', 0));
});

test('cleaning up keeps songs missing from a library that are still needed, and does not count them', function (Closure $need) {
    $artist = CanonicalArtist::factory()->create();
    $song = CanonicalTrack::factory()->for($artist, 'artist')->create();
    $track = LibraryTrack::factory()->missing()
        ->for(LibraryArtist::factory()->for($artist, 'canonicalArtist'), 'artist')
        ->create(['canonical_track_id' => $song->id]);
    $need($song, $track);

    $this->get(route('admin.dj.songs.index'))->assertInertia(fn (Assert $page) => $page->where('removableCount', 0));
    $this->post(route('admin.dj.songs.cleanup'))->assertRedirect();

    expect($song->fresh())->not->toBeNull()
        ->and($track->fresh())->not->toBeNull()
        ->and($artist->fresh())->not->toBeNull();
})->with([
    'played from the library' => [fn (CanonicalTrack $song, LibraryTrack $track) => HistoryPlay::factory()->create(['library_track_id' => $track->id])],
    'played by hand' => [fn (CanonicalTrack $song) => HistoryPlay::factory()->create(['canonical_track_id' => $song->id])],
    'on a setlist' => [fn (CanonicalTrack $song) => SongListItem::factory()->create(['canonical_track_id' => $song->id])],
    'verified' => [fn (CanonicalTrack $song) => $song->update(['verified_at' => now()])],
    'still in another library' => [fn (CanonicalTrack $song) => LibraryTrack::factory()->create(['canonical_track_id' => $song->id])],
]);

test('a song in no library can be deleted with its plays, setlist places and requests', function () {
    $artist = CanonicalArtist::factory()->create();
    $song = CanonicalTrack::factory()->for($artist, 'artist')->verified()->create();
    $track = LibraryTrack::factory()->missing()
        ->for(LibraryArtist::factory()->for($artist, 'canonicalArtist'), 'artist')
        ->create(['canonical_track_id' => $song->id]);
    $played = HistoryPlay::factory()->create(['library_track_id' => $track->id]);
    $otherPlay = HistoryPlay::factory()->create(['history_session_id' => $played->history_session_id]);
    $addedByHand = HistoryPlay::factory()->create(['canonical_track_id' => $song->id]);
    $emptiedSession = $addedByHand->session;
    $setlistItem = SongListItem::factory()->create(['canonical_track_id' => $song->id]);
    $otherItem = SongListItem::factory()->create(['song_list_id' => $setlistItem->song_list_id, 'canonical_track_id' => CanonicalTrack::factory()]);

    $this->get(route('admin.dj.songs.show', $song))->assertInertia(fn (Assert $page) => $page
        ->where('song.is_in_library', false)
        ->where('playsCount', 2)
        ->where('deleteCounts', ['plays' => 2, 'setlists' => 1, 'requests' => 0, 'tags' => 0]));

    $this->delete(route('admin.dj.songs.destroy', $song))->assertRedirect(route('admin.dj.songs.index'));

    foreach ([$song, $track, $played, $addedByHand, $emptiedSession, $setlistItem, $artist] as $deleted) {
        expect($deleted->fresh())->toBeNull();
    }

    expect($otherPlay->fresh())->not->toBeNull()
        ->and($played->session->fresh())->not->toBeNull()
        ->and($otherItem->fresh())->not->toBeNull();
});

test('deleting a song keeps its artist when they have other songs or are verified', function (Closure $makeArtist) {
    $artist = $makeArtist();
    $song = CanonicalTrack::factory()->for($artist, 'artist')->create();

    $this->delete(route('admin.dj.songs.destroy', $song))->assertRedirect();

    expect($song->fresh())->toBeNull()
        ->and($artist->fresh())->not->toBeNull();
})->with([
    'another song' => [fn () => CanonicalTrack::factory()->for(CanonicalArtist::factory(), 'artist')->create()->artist],
    'verified' => [fn () => CanonicalArtist::factory()->verified()->create()],
]);

test('a song still in a library cannot be deleted', function () {
    $song = CanonicalTrack::factory()->create();
    LibraryTrack::factory()->missing()->create(['canonical_track_id' => $song->id]);
    $present = LibraryTrack::factory()->create(['canonical_track_id' => $song->id]);

    $this->get(route('admin.dj.songs.show', $song))->assertInertia(fn (Assert $page) => $page
        ->where('song.is_in_library', true)
        ->where('deleteCounts', null));
    $this->delete(route('admin.dj.songs.destroy', $song))->assertUnprocessable();

    expect($song->fresh())->not->toBeNull()
        ->and($present->fresh())->not->toBeNull();
});

test('several songs can be deleted at once, keeping those still in a library', function () {
    $artist = CanonicalArtist::factory()->create();
    [$first, $second, $inLibrary, $notSelected] = CanonicalTrack::factory()->count(4)->create();
    $first->update(['canonical_artist_id' => $artist->id]);
    $second->update(['canonical_artist_id' => $artist->id]);
    LibraryTrack::factory()->create(['canonical_track_id' => $inLibrary->id]);
    $missingTrack = LibraryTrack::factory()->missing()->create(['canonical_track_id' => $second->id]);
    $plays = [
        HistoryPlay::factory()->create(['canonical_track_id' => $first->id]),
        HistoryPlay::factory()->create(['library_track_id' => $missingTrack->id]),
    ];
    $keptPlay = HistoryPlay::factory()->create(['canonical_track_id' => $inLibrary->id]);
    // Both on the same setlist, so it's counted once
    $firstItem = SongListItem::factory()->create(['canonical_track_id' => $first->id]);
    $secondItem = SongListItem::factory()->create(['song_list_id' => $firstItem->song_list_id, 'canonical_track_id' => $second->id]);
    $data = ['song_ids' => [$first->id, $second->id, $inLibrary->id]];

    $this->postJson(route('admin.dj.songs.bulk.delete-preview'), $data)->assertOk()->assertExactJson([
        'deletable' => 2,
        'kept' => 1,
        'counts' => ['plays' => 2, 'setlists' => 1, 'requests' => 0, 'tags' => 0],
    ]);
    expect($first->fresh())->not->toBeNull();

    $this->post(route('admin.dj.songs.bulk.delete'), $data)
        ->assertRedirect()
        ->assertSessionHas('success', '2 songs deleted. 1 song is still in a library, so it was kept.');

    foreach ([$first, $second, $missingTrack, ...$plays, $firstItem, $secondItem, $artist] as $deleted) {
        expect($deleted->fresh())->toBeNull();
    }

    foreach ([$inLibrary, $keptPlay, $notSelected] as $kept) {
        expect($kept->fresh())->not->toBeNull();
    }
});

test('deleting only songs still in a library deletes nothing and says why', function () {
    $song = LibraryTrack::factory()->for(CanonicalTrack::factory(), 'canonicalTrack')->create()->canonicalTrack;

    $this->post(route('admin.dj.songs.bulk.delete'), ['song_ids' => [$song->id]])
        ->assertRedirect()
        ->assertSessionMissing('success')
        ->assertSessionHas('error', '1 song is still in a library, so it was kept.');

    expect($song->fresh())->not->toBeNull();
});

test('bulk deleting is validated', function (array $songIds, string $error) {
    $this->post(route('admin.dj.songs.bulk.delete'), ['song_ids' => $songIds])->assertSessionHasErrors($error);
})->with([
    'no songs' => [[], 'song_ids'],
    'more than a page shows' => [range(1, 101), 'song_ids'],
    'a song that does not exist' => [[999999], 'song_ids.0'],
]);

test('the list still opens when filtered by an artist deleted with their last song', function () {
    $song = CanonicalTrack::factory()->for(CanonicalArtist::factory(), 'artist')->create();
    $list = route('admin.dj.songs.index', ['filter' => ['artist_id' => $song->canonical_artist_id]]);

    $this->from($list)->post(route('admin.dj.songs.bulk.delete'), ['song_ids' => [$song->id]])->assertRedirect($list);

    $this->get($list)->assertOk()->assertInertia(fn (Assert $page) => $page->has('songs.data', 0)->where('artist', null));
});

test('users who can only view the library can browse songs but not change them', function () {
    $this->actingAs($this->createUserWithPermissions([DjPermission::ViewLibrary]));
    $song = CanonicalTrack::factory()->create(['title' => 'Glue']);

    $this->get(route('admin.dj.songs.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('canManage', false));
    $this->get(route('admin.dj.songs.show', $song))->assertOk()->assertInertia(fn (Assert $page) => $page->where('canManage', false));
    $this->get(route('admin.dj.songs.edit', $song))->assertForbidden();
    $this->patch(route('admin.dj.songs.update', $song), ['title' => 'Changed'])->assertForbidden();
    $this->post(route('admin.dj.songs.cleanup'))->assertForbidden();
    $this->delete(route('admin.dj.songs.destroy', $song))->assertForbidden();
    $this->post(route('admin.dj.songs.bulk.delete-preview'), ['song_ids' => [$song->id]])->assertForbidden();
    $this->post(route('admin.dj.songs.bulk.delete'), ['song_ids' => [$song->id]])->assertForbidden();

    expect($song->fresh()->title)->toBe('Glue');
});

test('songs are not found without library permissions or the DJ module', function () {
    $song = CanonicalTrack::factory()->create();

    $this->actingAs($this->createUserWithPermissions([]));
    $this->get(route('admin.dj.songs.index'))->assertForbidden();
    $this->get(route('admin.dj.songs.show', $song))->assertForbidden();

    tenant()->update(['modules' => [TenantModule::Cms]]);
    $this->get(route('admin.dj.songs.index'))->assertNotFound();
});
