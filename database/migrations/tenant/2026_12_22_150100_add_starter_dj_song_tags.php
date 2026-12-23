<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The song tags every site starts with, which its DJ can then change. Energy is always these five.
 */
return new class extends Migration
{
    /** @var array<string, list<string>> */
    private const array TAGS = [
        'genre' => [
            'House', 'Afro House', 'Deep House', 'Tech House', 'Melodic House', 'Amapiano', 'Afrobeats', 'Dance',
            'Techno', 'Disco', 'Garage', 'Drum & Bass', 'Hip-Hop', 'R&B', 'Grime', 'Pop', 'Soul & Funk', 'Reggae',
            'Dancehall', 'Latin', 'Rock & Indie',
        ],
        'mood' => ['Uplifting', 'Feel Good', 'Chill', 'Romantic', 'Sexy', 'Emotional', 'Nostalgic', 'Dark', 'Aggressive'],
        'moment' => ['Warm Up', 'Build Up', 'Mid Set', 'Peak Time', 'Build Down', 'Closing'],
        'setting' => ['Club', 'Hip-Hop Club', 'Beach Club', 'Bar', 'Festival', 'House Party', 'Wedding', 'Dinner & Drinks'],
        'general' => ['Vocal', 'Instrumental', 'Quick Mix', 'Recognisable Intro', 'Singalong', 'Explicit'],
        'energy' => ['1', '2', '3', '4', '5'],
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $now = now();

        foreach (self::TAGS as $category => $names) {
            DB::table('dj_song_tags')->insert(array_map(fn (string $name, int $index) => [
                'category' => $category,
                'name' => $name,
                // As SongTag::keyFor() makes it, written out so later changes there don't change this
                'match_key' => preg_replace('/[^a-z0-9]+/', '', strtolower($name)),
                'position' => $index + 1,
                'is_hidden' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ], $names, array_keys($names)));
        }
    }

    /**
     * Reverse the migrations. The tables go with the migration that made them, so a DJ's own tags
     * aren't deleted here.
     */
    public function down(): void
    {
        //
    }
};
