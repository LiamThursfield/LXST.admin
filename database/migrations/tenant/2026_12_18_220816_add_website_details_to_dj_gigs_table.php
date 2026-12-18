<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a DJ's website shows about a gig: whether it's listed, its tags, description, image and
 * link, and labels shown in place of its times (e.g. "Late")
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('dj_gigs', function (Blueprint $table) {
            // Off by default, so gigs made from play history stay off the website until chosen
            $table->boolean('is_listed')->default(false)->index()->after('is_pinned');
            // A list of tag names, e.g. genres
            $table->json('tags')->nullable()->after('is_listed');
            $table->text('description')->nullable()->after('tags');
            $table->foreignId('image_file_id')->nullable()->after('description')->constrained('file_manager_files')->nullOnDelete();
            $table->string('link_label', 60)->nullable()->after('image_file_id');
            $table->string('link_url', 2048)->nullable()->after('link_label');
            // Shown in place of the time, e.g. "Late"; blank uses the DJ settings default
            $table->string('start_time_label', 30)->nullable()->after('link_url');
            $table->string('end_time_label', 30)->nullable()->after('start_time_label');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('dj_gigs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('image_file_id');
            $table->dropColumn(['is_listed', 'tags', 'description', 'link_label', 'link_url', 'start_time_label', 'end_time_label']);
        });
    }
};
