<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Plays reported live keep their BPM and key too, so what to play next can follow a track that
 * isn't in the library yet, e.g. one streamed for the first time
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('dj_history_plays', function (Blueprint $table) {
            $table->decimal('bpm', 5, 2)->nullable()->after('title');
            $table->string('key', 3)->nullable()->after('bpm');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('dj_history_plays', function (Blueprint $table) {
            $table->dropColumn(['bpm', 'key']);
        });
    }
};
