<?php

namespace Tests\Feature\Tenancy;

use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Stancl\Tenancy\TenantDatabaseManagers\MySQLDatabaseManager;
use Tests\TestCase;

/**
 * A company's database is on the central server unless its record names
 * another server or user; moving one company is a change to its record.
 */
class TenantDatabaseConnectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // The central server as a hosting panel gives it: one URL, with a socket left in the settings.
        config([
            'database.connections.central_mysql' => [
                'driver' => 'mysql',
                'url' => 'mysql://platform:central-secret@db.central.internal:3306/superpowers',
                'unix_socket' => '/var/run/mysqld/mysqld.sock',
                'charset' => 'utf8mb4',
                'collation' => 'utf8mb4_unicode_ci',
                'prefix' => '',
            ],
            'tenancy.database.template_tenant_connection' => 'central_mysql',
        ]);
    }

    public function test_a_company_without_connection_details_uses_the_central_server(): void
    {
        $connection = $this->companyWith(['tenancy_db_name' => 'tenantnorth'])->database()->connection();

        $this->assertSame('db.central.internal', $connection['host']);
        $this->assertSame('platform', $connection['username']);
        $this->assertSame('central-secret', $connection['password']);
        // The URL names the central database; the company's own name wins.
        $this->assertSame('tenantnorth', $connection['database']);
        $this->assertArrayNotHasKey('url', $connection);
    }

    public function test_a_company_on_its_own_server_is_reached_and_managed_there_with_its_own_credentials(): void
    {
        $tenant = $this->companyWith([
            'tenancy_db_name' => 'north_live',
            'tenancy_db_host' => 'db.north.example',
            'tenancy_db_port' => '3307',
            'tenancy_db_username' => 'north_user',
            'tenancy_db_password' => 'north-secret',
        ]);

        $connection = $tenant->database()->connection();
        $this->assertSame(['db.north.example', '3307', 'north_live', 'north_user', 'north-secret', ''], [
            $connection['host'], $connection['port'], $connection['database'], $connection['username'], $connection['password'], $connection['unix_socket'],
        ]);

        // Its database is created, found and dropped on its server, with its user, never on the central connection.
        $manager = $tenant->database()->manager();
        $this->assertInstanceOf(MySQLDatabaseManager::class, $manager);
        $server = config('database.connections.tenant_server');
        $this->assertSame(['db.north.example', 'north_user', 'north-secret', null], [$server['host'], $server['username'], $server['password'], $server['database']]);
    }

    public function test_the_database_password_is_kept_encrypted(): void
    {
        $this->companyWith(['tenancy_db_name' => 'north_live', 'tenancy_db_password' => 'north-secret'])->save();

        $stored = DB::connection(config('tenancy.database.central_connection'))->table('tenants')->where('id', 'north')->value('data');
        $this->assertStringNotContainsString('north-secret', $stored);
        $this->assertSame('north-secret', Tenant::query()->findOrFail('north')->tenancy_db_password);
    }

    public function test_the_database_credentials_never_leave_the_record(): void
    {
        $this->companyWith(['tenancy_db_name' => 'north_live', 'tenancy_db_username' => 'north_user', 'tenancy_db_password' => 'north-secret'])->save();

        $tenant = Tenant::query()->findOrFail('north');

        $this->assertArrayNotHasKey('tenancy_db_password', $tenant->toArray());
        $this->assertArrayNotHasKey('tenancy_db_username', $tenant->toArray());
        $this->assertStringNotContainsString('north-secret', $tenant->toJson());
    }

    public function test_a_server_database_name_that_is_not_plain_is_refused_before_it_reaches_sql(): void
    {
        $this->artisan('tenants:create', ['id' => 'north', 'name' => 'الشمال', '--domain' => 'north.test', '--database' => 'north`; DROP DATABASE superpowers; --', '--existing-database' => true])
            ->expectsOutputToContain('A database name is 1 to 64 letters')
            ->assertFailed();

        $this->assertNull(Tenant::query()->find('north'));
    }

    /**
     * @param  array<string, string>  $attributes
     */
    private function companyWith(array $attributes): Tenant
    {
        return (new Tenant)->forceFill(['id' => 'north', 'name' => 'الشمال', ...$attributes]);
    }
}
