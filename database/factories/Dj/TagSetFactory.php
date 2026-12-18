<?php

namespace Database\Factories\Dj;

use App\Models\Dj\TagSet;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TagSet>
 */
class TagSetFactory extends Factory
{
    protected $model = TagSet::class;

    /**
     * Define the model's default state (a set of three genres, not the default).
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => ucwords(fake()->unique()->words(2, true)),
            'tags' => fake()->randomElements(['Afro House', 'R&B', 'Hip-Hop', 'Pop', 'Disco', 'Motown', 'Amapiano', 'UK Garage', 'Drum & Bass'], 3),
            'is_default' => false,
        ];
    }

    /**
     * The default set, whose tags fill in new gigs'
     */
    public function default(): static
    {
        return $this->state(fn () => ['is_default' => true]);
    }
}
