<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The song tags the DJ has linked playlists to, which the songs in them get (#306)
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('dj_library_playlist_song_tag', function (Blueprint $table) {
            $table->foreignId('library_playlist_id')->constrained('dj_library_playlists')->cascadeOnDelete();
            $table->foreignId('song_tag_id')->constrained('dj_song_tags')->cascadeOnDelete();

            $table->primary(['library_playlist_id', 'song_tag_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('dj_library_playlist_song_tag');
    }
};
