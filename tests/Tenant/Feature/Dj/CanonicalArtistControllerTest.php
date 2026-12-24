<?php

use App\Enums\TenantModule;
use App\Models\Dj\CanonicalArtist;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\HistoryPlay;
use App\Models\Dj\LibraryArtist;
use App\Models\Dj\LibraryTrack;
use App\Models\Dj\SongListItem;
use App\Services\Authorisation\Enums\DjPermission;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->actingAs($this->createUserWithPermissions([DjPermission::ViewLibrary, DjPermission::ManageLibrary]));
});

test('artists are listed with their song and library artist counts', function () {
    $bicep = CanonicalArtist::factory()->create(['name' => 'Bicep']);
    CanonicalTrack::factory()->count(2)->create(['canonical_artist_id' => $bicep->id]);
    LibraryTrack::factory()->for(LibraryArtist::factory()->for($bicep, 'canonicalArtist'), 'artist')->create();
    $avalon = CanonicalArtist::factory()->create(['name' => 'Avalon Emerson']);
    // Only in an older import, so not in any library now
    LibraryTrack::factory()->missing()->for(LibraryArtist::factory()->for($avalon, 'canonicalArtist'), 'artist')->create();

    $this->get(route('admin.dj.canonical-artists.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/dj/canonical-artist/Index')
            ->where('artists.data.0.name', 'Avalon Emerson')
            ->where('artists.data.1.name', 'Bicep')
            ->where('artists.data.1.tracks_count', 2)
            ->where('artists.data.1.library_artists_count', 1)
        );

    $this->get(route('admin.dj.canonical-artists.index', ['filter' => ['orphaned' => '1']]))
        ->assertInertia(fn (Assert $page) => $page->has('artists.data', 1)->where('artists.data.0.name', 'Avalon Emerson'));

    $this->get(route('admin.dj.canonical-artists.index', ['sort' => '-tracks_count']))
        ->assertInertia(fn (Assert $page) => $page->where('artists.data.0.name', 'Bicep'));
});

test('an artist shows their songs and library artists', function () {
    $artist = CanonicalArtist::factory()->create(['name' => 'Bicep']);
    CanonicalTrack::factory()->create(['title' => 'Glue', 'canonical_artist_id' => $artist->id]);
    LibraryArtist::factory()->create(['name' => 'BICEP', 'canonical_artist_id' => $artist->id]);

    $this->get(route('admin.dj.canonical-artists.show', $artist))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/dj/canonical-artist/Show')
            ->where('artist.name', 'Bicep')
            ->where('songs.0.title', 'Glue')
            ->where('songsCount', 1)
            ->where('libraryArtists.0.name', 'BICEP')
            ->where('canManage', true)
        );
});

test('an artist has an edit page with their name', function () {
    $artist = CanonicalArtist::factory()->create(['name' => 'Bicep']);

    $this->get(route('admin.dj.canonical-artists.edit', $artist))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/dj/canonical-artist/Edit')
            ->where('artist.name', 'Bicep')
            ->where('artist.is_verified', false)
        );
});

test('renaming an artist verifies it', function () {
    $artist = CanonicalArtist::factory()->create(['name' => 'Bicep ft. Clara La San']);

    $this->patch(route('admin.dj.canonical-artists.update', $artist), ['name' => 'Bicep'])
        ->assertRedirect(route('admin.dj.canonical-artists.show', $artist));

    expect($artist->fresh())->name->toBe('Bicep')->match_key->toBe('bicep')
        ->and($artist->fresh()->isVerified())->toBeTrue();

    $this->patch(route('admin.dj.canonical-artists.update', $artist), ['name' => ''])->assertSessionHasErrors('name');
});

test('an artist can be verified and unverified', function () {
    $artist = CanonicalArtist::factory()->create();

    $this->patch(route('admin.dj.canonical-artists.verify', $artist), ['verified' => true]);
    expect($artist->fresh()->isVerified())->toBeTrue();

    $this->patch(route('admin.dj.canonical-artists.verify', $artist), ['verified' => false]);
    expect($artist->fresh()->isVerified())->toBeFalse();
});

test('artists can be searched, leaving one out', function () {
    $self = CanonicalArtist::factory()->create(['name' => 'Bicep']);
    CanonicalArtist::factory()->create(['name' => 'Bicep & Clara']);
    CanonicalArtist::factory()->create(['name' => 'Drake']);

    $this->getJson(route('admin.dj.canonical-artists.search', ['search' => 'bicep', 'except' => $self->id]))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Bicep & Clara');
});

test('an artist in no library can be deleted with their songs and what goes with those', function () {
    $artist = CanonicalArtist::factory()->verified()->create();
    [$played, $onSetlist] = CanonicalTrack::factory()->count(2)->for($artist, 'artist')->create();
    $libraryArtist = LibraryArtist::factory()->for($artist, 'canonicalArtist')->create();
    $missing = LibraryTrack::factory()->missing()->for($libraryArtist, 'artist')->create(['canonical_track_id' => $played->id]);
    $play = HistoryPlay::factory()->create(['library_track_id' => $missing->id]);
    $item = SongListItem::factory()->create(['canonical_track_id' => $onSetlist->id]);
    $otherSong = CanonicalTrack::factory()->for(CanonicalArtist::factory(), 'artist')->create();

    $this->get(route('admin.dj.canonical-artists.show', $artist))->assertInertia(fn (Assert $page) => $page
        ->where('deleteCounts', ['songs' => 2, 'plays' => 1, 'setlists' => 1, 'requests' => 0, 'tags' => 0]));

    $this->delete(route('admin.dj.canonical-artists.destroy', $artist))
        ->assertRedirect(route('admin.dj.canonical-artists.index'))
        ->assertSessionHas('success', 'Artist deleted.');

    foreach ([$artist, $played, $onSetlist, $libraryArtist, $missing, $play, $item] as $deleted) {
        expect($deleted->fresh())->toBeNull();
    }

    expect($otherSong->fresh())->not->toBeNull()
        ->and($otherSong->artist->fresh())->not->toBeNull();
});

test('an artist still in a library cannot be deleted', function (Closure $addToLibrary) {
    $artist = CanonicalArtist::factory()->create();
    $song = CanonicalTrack::factory()->for($artist, 'artist')->create();
    $addToLibrary($artist, $song);

    $this->get(route('admin.dj.canonical-artists.show', $artist))->assertInertia(fn (Assert $page) => $page->where('deleteCounts', null));
    $this->delete(route('admin.dj.canonical-artists.destroy', $artist))->assertUnprocessable();

    expect($artist->fresh())->not->toBeNull()
        ->and($song->fresh())->not->toBeNull();
})->with([
    'through a song' => [fn (CanonicalArtist $artist, CanonicalTrack $song) => LibraryTrack::factory()->create(['canonical_track_id' => $song->id])],
    'through a library artist' => [fn (CanonicalArtist $artist) => LibraryTrack::factory()->for(LibraryArtist::factory()->for($artist, 'canonicalArtist'), 'artist')->create()],
]);

test('deleting an artist keeps another artist\'s song and its missing track', function () {
    $artist = CanonicalArtist::factory()->create();
    $libraryArtist = LibraryArtist::factory()->for($artist, 'canonicalArtist')->create();
    $otherSong = CanonicalTrack::factory()->for(CanonicalArtist::factory(), 'artist')->create();
    $track = LibraryTrack::factory()->missing()->for($libraryArtist, 'artist')->create(['canonical_track_id' => $otherSong->id]);

    $this->delete(route('admin.dj.canonical-artists.destroy', $artist))->assertRedirect();

    expect($artist->fresh())->toBeNull()
        ->and($otherSong->fresh())->not->toBeNull()
        ->and($track->fresh()->library_artist_id)->toBe($libraryArtist->id);
});

test('several artists can be deleted at once, keeping those still in a library', function () {
    [$first, $second, $inLibrary, $notSelected] = CanonicalArtist::factory()->count(4)->create();
    $song = CanonicalTrack::factory()->for($first, 'artist')->create();
    LibraryTrack::factory()->for(LibraryArtist::factory()->for($inLibrary, 'canonicalArtist'), 'artist')->create();
    $data = ['artist_ids' => [$first->id, $second->id, $inLibrary->id]];

    $this->postJson(route('admin.dj.canonical-artists.bulk.delete-preview'), $data)->assertOk()->assertExactJson([
        'deletable' => 2,
        'kept' => 1,
        'counts' => ['songs' => 1, 'plays' => 0, 'setlists' => 0, 'requests' => 0, 'tags' => 0],
    ]);
    expect($first->fresh())->not->toBeNull();

    $this->post(route('admin.dj.canonical-artists.bulk.delete'), $data)
        ->assertRedirect()
        ->assertSessionHas('success', '2 artists deleted. 1 artist is still in a library, so they were kept.');

    expect($first->fresh())->toBeNull()
        ->and($second->fresh())->toBeNull()
        ->and($song->fresh())->toBeNull()
        ->and($inLibrary->fresh())->not->toBeNull()
        ->and($notSelected->fresh())->not->toBeNull();

    $this->post(route('admin.dj.canonical-artists.bulk.delete'), ['artist_ids' => [$inLibrary->id]])
        ->assertSessionHas('error', '1 artist is still in a library, so they were kept.');
});

test('bulk deleting artists is validated', function (array $artistIds, string $error) {
    $this->post(route('admin.dj.canonical-artists.bulk.delete'), ['artist_ids' => $artistIds])->assertSessionHasErrors($error);
})->with([
    'no artists' => [[], 'artist_ids'],
    'more than a page shows' => [range(1, 101), 'artist_ids'],
    'an artist that does not exist' => [[999999], 'artist_ids.0'],
]);

test('users who can only view the library cannot change artists', function () {
    $this->actingAs($this->createUserWithPermissions([DjPermission::ViewLibrary]));
    $artist = CanonicalArtist::factory()->create(['name' => 'Bicep']);

    $this->get(route('admin.dj.canonical-artists.show', $artist))->assertInertia(fn (Assert $page) => $page->where('canManage', false));
    $this->get(route('admin.dj.canonical-artists.edit', $artist))->assertForbidden();
    $this->patch(route('admin.dj.canonical-artists.update', $artist), ['name' => 'Changed'])->assertForbidden();
    $this->patch(route('admin.dj.canonical-artists.verify', $artist), ['verified' => true])->assertForbidden();
    $this->delete(route('admin.dj.canonical-artists.destroy', $artist))->assertForbidden();
    $this->post(route('admin.dj.canonical-artists.bulk.delete-preview'), ['artist_ids' => [$artist->id]])->assertForbidden();
    $this->post(route('admin.dj.canonical-artists.bulk.delete'), ['artist_ids' => [$artist->id]])->assertForbidden();

    expect($artist->fresh()->name)->toBe('Bicep');
});

test('artists are not found without library permissions or the DJ module', function () {
    $this->actingAs($this->createUserWithPermissions([]));
    $this->get(route('admin.dj.canonical-artists.index'))->assertForbidden();
    $this->getJson(route('admin.dj.canonical-artists.search'))->assertForbidden();

    tenant()->update(['modules' => [TenantModule::Cms]]);
    $this->get(route('admin.dj.canonical-artists.index'))->assertNotFound();
});
