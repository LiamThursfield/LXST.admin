<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Song tags (#300): the list a DJ describes songs with, and which songs have them. They're on the
 * song itself, so every library shares them.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('dj_song_tags', function (Blueprint $table) {
            $table->id();
            // SongTagCategory: genre, mood, moment, setting, general or energy
            $table->string('category', 20);
            $table->string('name', 60);
            // The name without case, punctuation or spaces, e.g. "Afro House" → "afrohouse"
            $table->string('match_key', 60);
            // Its place in its category; energy tags' are their level, 1 to 5
            $table->unsignedSmallInteger('position')->default(0);
            // No longer offered, but kept on the songs that have it
            $table->boolean('is_hidden')->default(false);
            $table->timestamps();

            $table->unique(['category', 'match_key']);
        });

        Schema::create('dj_canonical_track_song_tag', function (Blueprint $table) {
            $table->id();
            $table->foreignId('canonical_track_id')->constrained('dj_canonical_tracks')->cascadeOnDelete();
            $table->foreignId('song_tag_id')->constrained('dj_song_tags')->cascadeOnDelete();
            // SongTagSource: manual, rekordbox or ai
            $table->string('source', 20);
            // Manual rows only: taken off by hand, so no other source's row for the tag counts
            $table->boolean('is_removed')->default(false);
            // AI rows only: when someone checked it
            $table->timestamp('reviewed_at')->nullable();
            // Who added or removed it by hand
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->unique(['canonical_track_id', 'song_tag_id', 'source'], 'dj_track_song_tag_source_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('dj_canonical_track_song_tag');
        Schema::dropIfExists('dj_song_tags');
    }
};
