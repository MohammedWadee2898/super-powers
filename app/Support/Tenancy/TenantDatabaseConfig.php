<?php

namespace App\Support\Tenancy;

use Illuminate\Support\ConfigurationUrlParser;
use Illuminate\Support\Facades\DB;
use Stancl\Tenancy\Contracts\TenantDatabaseManager;
use Stancl\Tenancy\DatabaseConfig;

/**
 * How a company's database is reached. The central connection is the
 * template; the company's record may name another server and credentials
 * (`tenancy_db_host`, `_port`, `_username`, `_password`), which then also
 * serve to create and look up its database on that server. That is done on
 * a connection of its own, never the central one: CREATE DATABASE ends any
 * transaction open on the connection it runs on.
 */
class TenantDatabaseConfig extends DatabaseConfig
{
    /** The connection made only to create, find or drop a company's database on its server. */
    private const SERVER_CONNECTION = 'tenant_server';

    public function connection(): array
    {
        return $this->manager()->makeConnectionConfig($this->serverConfig(), $this->getName());
    }

    public function manager(): TenantDatabaseManager
    {
        $manager = parent::manager();
        config(['database.connections.'.self::SERVER_CONNECTION => [...$this->serverConfig(), 'database' => null]]);
        DB::purge(self::SERVER_CONNECTION);
        $manager->setConnection(self::SERVER_CONNECTION);

        return $manager;
    }

    /**
     * The template's settings with the company's own on top. A DB_URL is
     * spelled out first: left in, it would point the company back at the
     * central database.
     *
     * @return array<string, mixed>
     */
    private function serverConfig(): array
    {
        $template = (new ConfigurationUrlParser)->parseConfiguration(config('database.connections.'.$this->getTemplateConnectionName()));
        $own = $this->tenantConfig();

        // A server of its own is reached by its host, not the central server's socket.
        if (isset($own['host'])) {
            $template['unix_socket'] = '';
        }

        return array_merge($template, $own);
    }
}
