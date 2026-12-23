<?php

namespace App\Console\Commands\Dj;

use App\Enums\TenantModule;
use App\Models\Dj\Library;
use App\Models\Tenant;
use App\Services\Dj\Import\CommentTagReader;
use App\Services\Dj\Tags\RekordboxTagger;
use Illuminate\Console\Command;

/**
 * For libraries imported before imports tagged songs (#302). Later imports do this themselves.
 */
class TagSongsFromRekordboxCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'dj:tag-from-rekordbox
        {--tenant= : The ID of a single tenant to tag songs for}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Tag songs from the My Tags and genres of libraries already imported, for every tenant with the DJ module';

    /**
     * Execute the console command.
     */
    public function handle(CommentTagReader $comments, RekordboxTagger $tagger): int
    {
        $tenantId = $this->option('tenant');

        $tenants = is_string($tenantId) && $tenantId !== ''
            ? Tenant::query()->whereKey($tenantId)->get()
            : Tenant::all();

        foreach ($tenants as $tenant) {
            /** @var Tenant $tenant */
            if (! $tenant->hasModule(TenantModule::Dj)) {
                continue;
            }

            $tenant->run(function () use ($tenant, $comments, $tagger): void {
                Library::query()->get()->each(fn (Library $library) => $comments->read($library));
                $changed = $tagger->syncAll();

                $this->info("Updated the tags of {$changed} songs for tenant: {$tenant->getTenantKey()}");
            });
        }

        return Command::SUCCESS;
    }
}
