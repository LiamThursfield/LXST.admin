<?php

namespace Database\Factories\Dj;

use App\Models\Dj\Library;
use App\Models\Dj\LibraryPlaylist;
use App\Models\Dj\LibraryTrack;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LibraryPlaylist>
 */
class LibraryPlaylistFactory extends Factory
{
    protected $model = LibraryPlaylist::class;

    /**
     * Define the model's default state (an empty playlist in no folder).
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'library_id' => Library::factory(),
            'source_playlist_id' => (string) fake()->unique()->numberBetween(1, 999_999),
            'name' => ucwords(fake()->words(2, true)),
            'folders' => [],
            'position' => 1,
        ];
    }

    /**
     * @param  string  ...$folders  Outermost first
     */
    public function inFolders(string ...$folders): static
    {
        return $this->state(['folders' => array_values($folders)]);
    }

    /**
     * With the tracks in order. They should be from its library.
     */
    public function withTracks(LibraryTrack ...$tracks): static
    {
        return $this->afterCreating(function (LibraryPlaylist $playlist) use ($tracks): void {
            foreach (array_values($tracks) as $index => $track) {
                $playlist->tracks()->attach($track, ['position' => $index + 1]);
            }
        });
    }
}
