<?php

namespace Tests;

use App\Enums\TenantStatus;
use App\Models\Tenant;
use App\Support\Messaging\ProviderUrlGuard;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\ConfigurationUrlParser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Database\Models\Domain;
use Stancl\Tenancy\Events\TenancyBootstrapped;

abstract class TestCase extends BaseTestCase
{
    /**
     * The company every test runs in, opened on http://localhost: the
     * single-company install as adopted, so the server's SMS account and
     * default identity are its own.
     */
    protected const TENANT = 'test';

    /**
     * Its addresses: localhost first (its main one), then those the tests
     * that use branch links give its main site.
     */
    protected const TENANT_DOMAINS = ['localhost', 'admin.company.test', 'company.test'];

    /**
     * The central database and the test company's, both rolled back after
     * each test (RefreshDatabase), set before the traits run.
     *
     * @var list<string>
     */
    protected array $connectionsToTransact = [];

    /**
     * Pages render without compiled assets or a running SSR service, so the
     * tests pass on a fresh checkout and in CI, which only installs the
     * PHP dependencies.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        config(['inertia.ssr.enabled' => false]);

        // Host names in tests stand for a public address; real DNS is never asked.
        ProviderUrlGuard::resolveUsing(fn (string $host): array => ['93.184.216.34']);
        $this->beforeApplicationDestroyed(fn () => ProviderUrlGuard::resolveUsing(null));
    }

    /**
     * Every test runs inside the test company, as a request to its address
     * would. Both databases are migrated once per process: the central one
     * (with the company and its domain) and the company's own, an in-memory
     * database on SQLite or `<central>_tenant` on MySQL.
     */
    protected function setUpTraits()
    {
        $central = config('tenancy.database.central_connection');
        tenancy()->initialize($this->makeTestTenant());
        $this->connectionsToTransact = [$central, 'tenant'];

        if (! RefreshDatabaseState::$migrated) {
            $this->migrateCentralAndTestTenant();
        }

        // RefreshDatabase brings back both in-memory databases itself; any other test still needs the central one to find the company.
        if (! isset(class_uses_recursive(static::class)[RefreshDatabase::class]) && isset(RefreshDatabaseState::$inMemoryConnections[$central])) {
            DB::connection($central)->setPdo(RefreshDatabaseState::$inMemoryConnections[$central]);
        }

        $traits = parent::setUpTraits();

        // Coming back to the test company after work in another finds its database as the test began.
        Event::listen(TenancyBootstrapped::class, function (TenancyBootstrapped $event): void {
            if ($event->tenancy->tenant?->getTenantKey() === self::TENANT) {
                $this->reattachTestTenantDatabase();
            }
        });

        return $traits;
    }

    /**
     * A test that entered another company, or left the test company, is put
     * back in it before its transactions are rolled back.
     */
    protected function tearDown(): void
    {
        if ($this->app !== null && tenant()?->getTenantKey() !== self::TENANT) {
            tenancy()->initialize($this->makeTestTenant());
        }

        parent::tearDown();
    }

    protected function makeTestTenant(): Tenant
    {
        $tenant = (new Tenant)->forceFill([
            'id' => self::TENANT,
            'name' => 'شركة الاختبار',
            'status' => TenantStatus::Active,
            'tenancy_db_name' => $this->defaultTenantDatabase(),
            'install_defaults' => true,
        ]);

        return $tenant->setRelation('domains', new Collection(array_map(fn (string $domain): Domain => (new Domain)->forceFill(['domain' => $domain, 'tenant_id' => self::TENANT]), self::TENANT_DOMAINS)));
    }

    /**
     * Entering another company drops the test company's connection, and
     * with it the test's transaction (data the test made there is gone,
     * as on MySQL). Its database comes back, in a fresh transaction.
     */
    private function reattachTestTenantDatabase(): void
    {
        $connection = DB::connection('tenant');

        if ($pdo = RefreshDatabaseState::$inMemoryConnections['tenant'] ?? null) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $connection->setPdo($pdo);
        }

        if (isset(class_uses_recursive(static::class)[RefreshDatabase::class])) {
            $connection->setTransactionManager($this->app['db.transactions']);
            $connection->beginTransaction();
        }
    }

    private function migrateCentralAndTestTenant(): void
    {
        $central = config('tenancy.database.central_connection');
        $kernel = $this->app[Kernel::class];
        $tenant = tenant();
        $manager = $tenant->database()->manager();

        if (! $manager->databaseExists($tenant->database()->getName())) {
            $manager->createDatabase($tenant);
        }

        $kernel->call('migrate:fresh', ['--database' => $central]);
        $kernel->call('migrate:fresh', ['--database' => 'tenant', '--path' => database_path('migrations/tenant'), '--realpath' => true]);
        $saved = Tenant::query()->create($tenant->only(['id', 'name', 'status', 'tenancy_db_name', 'install_defaults']));

        foreach (self::TENANT_DOMAINS as $domain) {
            $saved->createDomain($domain);
        }

        $kernel->setArtisan(null);

        foreach ($this->connectionsToTransact as $name) {
            if (config("database.connections.{$name}.database") === ':memory:') {
                RefreshDatabaseState::$inMemoryConnections[$name] = DB::connection($name)->getPdo();
            }
        }

        RefreshDatabaseState::$migrated = true;
    }

    /**
     * The test company's database: in memory beside an in-memory central one, else named after it.
     */
    private function defaultTenantDatabase(): string
    {
        $central = (new ConfigurationUrlParser)->parseConfiguration(config('database.connections.'.config('tenancy.database.central_connection')));

        return $central['database'] === ':memory:' ? ':memory:' : $central['database'].'_tenant';
    }

    /**
     * Two values saved in a JSON column are the same: MySQL keeps an object's
     * keys in its own order (SQLite keeps the written one), so the keys of
     * every object are compared sorted, while lists keep their order.
     *
     * @param  array<array-key, mixed>  $expected
     * @param  array<array-key, mixed>|null  $actual
     */
    protected function assertSameJson(array $expected, ?array $actual): void
    {
        $this->assertSame($this->sortedKeys($expected), $actual === null ? null : $this->sortedKeys($actual));
    }

    /**
     * @param  array<array-key, mixed>  $value
     * @return array<array-key, mixed>
     */
    private function sortedKeys(array $value): array
    {
        $value = array_map(fn (mixed $item): mixed => is_array($item) ? $this->sortedKeys($item) : $item, $value);

        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }
}
