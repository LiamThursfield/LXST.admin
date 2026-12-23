<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What My Tag and genre names from Rekordbox mean (#302), where they aren't simply a song tag's own
 * name: other tags, or nothing
 */
return new class extends Migration
{
    /** Names every site ignores to start with, as they're Rekordbox housekeeping rather than about the song */
    private const array IGNORED = ['Local Files', 'Next Gig To Play', 'My Comment', 'Other'];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('dj_song_tag_names', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            // The name without case, punctuation or spaces, as song tags' match keys are
            $table->string('match_key')->unique();
            $table->boolean('is_ignored')->default(false);
            $table->timestamps();
        });

        Schema::create('dj_song_tag_name_song_tag', function (Blueprint $table) {
            $table->foreignId('song_tag_name_id')->constrained('dj_song_tag_names')->cascadeOnDelete();
            $table->foreignId('song_tag_id')->constrained('dj_song_tags')->cascadeOnDelete();

            $table->primary(['song_tag_name_id', 'song_tag_id']);
        });

        $now = now();

        DB::table('dj_song_tag_names')->insert(array_map(fn (string $name) => [
            'name' => $name,
            // As SongTag::keyFor() makes it, written out so later changes there don't change this
            'match_key' => preg_replace('/[^a-z0-9]+/', '', strtolower($name)),
            'is_ignored' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ], self::IGNORED));
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('dj_song_tag_name_song_tag');
        Schema::dropIfExists('dj_song_tag_names');
    }
};
