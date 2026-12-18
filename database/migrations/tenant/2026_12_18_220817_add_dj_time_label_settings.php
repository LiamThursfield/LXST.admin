<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/**
 * Labels a website shows in place of a gig's start or end time (e.g. "Late"), unless the gig has its own
 */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('dj.default_start_time_label', null);
        $this->migrator->add('dj.default_end_time_label', null);
    }

    public function down(): void
    {
        $this->migrator->delete('dj.default_start_time_label');
        $this->migrator->delete('dj.default_end_time_label');
    }
};
