<?php

namespace App\Support\Tenancy;

use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\TenantDatabaseManagers\SQLiteDatabaseManager as BaseManager;

/**
 * SQLite databases for companies (development and tests): a name is a file
 * under database/, an absolute path is used as it is, and ":memory:" is a
 * database in memory.
 */
class SQLiteDatabaseManager extends BaseManager
{
    public function createDatabase(TenantWithDatabase $tenant): bool
    {
        $name = $tenant->database()->getName();

        return $name === ':memory:' || file_put_contents($this->path($name), '') !== false;
    }

    public function deleteDatabase(TenantWithDatabase $tenant): bool
    {
        $name = $tenant->database()->getName();

        return $name === ':memory:' || @unlink($this->path($name));
    }

    public function databaseExists(string $name): bool
    {
        return $name === ':memory:' || file_exists($this->path($name));
    }

    public function makeConnectionConfig(array $baseConfig, string $databaseName): array
    {
        $baseConfig['database'] = $this->path($databaseName);

        return $baseConfig;
    }

    private function path(string $name): string
    {
        return $name === ':memory:' || str_starts_with($name, '/') ? $name : database_path($name);
    }
}
