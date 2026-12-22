<?php

namespace Database\Factories\Dj;

use App\Enums\Dj\SongTagSource;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\SongTag;
use App\Models\Dj\SongTagAssignment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SongTagAssignment>
 */
class SongTagAssignmentFactory extends Factory
{
    protected $model = SongTagAssignment::class;

    /**
     * Define the model's default state (a tag added by hand).
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'canonical_track_id' => CanonicalTrack::factory(),
            'song_tag_id' => SongTag::factory(),
            'source' => SongTagSource::Manual,
            'is_removed' => false,
            'reviewed_at' => null,
            'user_id' => null,
        ];
    }

    /**
     * Another source's tag, taken off by hand
     */
    public function removed(): static
    {
        return $this->state(fn () => ['source' => SongTagSource::Manual, 'is_removed' => true]);
    }

    public function fromRekordbox(): static
    {
        return $this->state(fn () => ['source' => SongTagSource::Rekordbox]);
    }

    /**
     * An AI tag, not checked by anyone yet
     */
    public function fromAi(): static
    {
        return $this->state(fn () => ['source' => SongTagSource::Ai]);
    }

    /**
     * An AI tag someone has checked
     */
    public function reviewed(): static
    {
        return $this->state(fn () => ['source' => SongTagSource::Ai, 'reviewed_at' => now()]);
    }
}
