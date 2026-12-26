<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which copy of a song a setlist uses, when its library has several, e.g. an intro edit and the original
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('dj_song_list_items', function (Blueprint $table) {
            // Null uses the copy that's played the most
            $table->foreignId('library_track_id')->nullable()->after('canonical_track_id')->constrained('dj_library_tracks')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('dj_song_list_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('library_track_id');
        });
    }
};
