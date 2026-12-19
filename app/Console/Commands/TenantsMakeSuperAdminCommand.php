<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\Authorisation\Enums\Role as RoleEnum;
use Database\Seeders\RoleUserSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Gives a tenant the default Super Admin test user from {@see RoleUserSeeder}, without seeding
 * anything else. Its password is a known one, so it only runs in the local environment, with no
 * way to force it elsewhere. Safe to re-run: an existing user is reset to the default password
 * and role.
 */
#[Signature('tenants:make-super-admin
    {tenant : The ID of the tenant to add the user to}')]
#[Description('Create (or reset) the default Super Admin test user in a tenant')]
class TenantsMakeSuperAdminCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        if (! app()->isLocal()) {
            $this->error('This user has a known test password, so it only runs in the local environment.');

            return self::FAILURE;
        }

        $tenantId = $this->argument('tenant');
        $tenantId = is_string($tenantId) ? $tenantId : '';
        $tenant = Tenant::query()->find($tenantId);

        if (! $tenant instanceof Tenant) {
            $this->error("No tenant with the ID {$tenantId}.");

            return self::FAILURE;
        }

        $tenant->run(fn () => RoleUserSeeder::seedUserFor(RoleEnum::SuperAdmin));

        $details = RoleUserSeeder::USERS[RoleEnum::SuperAdmin->value];
        $this->info("Super Admin ready in tenant {$tenant->getTenantKey()}: sign in as {$details['email']} (password in Database\\Seeders\\RoleUserSeeder).");

        return self::SUCCESS;
    }
}
