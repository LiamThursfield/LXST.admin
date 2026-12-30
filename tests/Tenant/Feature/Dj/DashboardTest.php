<?php

use App\Enums\Dj\RequestStatus;
use App\Enums\TenantModule;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\Gig;
use App\Models\Dj\HistoryPlay;
use App\Models\Dj\HistorySession;
use App\Models\Dj\LibraryTrack;
use App\Models\Dj\SongList;
use App\Models\Dj\SongListItem;
use App\Models\Dj\SongTag;
use App\Services\Authorisation\Enums\DjPermission;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-21 12:00', 'UTC'));
    $this->actingAs($this->createUserWithPermissions(DjPermission::cases()));
});

/**
 * A four hour gig starting at the given time
 */
function dashboardGig(string $startsAt, array $attributes = []): Gig
{
    $startsAt = CarbonImmutable::parse($startsAt, 'UTC');

    return Gig::factory()->between($startsAt, $startsAt->addHours(4))->create($attributes);
}

/**
 * A session linked to the gig that played these songs, a few minutes apart
 *
 * @param  list<CanonicalTrack>  $songs
 */
function dashboardSet(Gig $gig, array $songs, array $attributes = []): HistorySession
{
    $session = HistorySession::factory()->create(['gig_id' => $gig->id, 'include_in_stats' => true, ...$attributes]);

    foreach ($songs as $position => $song) {
        HistoryPlay::factory()->for($session, 'session')->create([
            'canonical_track_id' => $song->id,
            'position' => $position + 1,
            'played_at' => $gig->starts_at->addMinutes($position * 5),
        ]);
    }

    return $session;
}

/**
 * @return array<string, CanonicalTrack>
 */
function dashboardSongs(string ...$titles): array
{
    return collect($titles)
        ->mapWithKeys(fn (string $title) => [$title => CanonicalTrack::factory()->create(['title' => $title])])
        ->all();
}

test('a pinned gig is on now, with what has played and the pending requests', function () {
    $gig = dashboardGig('2026-10-25 20:00', ['is_pinned' => true]);
    ['Glue' => $glue, 'Latest' => $latest] = dashboardSongs('Glue', 'Latest');
    dashboardSet($gig, [$glue, $latest]);
    $list = SongList::factory()->requests()->forGig($gig)->create();
    SongListItem::factory()->for($list)->create(['type' => null, 'status' => RequestStatus::Pending]);
    SongListItem::factory()->for($list)->create(['type' => null, 'status' => RequestStatus::Declined]);

    $this->get(route('admin.dj.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/dj/Dashboard')
            ->where('top.state', 'live')
            ->where('top.played.count', 2)
            ->where('top.played.latest.title', 'Latest')
            ->where('top.pending_requests', 1)
            ->where('top.booth_url', route('admin.dj.requests.booth', ['gig' => $gig->id]))
            ->where('top.stats_url', route('admin.dj.gigs.stats', $gig))
        );
});

test('a gig within a day comes before one just finished, which comes before later ones', function () {
    $finished = dashboardGig('2026-10-20 20:00', ['name' => 'Last night']);
    $next = dashboardGig('2026-10-22 11:00', ['name' => 'Tomorrow']);

    $this->get(route('admin.dj.dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('top.state', 'upcoming')
        ->where('top.gig.name', 'Tomorrow'));

    $next->update(['starts_at' => '2026-10-25 20:00', 'ends_at' => '2026-10-26 00:00']);

    $this->get(route('admin.dj.dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('top.state', 'finished')
        ->where('top.gig.name', 'Last night')
        ->where('top.linked', false)
        ->where('top.history_url', route('admin.dj.history.index'))
        ->where('top.stats_url', null));

    dashboardSet($finished, array_values(dashboardSongs('One', 'Two')));

    $this->get(route('admin.dj.dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('top.linked', true)
        ->where('top.recap.tracks', 2)
        ->where('top.recap.minutes', 5)
        ->where('top.history_url', null)
        ->where('top.stats_url', route('admin.dj.gigs.stats', $finished)));

    $this->travelTo(CarbonImmutable::parse('2026-10-23 12:00', 'UTC'));

    $this->get(route('admin.dj.dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('top.state', 'upcoming')
        ->where('top.gig.name', 'Tomorrow'));
});

test('the coming up card has the setlist, requests and the last gig at the venue', function () {
    $before = dashboardGig('2026-09-01 20:00', ['venue' => 'The Basement']);
    $gig = dashboardGig('2026-10-30 20:00', ['venue' => ' the basement ']);
    $setlist = SongList::factory()->create(['gig_id' => $gig->id, 'name' => 'Warm up']);

    $this->get(route('admin.dj.dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('top.state', 'upcoming')
        ->where('top.requests_open', false)
        ->where('top.setlists.0.name', 'Warm up')
        ->where('top.setlists.0.url', route('admin.dj.setlists.show', $setlist))
        ->where('top.last_there.url', route('admin.dj.gigs.stats', $before)));
});

test('with nothing booked it says where they last played', function () {
    $this->get(route('admin.dj.dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('top.state', 'nothing')
        ->where('top.last', null)
        ->where('top.create_url', route('admin.dj.gigs.create')));

    dashboardGig('2026-09-01 20:00', ['venue' => 'The Basement']);

    $this->get(route('admin.dj.dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('top.state', 'nothing')
        ->where('top.last.venue', 'The Basement'));
});

test('to sort counts past gigs without history and possible gigs, and hides what has none', function () {
    $this->get(route('admin.dj.dashboard'))->assertInertia(fn (Assert $page) => $page
        ->loadDeferredProps(fn (Assert $reload) => $reload->where('toSort', [])));

    $gig = dashboardGig('2026-09-01 20:00');
    dashboardSet(dashboardGig('2026-09-08 20:00'), []);
    dashboardGig('2026-11-01 20:00');
    HistorySession::factory()->create(['started_at' => '2026-08-01 20:00', 'ended_at' => '2026-08-01 23:00']);

    $this->get(route('admin.dj.dashboard'))->assertInertia(fn (Assert $page) => $page
        ->loadDeferredProps(fn (Assert $reload) => $reload
            ->has('toSort', 2)
            ->where('toSort.0.key', 'without_history')
            ->where('toSort.0.count', 1)
            ->where('toSort.0.url', route('admin.dj.gigs.edit', $gig))
            ->where('toSort.1.key', 'unlinked')
            ->where('toSort.1.count', 1)
            ->where('toSort.1.capped', false)));
});

test('possible gigs are capped', function () {
    foreach (range(1, 22) as $day) {
        HistorySession::factory()->create(['started_at' => "2026-08-{$day} 20:00", 'ended_at' => "2026-08-{$day} 23:00"]);
    }

    $this->get(route('admin.dj.dashboard'))->assertInertia(fn (Assert $page) => $page
        ->loadDeferredProps(fn (Assert $reload) => $reload
            ->where('toSort.0.count', 20)
            ->where('toSort.0.capped', true)));
});

test('tagging counts songs in a library with a tag in every expected category', function () {
    $tag = SongTag::query()->where('category', 'genre')->firstOrFail();
    SongTag::query()->where('category', '!=', 'genre')->update(['is_hidden' => true]);
    [$tagged, $untagged] = [CanonicalTrack::factory()->create(), CanonicalTrack::factory()->create()];
    // In no library, so not counted
    CanonicalTrack::factory()->create();
    LibraryTrack::factory()->create(['canonical_track_id' => $tagged->id]);
    LibraryTrack::factory()->create(['canonical_track_id' => $untagged->id]);
    $tagged->tagAssignments()->create(['song_tag_id' => $tag->id, 'source' => 'manual']);

    $this->get(route('admin.dj.dashboard'))->assertInertia(fn (Assert $page) => $page
        ->loadDeferredProps(fn (Assert $reload) => $reload
            ->where('tagging.tagged', 1)
            ->where('tagging.total', 2)));
});

test('the last gig is compared with the set before at its venue', function () {
    $songs = dashboardSongs('A', 'B', 'C', 'D');
    dashboardSet(dashboardGig('2026-09-01 20:00', ['venue' => 'The Basement']), [$songs['A'], $songs['B']]);
    $last = dashboardGig('2026-09-08 20:00', ['name' => 'Latest', 'venue' => 'THE BASEMENT ']);
    dashboardSet($last, [$songs['A'], $songs['A'], $songs['C'], $songs['D'], $songs['D']]);
    // Nothing that counts, so it isn't a recorded set
    dashboardSet(dashboardGig('2026-09-15 20:00'), [$songs['A']], ['include_in_stats' => false]);

    $this->get(route('admin.dj.dashboard'))->assertInertia(fn (Assert $page) => $page
        ->loadDeferredProps('sets', fn (Assert $reload) => $reload
            ->where('lastGig.name', 'Latest')
            ->where('lastGig.tracks', 5)
            ->where('lastGig.minutes', 20)
            // One of A, C and D
            ->where('lastGig.repeated', 33)
            ->where('lastGig.stats_url', route('admin.dj.gigs.stats', $last))));
});

test('the repeat figure is hidden without an earlier set at the venue', function () {
    dashboardSet(dashboardGig('2026-09-01 20:00', ['venue' => 'The Basement']), array_values(dashboardSongs('A')));

    $this->get(route('admin.dj.dashboard'))->assertInertia(fn (Assert $page) => $page
        ->loadDeferredProps('sets', fn (Assert $reload) => $reload
            ->where('lastGig.repeated', null)
            // Nor anything overplayed, with one set
            ->where('repeats', null)));
});

test('overplayed songs are in every one of the last three sets at the venue, counted once each', function () {
    $songs = dashboardSongs('Always', 'Also always', 'Once', 'Superseded', 'Excluded', 'Remix');
    $venue = fn (string $startsAt, string $name = 'The Basement') => dashboardGig($startsAt, ['venue' => $name]);
    // Older than the last three, so it doesn't matter
    dashboardSet($venue('2026-08-01 20:00'), [$songs['Once']]);
    dashboardSet($venue('2026-09-01 20:00', ' the basement '), [$songs['Always'], $songs['Also always'], $songs['Superseded'], $songs['Excluded'], $songs['Remix']]);
    dashboardSet($venue('2026-09-08 20:00', 'THE BASEMENT'), [$songs['Always'], $songs['Always'], $songs['Also always'], $songs['Superseded'], $songs['Excluded']]);
    $latest = $venue('2026-09-15 20:00');
    dashboardSet($latest, [$songs['Always'], $songs['Also always']]);
    dashboardSet($latest, [$songs['Superseded']], ['is_superseded' => true]);
    dashboardSet($latest, [$songs['Excluded']], ['include_in_stats' => false]);

    $this->get(route('admin.dj.dashboard'))->assertInertia(fn (Assert $page) => $page
        ->loadDeferredProps('sets', fn (Assert $reload) => $reload
            ->where('repeats.venue', 'The Basement')
            ->where('repeats.sets', 3)
            ->where('repeats.songs.0.title', 'Always')
            ->where('repeats.songs.1.title', 'Also always')
            ->has('repeats.songs', 2)
            ->where('repeats.more', 0)));
});

test('overplayed songs are for the upcoming gig\'s venue, listing five and how many more', function () {
    $songs = array_values(dashboardSongs('A', 'B', 'C', 'D', 'E', 'F', 'G'));
    dashboardSet(dashboardGig('2026-09-01 20:00', ['venue' => 'Rooftop']), $songs);
    dashboardSet(dashboardGig('2026-09-08 20:00', ['venue' => 'Rooftop']), $songs);
    dashboardSet(dashboardGig('2026-09-15 20:00', ['venue' => 'Elsewhere']), $songs);
    dashboardGig('2026-11-01 20:00', ['venue' => 'rooftop']);

    $this->get(route('admin.dj.dashboard'))->assertInertia(fn (Assert $page) => $page
        ->loadDeferredProps('sets', fn (Assert $reload) => $reload
            ->where('repeats.venue', 'rooftop')
            ->where('repeats.sets', 2)
            ->has('repeats.songs', 5)
            ->where('repeats.more', 2)));
});

test('cards and links the user can\'t use are left out', function () {
    $gig = dashboardGig('2026-10-21 10:00');
    $this->actingAs($this->createUserWithPermissions([DjPermission::ViewGigs]));

    $this->get(route('admin.dj.dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('top.state', 'live')
        ->where('top.played', null)
        ->where('top.pending_requests', null)
        ->where('top.booth_url', null)
        ->where('top.stats_url', null)
        ->where('toSort', null)
        ->where('tagging', null)
        ->where('lastGig', null)
        ->where('repeats', null)
        ->where('annualDropUrl', null));

    $gig->delete();

    $this->get(route('admin.dj.dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('top.create_url', null));
});

test('the dashboard needs to view gigs and the DJ module', function () {
    $this->actingAs($this->createUserWithPermissions([DjPermission::ViewLibrary]));
    $this->get(route('admin.dj.dashboard'))->assertForbidden();

    $this->actingAs($this->createUserWithPermissions([DjPermission::ViewGigs]));
    tenant()->update(['modules' => [TenantModule::Cms]]);
    $this->get(route('admin.dj.dashboard'))->assertNotFound();
});
