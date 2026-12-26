<?php

use App\Enums\Dj\SongTagCategory;
use App\Enums\TenantModule;
use App\Models\Dj\CanonicalArtist;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\HistoryPlay;
use App\Models\Dj\HistorySession;
use App\Models\Dj\Library;
use App\Models\Dj\LibraryPlaylist;
use App\Models\Dj\LibraryTrack;
use App\Models\Dj\SongTag;
use App\Models\Dj\SongTagAssignment;
use App\Services\Authorisation\Enums\DjPermission;
use App\Services\Dj\SongExporter;

beforeEach(function () {
    $this->actingAs($this->createUserWithPermissions([DjPermission::ViewLibrary]));
});

test('the library downloads as a JSON file with everything about each song', function () {
    $this->travelTo('2026-12-26 10:00:00');
    $song = CanonicalTrack::factory()->for(CanonicalArtist::factory()->create(['name' => 'Beyoncé']), 'artist')
        ->create(['title' => 'Halo', 'bpm' => 120.5, 'key' => '8A', 'duration' => 200]);
    $track = LibraryTrack::factory()->create(['canonical_track_id' => $song->id, 'play_count' => 7]);
    LibraryPlaylist::factory()->for($track->library)->withTracks($track)->create(['name' => 'Weddings']);

    // The levels are already there, as they're the same for everyone
    $energy = SongTag::query()->where('category', SongTagCategory::Energy)->where('name', '4')->sole();
    $genre = SongTag::factory()->create(['category' => SongTagCategory::Genre, 'name' => 'Slow Pop']);

    foreach ([$energy, $genre] as $tag) {
        SongTagAssignment::factory()->create(['canonical_track_id' => $song->id, 'song_tag_id' => $tag->id]);
    }

    $response = $this->get(route('admin.dj.songs.export'))
        ->assertOk()
        ->assertDownload('songs-2026-12-26.json')
        ->assertExactJson([
            'format' => 'lxst-songs',
            'version' => 1,
            'exported_at' => '2026-12-26T10:00:00Z',
            'count' => 1,
            'songs' => [[
                'id' => $song->id,
                'title' => 'Halo',
                'artist' => 'Beyoncé',
                'bpm' => 120.5,
                'key' => '8A',
                'duration' => 200,
                'energy' => 4,
                'tags' => ['genre' => ['Slow Pop'], 'mood' => [], 'moment' => [], 'setting' => [], 'general' => []],
                'playlists' => ['Weddings'],
                'plays' => 0,
                'last_played_at' => null,
                'rekordbox_plays' => 7,
                'is_hidden_from_requests' => false,
                'copies' => [],
            ]],
        ]);

    expect($response->getContent())->toContain('Beyoncé');
});

test('plays count once each, however they were recorded', function () {
    $song = CanonicalTrack::factory()->create();
    $track = LibraryTrack::factory()->create(['canonical_track_id' => $song->id]);
    HistoryPlay::factory()->create(['library_track_id' => $track->id, 'played_at' => '2026-05-01 22:00:00']);
    HistoryPlay::factory()->create(['canonical_track_id' => $song->id, 'played_at' => '2026-06-01 23:30:00']);
    // Covered by an import, so its plays are already counted
    $superseded = HistorySession::factory()->create(['is_superseded' => true]);
    HistoryPlay::factory()->for($superseded, 'session')->create(['canonical_track_id' => $song->id, 'played_at' => '2026-07-01 23:30:00']);

    $this->get(route('admin.dj.songs.export'))
        ->assertJsonPath('songs.0.plays', 2)
        ->assertJsonPath('songs.0.last_played_at', '2026-06-01T23:30:00Z');
});

test('a song with several copies lists them, the most played first', function () {
    $song = CanonicalTrack::factory()->create();
    $library = Library::factory()->create(['name' => 'Laptop']);
    [$original, $intro] = [
        LibraryTrack::factory()->for($library)->create(['canonical_track_id' => $song->id, 'title' => 'Halo', 'play_count' => 1, 'duration' => 240, 'location' => '/Music/halo.mp3', 'service' => null]),
        LibraryTrack::factory()->for($library)->create(['canonical_track_id' => $song->id, 'title' => 'Halo (Intro)', 'play_count' => 5, 'duration' => 260, 'location' => '/Music/halo-intro.mp3', 'service' => null]),
    ];
    LibraryTrack::factory()->for($library)->create(['canonical_track_id' => $song->id, 'missing_since' => now(), 'location' => '/Music/old.mp3', 'service' => null]);

    $this->get(route('admin.dj.songs.export'))
        ->assertJsonPath('songs.0.rekordbox_plays', 6)
        ->assertJsonPath('songs.0.copies', [
            ['id' => $intro->id, 'title' => 'Halo (Intro)', 'service' => null, 'duration' => 260, 'rekordbox_plays' => 5, 'library' => 'Laptop'],
            ['id' => $original->id, 'title' => 'Halo', 'service' => null, 'duration' => 240, 'rekordbox_plays' => 1, 'library' => 'Laptop'],
        ]);
});

test('hidden songs are marked, unanalysed ones have no BPM, and those no longer in a library are left out', function () {
    $hidden = CanonicalTrack::factory()->create(['hidden_from_requests_at' => now(), 'bpm' => 0]);
    LibraryTrack::factory()->create(['canonical_track_id' => $hidden->id]);
    LibraryTrack::factory()->create(['canonical_track_id' => CanonicalTrack::factory(), 'missing_since' => now()]);
    CanonicalTrack::factory()->create();

    $this->get(route('admin.dj.songs.export'))
        ->assertJsonPath('count', 1)
        ->assertJsonPath('songs.0.id', $hidden->id)
        ->assertJsonPath('songs.0.is_hidden_from_requests', true)
        ->assertJsonPath('songs.0.bpm', null);
});

test('it can export only some songs', function () {
    [$slow, $fast] = CanonicalTrack::factory()->count(2)->sequence(['bpm' => 90], ['bpm' => 128])->create();
    LibraryTrack::factory()->count(2)->sequence(['canonical_track_id' => $slow->id], ['canonical_track_id' => $fast->id])->create();

    $export = app(SongExporter::class)->export(CanonicalTrack::query()->where('bpm', '>', 100));

    expect(array_column($export['songs'], 'id'))->toBe([$fast->id]);
});

test('exporting needs permission to view the library, and the DJ module', function () {
    $this->actingAs($this->createUserWithPermissions([DjPermission::ViewGigs]));
    $this->get(route('admin.dj.songs.export'))->assertForbidden();

    $this->actingAs($this->createUserWithPermissions([DjPermission::ViewLibrary]));
    tenant()->update(['modules' => [TenantModule::Cms]]);
    $this->get(route('admin.dj.songs.export'))->assertNotFound();
});
