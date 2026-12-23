<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rekordbox's playlists, per library, and the tracks in them in order
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('dj_library_playlists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('library_id')->constrained('dj_libraries')->cascadeOnDelete();
            // The playlist's ID in the source, so re-imports update rather than duplicate
            $table->string('source_playlist_id');
            $table->string('name');
            // The names of the folders it's in, outermost first. A list, as names can have slashes.
            $table->json('folders');
            // Its place among the library's playlists, as Rekordbox lists them
            $table->unsignedInteger('position');
            $table->timestamps();

            $table->unique(['library_id', 'source_playlist_id']);
        });

        Schema::create('dj_library_playlist_track', function (Blueprint $table) {
            $table->foreignId('library_playlist_id')->constrained('dj_library_playlists')->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->foreignId('library_track_id')->constrained('dj_library_tracks')->cascadeOnDelete();

            // By position, as a playlist can have a track more than once
            $table->primary(['library_playlist_id', 'position']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('dj_library_playlist_track');
        Schema::dropIfExists('dj_library_playlists');
    }
};
