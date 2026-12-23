<?php

namespace Database\Factories\Dj;

use App\Enums\Dj\SongTagCategory;
use App\Models\Dj\SongTag;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Tags of the DJ's own. The starter list, with the five energy levels, is already in every tenant
 * (see the tenant migrations).
 *
 * @extends Factory<SongTag>
 */
class SongTagFactory extends Factory
{
    protected $model = SongTag::class;

    /**
     * Define the model's default state (a genre after the starter list's).
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'category' => SongTagCategory::Genre,
            'name' => ucwords(fake()->unique()->words(3, true)),
            'match_key' => fn (array $attributes) => SongTag::keyFor($attributes['name']),
            'position' => 100,
            'is_hidden' => false,
        ];
    }

    public function category(SongTagCategory $category): static
    {
        return $this->state(fn () => ['category' => $category]);
    }

    /**
     * No longer offered
     */
    public function hidden(): static
    {
        return $this->state(fn () => ['is_hidden' => true]);
    }
}
