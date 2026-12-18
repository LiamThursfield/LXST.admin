<?php

namespace App\Mcp\Tools\Dj\Concerns;

use App\Models\Dj\Gig;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use DateTimeZone;
use Illuminate\Contracts\JsonSchema\JsonSchema;

/**
 * What create_gig and update_gig share: the fields they take, how a gig's times are entered (on
 * its own clock, as the admin's gig form takes them), and how a gig is shown in their results
 */
trait EditsGigs
{
    /** The fields create_gig and update_gig take as they are */
    protected const array GIG_FIELDS = [
        'name', 'venue', 'location', 'notes', 'timezone', 'starts_at', 'ends_at',
        'is_listed', 'tags', 'description', 'image_file_id', 'link_label', 'link_url', 'start_time_label', 'end_time_label',
    ];

    /**
     * The schema of every field, which a new gig needs its name and times for
     *
     * @return array<string, mixed>
     */
    protected function gigFieldsSchema(JsonSchema $schema, bool $creating): array
    {
        $name = $schema->string()->max(255)->description('e.g. the event, or the act and venue');
        $startsAt = $schema->string()->description('On the gig\'s own clock, as YYYY-MM-DDTHH:MM, e.g. 2026-12-19T18:30');
        $endsAt = $schema->string()->description('On the gig\'s own clock, as YYYY-MM-DDTHH:MM, after the start. A gig past midnight ends the next day.');

        return [
            'name' => $creating ? $name->required() : $name,
            'venue' => $schema->string()->max(255)->nullable(),
            'location' => $schema->string()->max(255)->nullable()->description('e.g. the town or address'),
            'notes' => $schema->string()->max(5000)->nullable()->description('Private: only the DJ sees these'),
            'timezone' => $schema->string()->description('An IANA timezone, e.g. Europe/London. The start and end are on this clock.'.($creating ? ' Defaults to the DJ\'s default timezone.' : '')),
            'starts_at' => $creating ? $startsAt->required() : $startsAt,
            'ends_at' => $creating ? $endsAt->required() : $endsAt,
            'is_listed' => $schema->boolean()->description('Whether the DJ\'s website lists the gig. Its request link works either way.'),
            'tags' => $schema->array()->items($schema->string()->max(40))->max(20)->description('e.g. genres, in the order shown'),
            'description' => $schema->string()->max(5000)->nullable()->description('Public text for the website'),
            'image_file_id' => $schema->integer()->nullable()->description('An image in the file manager, e.g. the poster'),
            'link_label' => $schema->string()->max(60)->nullable()->description('The website\'s button text, e.g. Tickets'),
            'link_url' => $schema->string()->max(2048)->nullable()->description('Where the button goes, an http(s) address'),
            'start_time_label' => $schema->string()->max(30)->nullable()->description('Shown in place of the start time; null uses the DJ settings default, then the time'),
            'end_time_label' => $schema->string()->max(30)->nullable()->description('Shown in place of the end time, e.g. Late; null uses the DJ settings default, then the time'),
        ];
    }

    /**
     * A gig as these tools give it, and as the audit log records its changes
     *
     * @return array<string, mixed>
     */
    protected function gigSnapshot(Gig $gig): array
    {
        return [
            'id' => $gig->id,
            'name' => $gig->name,
            'venue' => $gig->venue,
            'location' => $gig->location,
            'notes' => $gig->notes,
            'timezone' => $gig->timezone,
            'starts_at' => $gig->starts_at->toIso8601String(),
            'ends_at' => $gig->ends_at->toIso8601String(),
            'is_listed' => $gig->is_listed,
            'tags' => $gig->tags ?? [],
            'description' => $gig->description,
            'image_file_id' => $gig->image_file_id,
            'link_label' => $gig->link_label,
            'link_url' => $gig->link_url,
            'start_time_label' => $gig->start_time_label,
            'end_time_label' => $gig->end_time_label,
        ];
    }

    /**
     * Other gigs at the same time, worth knowing (e.g. the same gig added twice), though gigs can overlap
     *
     * @return list<array{id: int, name: string, starts_at: string}>
     */
    protected function overlaps(Gig $gig): array
    {
        return array_values(Gig::query()->overlapping($gig->starts_at, $gig->ends_at, $gig->id)->oldest('starts_at')->get()
            ->map(fn (Gig $other) => ['id' => $other->id, 'name' => $other->name, 'starts_at' => $other->starts_at->toIso8601String()])
            ->all());
    }

    /**
     * A time as the admin's gig form enters it: on the gig's clock, to the minute
     */
    protected function onClock(DateTimeInterface $time, string $timezone): string
    {
        return CarbonImmutable::instance($time)->setTimezone($this->validTimezone($timezone))->format('Y-m-d\\TH:i');
    }

    /**
     * The timezone, or UTC while an invalid one waits for validation to refuse it
     */
    protected function validTimezone(string $timezone): string
    {
        return in_array($timezone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true) ? $timezone : 'UTC';
    }
}
