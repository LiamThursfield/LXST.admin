<?php

declare(strict_types=1);

namespace Tests\Traits;

use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * RefreshDatabase for the central app's tests, rolling back the central connection by name.
 */
trait RefreshCentralDatabaseTrait
{
    use RefreshDatabase;

    /**
     * The database connections that should have transactions.
     *
     * The central connection is named explicitly rather than using the default connection: a
     * request to a tenant's domain initialises tenancy, which switches the default connection to
     * `tenant`. The test's central transaction was then never rolled back, and kept its locks on
     * the tenants and domains tables, so the next test's migrate:fresh waited on them forever and
     * the parallel test run hung.
     *
     * @return array<int, string>
     */
    protected function connectionsToTransact(): array
    {
        return [config('tenancy.database.central_connection')];
    }
}
