<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How a setlist's songs should mix into each other, to rate its transitions
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('dj_song_lists', function (Blueprint $table) {
            // MixingRules: null uses the defaults
            $table->json('mixing_rules')->nullable()->after('visibility');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('dj_song_lists', function (Blueprint $table) {
            $table->dropColumn('mixing_rules');
        });
    }
};
