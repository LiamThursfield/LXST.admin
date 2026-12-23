<?php

namespace Database\Factories\Dj;

use App\Models\Dj\SongTag;
use App\Models\Dj\SongTagName;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SongTagName>
 */
class SongTagNameFactory extends Factory
{
    protected $model = SongTagName::class;

    /**
     * Define the model's default state (pointing at no tags yet).
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => ucwords(fake()->unique()->words(3, true)),
            'match_key' => fn (array $attributes) => SongTag::keyFor($attributes['name']),
            'is_ignored' => false,
        ];
    }

    public function ignored(): static
    {
        return $this->state(fn () => ['is_ignored' => true]);
    }

    /**
     * Pointing at the tags
     */
    public function meaning(SongTag ...$tags): static
    {
        return $this->hasAttached(collect($tags), relationship: 'tags');
    }
}
