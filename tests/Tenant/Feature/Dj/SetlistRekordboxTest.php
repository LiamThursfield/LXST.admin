<?php

use App\Data\Dj\MixingRules;
use App\Enums\Dj\MusicalKey;
use App\Enums\Dj\SetlistSongType;
use App\Enums\Dj\TrackService;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\Gig;
use App\Models\Dj\Library;
use App\Models\Dj\LibraryArtist;
use App\Models\Dj\LibraryTrack;
use App\Models\Dj\SongList;
use App\Models\Dj\SongListItem;
use App\Services\Authorisation\Enums\DjPermission;
use App\Services\Dj\SongLists;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->actingAs($this->createUserWithPermissions([DjPermission::ViewGigs, DjPermission::ManageSetlists]));
    $this->library = Library::factory()->create(['name' => 'Laptop']);
    $this->setlist = SongList::factory()->create(['name' => 'Sam & Alex\'s "big" night']);
});

/**
 * A song on the test's setlist, with a copy in its library
 *
 * @param  array<string, mixed>  $track
 * @param  array<string, mixed>  $item
 */
function setlistTrack(array $track, array $item = []): LibraryTrack
{
    $copy = LibraryTrack::factory()->for(test()->library)->for(CanonicalTrack::factory(), 'canonicalTrack')->create($track);
    SongListItem::factory()->for(test()->setlist)->create([
        'canonical_track_id' => $copy->canonical_track_id,
        'position' => SongListItem::query()->count(),
        ...$item,
    ]);

    return $copy;
}

function rekordboxExport(?Library $library = null): SimpleXMLElement
{
    $response = test()->get(route('admin.dj.setlists.rekordbox', [test()->setlist, $library ?? test()->library]))->assertOk();

    return new SimpleXMLElement($response->streamedContent());
}

/**
 * @return list<string>
 */
function playlistKeys(SimpleXMLElement $xml): array
{
    return array_map(fn (SimpleXMLElement $track) => (string) $track['Key'], $xml->xpath('PLAYLISTS/NODE/NODE/TRACK'));
}

test('a setlist is a playlist in running order, with files and streamed tracks as Rekordbox writes them', function () {
    $file = setlistTrack([
        'title' => "Monalisa \x0B<Remix>", 'location' => '/Users/dj/Music/Lojay & Sarz – Monalisa (SEVENTH Remix) [Afro].wav',
        'library_artist_id' => LibraryArtist::factory()->for($this->library)->create(['name' => 'Lojay & Sarz'])->id,
        'bpm' => 119, 'key' => MusicalKey::from('3A'), 'rating' => 4,
    ], ['position' => 2]);
    $tidal = setlistTrack(['service' => TrackService::Tidal, 'location' => 'tidal:tracks:356883832'], ['position' => 1]);
    setlistTrack([], ['type' => SetlistSongType::DoNotPlay]);

    $response = $this->get(route('admin.dj.setlists.rekordbox', [$this->setlist, $this->library]))
        ->assertOk()
        ->assertDownload('sam-alexs-big-night.xml');
    $xml = new SimpleXMLElement($response->streamedContent());
    $track = $xml->xpath("COLLECTION/TRACK[@TrackID='{$file->source_track_id}']")[0];

    expect(playlistKeys($xml))->toBe([$tidal->source_track_id, $file->source_track_id])
        ->and((string) $xml->PLAYLISTS->NODE->NODE['Name'])->toBe('Sam & Alex\'s "big" night')
        ->and((string) $xml->PLAYLISTS->NODE->NODE['Entries'])->toBe('2')
        ->and((string) $xml->COLLECTION['Entries'])->toBe('2')
        ->and((string) $xml->xpath("COLLECTION/TRACK[@TrackID='{$tidal->source_track_id}']")[0]['Location'])->toBe('file://localhosttidal:tracks:356883832')
        ->and((string) $track['Location'])->toBe('file://localhost/Users/dj/Music/Lojay%20%26%20Sarz%20%e2%80%93%20Monalisa%20(SEVENTH%20Remix)%20%5bAfro%5d.wav')
        ->and((string) $track['Name'])->toBe('Monalisa <Remix>')
        ->and((string) $track['Artist'])->toBe('Lojay & Sarz')
        ->and((string) $track['AverageBpm'])->toBe('119.00')
        ->and((string) $track['Tonality'])->toBe('3A')
        ->and((string) $track['Rating'])->toBe('204');
});

test('it uses the copy chosen, or the most played, with a file before a streamed track played as often', function () {
    $file = setlistTrack(['play_count' => 3]);
    $songId = $file->canonical_track_id;
    $tidal = LibraryTrack::factory()->for($this->library)->streamed()->create(['canonical_track_id' => $songId, 'play_count' => 3]);
    $item = SongListItem::query()->sole();

    expect(playlistKeys(rekordboxExport()))->toBe([$file->source_track_id]);

    $tidal->update(['play_count' => 4]);
    expect(playlistKeys(rekordboxExport()))->toBe([$tidal->source_track_id]);

    $this->patch(route('admin.dj.setlists.items.update', [$this->setlist, $item]), ['library_track_id' => $file->id])->assertSessionHasNoErrors();
    expect(playlistKeys(rekordboxExport()))->toBe([$file->source_track_id]);

    // Gone from the library, or counted as another song since
    $file->update(['missing_since' => now()]);
    expect(playlistKeys(rekordboxExport()))->toBe([$tidal->source_track_id]);
    $file->update(['missing_since' => null, 'canonical_track_id' => CanonicalTrack::factory()->create()->id]);
    expect(playlistKeys(rekordboxExport()))->toBe([$tidal->source_track_id]);
});

test('a copy of another song can\'t be chosen', function () {
    setlistTrack([]);
    $item = SongListItem::query()->sole();

    $this->patch(route('admin.dj.setlists.items.update', [$this->setlist, $item]), ['library_track_id' => LibraryTrack::factory()->create()->id])
        ->assertSessionHasErrors('library_track_id');
});

test('songs Rekordbox can\'t import are left out, and named before downloading', function () {
    $track = setlistTrack([]);
    setlistTrack(['service' => TrackService::Spotify, 'location' => 'spotify:track:abc'])->canonicalTrack->update(['title' => 'Only On Spotify', 'canonical_artist_id' => null]);
    SongListItem::factory()->for($this->setlist)->custom('ABBA', 'Dancing Queen')->create(['position' => 5]);

    $this->get(route('admin.dj.setlists.show', $this->setlist))->assertInertia(fn (Assert $page) => $page
        ->where('rekordboxExports', [[
            'library_id' => $this->library->id,
            'library' => 'Laptop',
            'count' => 1,
            'left_out' => ['Only On Spotify', 'ABBA – Dancing Queen'],
        ]])
        ->where('items.data.0.copies', []));
    expect(playlistKeys(rekordboxExport()))->toBe([$track->source_track_id]);
});

test('each library gets its own tracks, and one with none of the songs has nothing to download', function () {
    $laptop = setlistTrack([]);
    setlistTrack([]);
    $usb = LibraryTrack::factory()->create(['canonical_track_id' => $laptop->canonical_track_id, 'play_count' => 50]);

    $this->get(route('admin.dj.setlists.show', $this->setlist))->assertInertia(fn (Assert $page) => $page
        ->where('rekordboxExports.0.library', 'Laptop')
        ->where('rekordboxExports.0.count', 2)
        ->where('rekordboxExports.1.library_id', $usb->library_id)
        ->where('rekordboxExports.1.count', 1)
        ->has('items.data.0.copies', 2));

    expect(playlistKeys(rekordboxExport($usb->library)))->toBe([$usb->source_track_id])
        ->and(playlistKeys(rekordboxExport()))->toHaveCount(2)->toContain($laptop->source_track_id);
    $this->get(route('admin.dj.setlists.rekordbox', [$this->setlist, Library::factory()->create()]))->assertNotFound();
});

test('only setlists can be exported, by people who can see them', function () {
    setlistTrack([]);
    $requests = SongList::factory()->forGig(Gig::factory()->create())->requests()->create();
    $this->get(route('admin.dj.setlists.rekordbox', [$requests, $this->library]))->assertNotFound();

    $this->actingAs($this->createUserWithPermissions([]));
    $this->get(route('admin.dj.setlists.rekordbox', [$this->setlist, $this->library]))->assertForbidden();
});

test('copying a setlist, or saving a set over it, keeps the copies chosen', function () {
    $track = setlistTrack([]);
    $item = SongListItem::query()->sole();
    $item->update(['library_track_id' => $track->id]);

    $copy = app(SongLists::class)->duplicate($this->setlist->load('items'), 'Copy', null);
    app(SongLists::class)->applySet($this->setlist, [$track->canonical_track_id], [], new MixingRules);

    expect($copy->items()->sole()->library_track_id)->toBe($track->id)
        ->and($item->refresh()->library_track_id)->toBe($track->id);
});
