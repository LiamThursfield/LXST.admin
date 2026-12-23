<?php

use App\Enums\Dj\ImportStatus;
use App\Enums\Dj\LibrarySource;
use App\Enums\TenantModule;
use App\Jobs\Dj\ImportLibrary;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\Library;
use App\Models\Dj\LibraryImport;
use App\Models\Dj\LibraryPlaylist;
use App\Models\Dj\LibraryTrack;
use App\Services\Authorisation\Enums\DjPermission;
use App\Services\Dj\Import\LibraryImporter;
use App\Services\Dj\Import\RekordboxDatabase;
use App\Services\Dj\Import\RekordboxXml;
use App\Services\Dj\Matching\CanonicalMerger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Traits\BuildsRekordboxDatabasesTrait;

uses(BuildsRekordboxDatabasesTrait::class);

beforeEach(function () {
    $this->library = Library::factory()->create();

    /** Imports the sample master.db with these playlists, returning what changed */
    $this->importDb = fn (array $playlists, array $tracks): array => app(LibraryImporter::class)->import($this->library, new RekordboxDatabase($this->makeRekordboxDatabase([
        ...$this->sampleRekordboxLibrary(),
        'playlists' => $playlists,
        'playlist_tracks' => array_map(fn (array $row, int $index) => [
            'ID' => (string) $index, 'PlaylistID' => $row[0], 'ContentID' => $row[1], 'TrackNo' => $row[2], 'rb_local_deleted' => $row[3] ?? 0,
        ], $tracks, array_keys($tracks)),
    ])), 500);

    $this->importXml = fn (string $playlists): array => app(LibraryImporter::class)
        ->import($this->library, new RekordboxXml($this->makeRekordboxXml($this->sampleRekordboxXmlTracks(), playlists: $playlists)), 500);

    /** The library's playlists in order, as "folder > name: source track IDs" */
    $this->playlists = fn (): array => $this->library->playlists()->ordered()->get()
        ->map(fn (LibraryPlaylist $playlist) => implode(' > ', [...$playlist->folders, $playlist->name]).': '.$playlist->tracks->pluck('source_track_id')->implode(','))
        ->all();
});

test('playlists are imported from master.db with their folders and order, but not smart ones', function () {
    $counts = ($this->importDb)([
        ['ID' => '3', 'Seq' => 2, 'Name' => 'Second', 'Attribute' => 0, 'ParentID' => 'root'],
        ['ID' => '1', 'Seq' => 1, 'Name' => 'Gigs', 'Attribute' => 1, 'ParentID' => 'root'],
        ['ID' => '2', 'Seq' => 1, 'Name' => 'Bars', 'Attribute' => 1, 'ParentID' => '1'],
        ['ID' => '4', 'Seq' => 1, 'Name' => '80 - Lyrical/Chill', 'Attribute' => 0, 'ParentID' => '2'],
        ['ID' => '5', 'Seq' => 3, 'Name' => 'Smart', 'Attribute' => 4, 'ParentID' => 'root', 'SmartList' => '<NODE/>'],
        ['ID' => '6', 'Seq' => 4, 'Name' => 'Deleted', 'Attribute' => 0, 'ParentID' => 'root', 'rb_local_deleted' => 1],
        ['ID' => '7', 'Seq' => 5, 'Name' => 'Gone', 'Attribute' => 1, 'ParentID' => 'root', 'rb_local_deleted' => 1],
        ['ID' => '8', 'Seq' => 1, 'Name' => 'In a deleted folder', 'Attribute' => 0, 'ParentID' => '7'],
    ], [
        // Twice in one playlist, with a track Rekordbox deleted and an entry it did
        ['4', '102', 3], ['4', '101', 1], ['4', '103', 2], ['4', '102', 4], ['4', '101', 5, 1],
    ]);

    expect(($this->playlists)())->toBe(['Gigs > Bars > 80 - Lyrical/Chill: 101,102,102', 'Second: '])
        ->and($counts['playlists'])->toBe(2);
});

test('playlists are imported from an XML export with their folders and order', function () {
    ($this->importXml)(<<<'XML'
        <NODE Name="Gigs" Type="0" Count="2">
          <NODE Name="Bars &amp; Clubs" Type="0" Count="1">
            <NODE Name="House" Type="1" KeyType="0" Entries="3"><TRACK Key="102"/><TRACK Key="101"/><TRACK Key="102"/></NODE>
          </NODE>
          <NODE Name="Empty folder" Type="0" Count="0"/>
          <NODE Name="House" Type="1" KeyType="0" Entries="2"><TRACK Key="101"/><TRACK Key="999"/></NODE>
        </NODE>
        <NODE Name="Empty" Type="1" KeyType="0" Entries="0"/>
        <NODE Name="Twin" Type="1" KeyType="0" Entries="1"><TRACK Key="101"/></NODE>
        <NODE Name="Twin" Type="1" KeyType="0" Entries="1"><TRACK Key="102"/></NODE>
        XML);

    expect(($this->playlists)())->toBe([
        'Gigs > Bars & Clubs > House: 102,101,102',
        'Gigs > House: 101',
        'Empty: ',
        'Twin: 101',
        'Twin: 102',
    ]);
});

test('a re-import updates playlists in place, and removes ones that are gone', function () {
    $playlist = fn (string $id, string $name, string $parent = 'root'): array => ['ID' => $id, 'Seq' => (int) $id, 'Name' => $name, 'Attribute' => 0, 'ParentID' => $parent];
    ($this->importDb)([$playlist('1', 'One'), $playlist('2', 'Two')], [['1', '101', 1], ['1', '102', 2], ['2', '101', 1]]);
    $id = $this->library->playlists()->where('name', 'One')->sole()->id;

    // Another library's are left alone
    $other = LibraryPlaylist::factory()->create();

    $folder = ['ID' => '9', 'Seq' => 1, 'Name' => 'Folder', 'Attribute' => 1, 'ParentID' => 'root'];
    $counts = ($this->importDb)([$folder, $playlist('1', 'Renamed', '9')], [['1', '102', 1], ['1', '101', 2]]);

    expect(($this->playlists)())->toBe(['Folder > Renamed: 102,101'])
        ->and($this->library->playlists()->sole()->id)->toBe($id)
        ->and($counts['playlists_removed'])->toBe(1)
        ->and($other->fresh())->not->toBeNull()
        ->and(DB::table('dj_library_playlist_track')->count())->toBe(2);
});

test('an XML re-import keeps the same playlists', function () {
    $xml = '<NODE Name="A" Type="1" KeyType="0" Entries="1"><TRACK Key="101"/></NODE>';
    ($this->importXml)($xml);
    $id = $this->library->playlists()->sole()->id;
    ($this->importXml)('<NODE Name="New" Type="1" KeyType="0" Entries="0"/>'.$xml);

    expect(($this->playlists)())->toBe(['New: ', 'A: 101'])
        ->and($this->library->playlists()->where('name', 'A')->sole()->id)->toBe($id);
});

test('an XML export cut off in its playlists fails without changing the library', function () {
    Storage::fake(config('dj.imports.disk'));
    ($this->importXml)('<NODE Name="A" Type="1" KeyType="0" Entries="1"><TRACK Key="101"/></NODE>');

    $xml = (string) file_get_contents($this->makeRekordboxXml([['TrackID' => '500', 'Name' => 'New']]));
    Storage::disk(config('dj.imports.disk'))->put('cut.xml', substr($xml, 0, (int) strpos($xml, '<TRACK Key')));
    $import = LibraryImport::factory()->for($this->library)->create(['source' => LibrarySource::RekordboxXml, 'file_path' => 'cut.xml']);

    expect(fn () => ImportLibrary::dispatchSync($import))->toThrow(__('dj.imports.errors.malformed_xml'));

    expect($import->fresh()->status)->toBe(ImportStatus::Failed)
        ->and(($this->playlists)())->toBe(['A: 101'])
        ->and($this->library->tracks()->present()->count())->toBe(2);
});

test('songs can be filtered by playlist, and keep to it when merged', function () {
    $this->actingAs($this->createUserWithPermissions([DjPermission::ViewLibrary]));
    [$in, $out] = CanonicalTrack::factory()->count(2)->create();
    $track = LibraryTrack::factory()->for($this->library)->create(['canonical_track_id' => $in->id]);
    $playlist = LibraryPlaylist::factory()->for($this->library)->inFolders('Gigs', 'Bars')->withTracks($track, $track)->create(['name' => 'House']);
    // Nothing to show, so it isn't offered
    LibraryPlaylist::factory()->for($this->library)->create();

    $songs = fn (): array => $this->get(route('admin.dj.songs.index', ['filter' => ['playlist' => $playlist->id]]))->assertOk()->inertiaProps('songs.data');

    $this->get(route('admin.dj.songs.index'))->assertInertia(fn (Assert $page) => $page
        ->has('songs.data', 2)
        ->where('playlistLibraries', [[
            'id' => $this->library->id,
            'name' => $this->library->name,
            'playlists' => [['id' => $playlist->id, 'name' => 'House', 'folders' => ['Gigs', 'Bars']]],
        ]]));
    expect(array_column($songs(), 'id'))->toBe([$in->id]);

    app(CanonicalMerger::class)->mergeTracks($out, $in);
    expect(array_column($songs(), 'id'))->toBe([$out->id]);
});

test('the playlist filter needs a real playlist, the library permission and the DJ module', function () {
    $playlist = LibraryPlaylist::factory()->create();
    $url = route('admin.dj.songs.index', ['filter' => ['playlist' => $playlist->id]]);

    $this->actingAs($this->createUserWithPermissions([DjPermission::ViewLibrary]));
    $this->get(route('admin.dj.songs.index', ['filter' => ['playlist' => 0]]))->assertSessionHasErrors('filter.playlist');

    $this->actingAs($this->createUserWithPermissions([]));
    $this->get($url)->assertForbidden();

    tenant()->update(['modules' => [TenantModule::Cms]]);
    $this->get($url)->assertNotFound();
});

test('deleting a library deletes its playlists', function () {
    LibraryPlaylist::factory()->for($this->library)->withTracks(LibraryTrack::factory()->for($this->library)->create())->create();

    $this->library->delete();

    expect(LibraryPlaylist::query()->count())->toBe(0)
        ->and(DB::table('dj_library_playlist_track')->count())->toBe(0);
});
