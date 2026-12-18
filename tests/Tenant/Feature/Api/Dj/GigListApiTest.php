<?php

use App\Enums\TenantModule;
use App\Models\Dj\Gig;
use App\Models\FileManager\File;
use App\Models\Settings\DjSettings;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-18 20:00', 'UTC'));
});

/**
 * A gig listed on the website, between the given UTC times
 *
 * @param  array<string, mixed>  $attributes
 */
function listedGig(string $startsAt, string $endsAt, array $attributes = []): Gig
{
    return Gig::factory()->listed()->between(CarbonImmutable::parse($startsAt, 'UTC'), CarbonImmutable::parse($endsAt, 'UTC'))->create($attributes);
}

/**
 * The names of the gigs the list gives for the given parameters
 *
 * @param  array<string, mixed>  $parameters
 * @return list<string>
 */
function listedGigNames(mixed $test, array $parameters = []): array
{
    return array_column($test->getJson(route('api.v1.dj.gigs.index', $parameters))->assertOk()->json('data'), 'name');
}

test('only gigs shown on the website are listed, soonest first, with what the website shows', function () {
    $image = File::factory()->create(['mime_type' => 'image/png']);
    $later = listedGig('2026-12-27 18:30', '2026-12-28 01:00', ['name' => 'Christmas Weekend']);
    listedGig('2026-12-19 18:30', '2026-12-20 01:00', [
        'name' => 'Moss & Field x Blame Frida',
        'venue' => 'Blame Frida',
        'location' => '41a High St, Stone',
        'notes' => 'Private: load in round the back',
        'tags' => ['Afro House', 'R&B'],
        'description' => 'Open format all night.',
        'image_file_id' => $image->id,
        'link_label' => 'Tickets',
        'link_url' => 'https://example.com/tickets',
        'end_time_label' => 'Late',
    ]);
    Gig::factory()->create(['name' => 'Birthday Party', 'is_listed' => false]);

    $response = $this->getJson(route('api.v1.dj.gigs.index'))->assertOk();

    expect(array_column($response->json('data'), 'name'))->toBe(['Moss & Field x Blame Frida', 'Christmas Weekend'])
        ->and($response->json('data.0'))->toMatchArray([
            'venue' => 'Blame Frida',
            'location' => '41a High St, Stone',
            'starts_at' => '2026-12-19T18:30:00+00:00',
            'ends_at' => '2026-12-20T01:00:00+00:00',
            'is_on_now' => false,
            'start_time_label' => null,
            'end_time_label' => 'Late',
            'tags' => ['Afro House', 'R&B'],
            'description' => 'Open format all night.',
            'link' => ['label' => 'Tickets', 'url' => 'https://example.com/tickets'],
        ])
        ->and($response->json('data.0.image_url'))->toEndWith($image->path)
        ->and($response->json('data.0'))->not->toHaveKeys(['notes', 'is_listed'])
        ->and($response->json('data.1.id'))->toBe($later->public_id)
        ->and($response->json('data.1.image_url'))->toBeNull()
        ->and($response->json('data.1.link'))->toBeNull()
        ->and($response->json('meta'))->toBe(['current_page' => 1, 'last_page' => 1, 'per_page' => 20, 'total' => 2]);
});

test('gigs are filtered by their start and end times', function (array $parameters, array $names) {
    listedGig('2026-12-05 18:30', '2026-12-06 01:00', ['name' => 'Past']);
    listedGig('2026-12-18 18:30', '2026-12-19 01:00', ['name' => 'On now']);
    listedGig('2026-12-27 18:30', '2026-12-28 01:00', ['name' => 'Upcoming']);

    expect(listedGigNames($this, $parameters))->toBe($names);
})->with([
    'upcoming, including the gig on now' => [['ends_at_after' => '2026-12-18T20:00:00Z'], ['On now', 'Upcoming']],
    'past, newest first' => [['ends_at_before' => '2026-12-18T20:00:00Z', 'order' => 'desc'], ['Past']],
    'not started yet' => [['starts_at_after' => '2026-12-18T20:00:00Z'], ['Upcoming']],
    'started before a time' => [['starts_at_before' => '2026-12-18T20:00:00Z'], ['Past', 'On now']],
    'in a date range' => [['starts_at_after' => '2026-12-01', 'starts_at_before' => '2026-12-19'], ['Past', 'On now']],
]);

test('times without an offset are on the DJ\'s default timezone', function () {
    $settings = app(DjSettings::class);
    $settings->default_timezone = 'America/New_York';
    $settings->save();
    // 18:00 UTC is 13:00 in New York
    listedGig('2026-12-27 18:00', '2026-12-27 23:00', ['name' => 'Afternoon']);

    expect(listedGigNames($this, ['starts_at_after' => '2026-12-27 12:00']))->toBe(['Afternoon'])
        ->and(listedGigNames($this, ['starts_at_after' => '2026-12-27 14:00']))->toBe([]);
});

test('gigs can be ordered by when they end, and paged', function () {
    listedGig('2026-12-20 18:00', '2026-12-22 03:00', ['name' => 'Ends last']);
    listedGig('2026-12-20 20:00', '2026-12-20 23:00', ['name' => 'Ends first']);
    listedGig('2026-12-21 18:00', '2026-12-21 22:00', ['name' => 'Ends second']);

    expect(listedGigNames($this, ['order_by' => 'ends_at']))->toBe(['Ends first', 'Ends second', 'Ends last'])
        ->and(listedGigNames($this, ['order_by' => 'ends_at', 'order' => 'desc', 'per_page' => 2, 'page' => 2]))->toBe(['Ends first']);

    $this->getJson(route('api.v1.dj.gigs.index', ['per_page' => 2]))
        ->assertJsonPath('meta', ['current_page' => 1, 'last_page' => 2, 'per_page' => 2, 'total' => 3]);
});

test('list parameters are validated', function (array $parameters, string $error) {
    $this->getJson(route('api.v1.dj.gigs.index', $parameters))->assertUnprocessable()->assertJsonValidationErrors($error);
})->with([
    'a time that isn\'t one' => [['starts_at_after' => 'soon'], 'starts_at_after'],
    'an unknown order by' => [['order_by' => 'name'], 'order_by'],
    'an unknown order' => [['order' => 'sideways'], 'order'],
    'too many per page' => [['per_page' => 101], 'per_page'],
]);

test('time labels fall back to the DJ settings defaults', function () {
    $settings = app(DjSettings::class);
    $settings->default_end_time_label = 'Late';
    $settings->save();
    listedGig('2026-12-27 18:30', '2026-12-28 01:00', ['name' => 'Default label']);
    listedGig('2026-12-28 18:30', '2026-12-29 01:00', ['name' => 'Own label', 'end_time_label' => 'Till 3am']);

    expect(array_column($this->getJson(route('api.v1.dj.gigs.index'))->json('data'), 'end_time_label'))->toBe(['Late', 'Till 3am']);
});

test('a single gig also gives what the website shows, listed or not', function () {
    $gig = Gig::factory()->create(['is_listed' => false, 'tags' => ['Pop'], 'link_label' => 'Tickets', 'link_url' => 'https://example.com/tickets']);

    $this->getJson(route('api.v1.dj.gigs.show', $gig->public_id))
        ->assertOk()
        ->assertJsonPath('data.tags', ['Pop'])
        ->assertJsonPath('data.link', ['label' => 'Tickets', 'url' => 'https://example.com/tickets'])
        ->assertJsonPath('data.image_url', null);
});

test('the gig list is not found without the DJ module', function () {
    tenant()->update(['modules' => [TenantModule::Cms]]);

    $this->getJson(route('api.v1.dj.gigs.index'))->assertNotFound();
});
