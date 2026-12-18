<?php

namespace Database\Factories\Dj;

use App\Models\Dj\Gig;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Gig>
 */
class GigFactory extends Factory
{
    protected $model = Gig::class;

    /**
     * Define the model's default state (a four-hour gig next week, with no overrides).
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $startsAt = CarbonImmutable::now()->addWeek()->setTime(21, 0);

        return [
            'name' => ucwords(fake()->words(2, true)),
            'venue' => fake()->company(),
            'location' => fake()->city(),
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->addHours(4),
            'timezone' => 'Europe/London',
            'notes' => null,
            'is_pinned' => false,
            'request_settings' => null,
            'is_listed' => false,
            'tags' => null,
            'description' => null,
            'image_file_id' => null,
            'link_label' => null,
            'link_url' => null,
            'start_time_label' => null,
            'end_time_label' => null,
        ];
    }

    /**
     * On between the given times
     */
    public function between(CarbonImmutable $startsAt, CarbonImmutable $endsAt): static
    {
        return $this->state(fn () => ['starts_at' => $startsAt, 'ends_at' => $endsAt]);
    }

    public function pinned(): static
    {
        return $this->state(fn () => ['is_pinned' => true]);
    }

    /**
     * Shown in the website's list of gigs
     */
    public function listed(): static
    {
        return $this->state(fn () => ['is_listed' => true]);
    }

    /**
     * Listed, with what a website shows: tags, a description, a ticket link and an end shown as "Late"
     */
    public function withWebsiteDetails(): static
    {
        return $this->listed()->state(fn () => [
            'tags' => ['Afro House', 'R&B', 'Hip-Hop'],
            'description' => fake()->sentence(),
            'link_label' => 'Tickets',
            'link_url' => fake()->url(),
            'end_time_label' => 'Late',
        ]);
    }
}
