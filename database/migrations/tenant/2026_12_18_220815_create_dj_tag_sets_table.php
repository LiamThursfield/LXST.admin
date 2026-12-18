<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Named sets of gig tags (e.g. "Club night": Afro House, R&B, Hip-Hop), to add to a gig in one go
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('dj_tag_sets', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            // A list of tag names, in the order they're shown
            $table->json('tags');
            // At most one: its tags fill in a new gig's
            $table->boolean('is_default')->default(false)->index();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('dj_tag_sets');
    }
};
