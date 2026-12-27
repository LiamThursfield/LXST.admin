<?php

use App\Enums\Dj\TrackService;
use App\Enums\TenantModule;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\Library;
use App\Models\Dj\LibraryTrack;
use App\Models\Dj\SongTag;
use App\Models\Dj\SongTagAssignment;
use App\Services\Authorisation\Enums\DjPermission;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->actingAs($this->createUserWithPermissions([DjPermission::ViewLibrary]));
    $this->library = Library::factory()->create(['name' => 'Laptop']);

    /** A copy of a new song in the test's library */
    $this->copy = fn (string $title, array $track = [], array $song = []): LibraryTrack => LibraryTrack::factory()
        ->for($this->library)
        ->for(CanonicalTrack::factory()->create(['title' => $title, ...$song]), 'canonicalTrack')
        ->create($track);

    /** The download, for a query string's filters */
    $this->download = fn (array $query = [], ?Library $library = null): SimpleXMLElement => new SimpleXMLElement(
        $this->get(route('admin.dj.songs.rekordbox', ['library' => $library ?? $this->library, ...$query]))->assertOk()->streamedContent()
    );

    /** @return list<string> */
    $this->keys = fn (SimpleXMLElement $xml): array => array_map(fn (SimpleXMLElement $track) => (string) $track['Key'], $xml->xpath('PLAYLISTS/NODE/NODE/TRACK'));

    /** What the export window shows */
    $this->assertExports = fn (array $exports, array $query = []) => $this->get(route('admin.dj.songs.index', $query))
        ->assertInertia(fn (Assert $page) => $page
            ->missing('rekordboxExports')
            ->reloadOnly('rekordboxExports', fn (Assert $reload) => $reload->where('rekordboxExports', $exports)));
});

test('the songs the list is filtered to download as a named playlist, in the list\'s order', function () {
    $tag = SongTag::factory()->create(['name' => 'House (any)']);
    $slower = ($this->copy)('B', song: ['bpm' => 120]);
    $faster = ($this->copy)('A', song: ['bpm' => 124]);
    $tooFast = ($this->copy)('C', song: ['bpm' => 140]);
    ($this->copy)('Untagged', song: ['bpm' => 122]);

    foreach ([$slower, $faster, $tooFast] as $track) {
        SongTagAssignment::factory()->create(['canonical_track_id' => $track->canonical_track_id, 'song_tag_id' => $tag->id]);
    }

    $query = ['filter' => ['tags' => [$tag->id], 'bpm_min' => 115, 'bpm_max' => 130]];

    $this->get(route('admin.dj.songs.rekordbox', ['library' => $this->library, 'name' => 'House (any)', ...$query]))
        ->assertOk()
        ->assertDownload('house-any.xml');
    $xml = ($this->download)(['name' => 'House (any)', 'sort' => 'bpm', ...$query]);

    expect(($this->keys)($xml))->toBe([$slower->source_track_id, $faster->source_track_id])
        ->and((string) $xml->PLAYLISTS->NODE->NODE['Name'])->toBe('House (any)')
        ->and(($this->keys)(($this->download)(['sort' => '-bpm', ...$query])))->toBe([$faster->source_track_id, $slower->source_track_id]);
});

test('it has every song, not only a page of them', function () {
    LibraryTrack::factory()->for($this->library)->count(30)->create(['canonical_track_id' => fn () => CanonicalTrack::factory()]);

    expect(($this->keys)(($this->download)(['per_page' => 25])))->toHaveCount(30);
});

test('every copy of a song in the library is included, but not ones it no longer has or Rekordbox can\'t import', function () {
    $file = ($this->copy)('Halo', ['play_count' => 1]);
    $copies = LibraryTrack::factory()->for($this->library)->state(['canonical_track_id' => $file->canonical_track_id]);
    $tidal = $copies->streamed()->create(['play_count' => 5]);
    $copies->create(['missing_since' => now()]);
    $copies->create(['service' => TrackService::Spotify, 'location' => 'spotify:track:abc']);
    ($this->copy)('Only On Spotify', ['service' => TrackService::Spotify, 'location' => 'spotify:track:def']);

    expect(($this->keys)(($this->download)()))->toBe([$tidal->source_track_id, $file->source_track_id]);
    ($this->assertExports)([
        ['library_id' => $this->library->id, 'library' => 'Laptop', 'songs_count' => 1, 'tracks_count' => 2, 'left_out_count' => 1],
    ]);
});

test('each library gets its own tracks, and one with none of the songs has nothing to download', function () {
    $laptop = ($this->copy)('A', song: ['bpm' => 120]);
    ($this->copy)('B', song: ['bpm' => 120]);
    ($this->copy)('C', song: ['bpm' => 90]);
    $usb = LibraryTrack::factory()->for(Library::factory()->create(['name' => 'USB']))->create(['canonical_track_id' => $laptop->canonical_track_id]);
    $query = ['filter' => ['bpm_min' => 100]];

    ($this->assertExports)([
        ['library_id' => $this->library->id, 'library' => 'Laptop', 'songs_count' => 2, 'tracks_count' => 2, 'left_out_count' => 0],
        ['library_id' => $usb->library_id, 'library' => 'USB', 'songs_count' => 1, 'tracks_count' => 1, 'left_out_count' => 1],
    ], $query);
    expect(($this->keys)(($this->download)($query, $usb->library)))->toBe([$usb->source_track_id]);
    $this->get(route('admin.dj.songs.rekordbox', ['library' => $usb->library, 'filter' => ['bpm_max' => 100]]))->assertNotFound();
});

test('a playlist without a name gets one', function () {
    ($this->copy)('A');

    expect((string) ($this->download)(['name' => ' '])->PLAYLISTS->NODE->NODE['Name'])->toBe('LXST.admin songs');
});

test('exporting needs permission to view the library, and the DJ module', function () {
    ($this->copy)('A');
    $url = route('admin.dj.songs.rekordbox', $this->library);

    $this->actingAs($this->createUserWithPermissions([DjPermission::ViewGigs]));
    $this->get($url)->assertForbidden();

    $this->actingAs($this->createUserWithPermissions([DjPermission::ViewLibrary]));
    tenant()->update(['modules' => [TenantModule::Cms]]);
    $this->get($url)->assertNotFound();
});
