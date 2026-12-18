<?php

namespace Tests\Feature\Tenancy;

use App\Enums\UserRole;
use App\Models\Permission;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class TenantProvisioningTest extends TestCase
{
    use MakesCompanies;
    use RefreshDatabase;

    public function test_a_company_is_created_with_a_new_database_ready_to_sign_in(): void
    {
        config(['tenancy.subdomain_base' => 'superpowers.test']);
        $database = $this->companyDatabaseName('north');

        $this->artisan('tenants:create', ['id' => 'north', 'name' => 'كهرباء الشمال', '--database' => $database, '--admin-username' => 'owner'])
            ->expectsOutputToContain('The company north is ready at north.superpowers.test.')
            ->expectsOutputToContain('Password (shown once)')
            ->assertSuccessful();
        $tenant = $this->dropAfterwards(Tenant::query()->findOrFail('north'));

        $this->assertSame(['north.superpowers.test'], $tenant->domains->pluck('domain')->all());
        $this->assertTrue($tenant->isActive());
        $this->assertFalse($tenant->usesInstallDefaults());
        $this->assertTrue($tenant->database()->manager()->databaseExists($database));
        $tenant->run(function (): void {
            $this->assertSame(count(File::glob(database_path('migrations/tenant/*.php'))), DB::table('migrations')->count());
            $this->assertGreaterThan(0, Permission::query()->count());
            $this->assertSame(UserRole::SuperAdmin, User::query()->where('username', 'owner')->sole()->role);
        });
    }

    public function test_a_company_can_use_an_empty_database_made_beforehand_on_the_hosting_panel(): void
    {
        $database = $this->companyDatabaseName('south');
        $this->dropAfterwards($this->makeEmptyDatabase($database));

        $this->artisan('tenants:create', ['id' => 'south', 'name' => 'كهرباء الجنوب', '--domain' => 'power-south.com', '--database' => $database, '--existing-database' => true])
            ->assertSuccessful();

        $tenant = Tenant::query()->findOrFail('south');
        $this->assertSame(['power-south.com'], $tenant->domains->pluck('domain')->all());
        $this->assertSame(1, $tenant->run(fn (): int => User::query()->where('role', UserRole::SuperAdmin)->count()));
    }

    public function test_a_company_keeps_its_database_name_when_the_prefix_changes_later(): void
    {
        // A database made on the hosting panel under the name the prefix gives, and no --database.
        $database = $this->companyDatabaseName('west');
        config(['tenancy.database.prefix' => Str::before($database, 'west'), 'tenancy.database.suffix' => Str::after($database, 'west')]);
        $this->dropAfterwards($this->makeEmptyDatabase($database));
        $this->artisan('tenants:create', ['id' => 'west', 'name' => 'الغرب', '--domain' => 'west.test', '--existing-database' => true])->assertSuccessful();
        // One made before names were kept: the migration writes down the name it uses now.
        Tenant::query()->create(['id' => 'older', 'name' => 'قديمة']);
        $olderName = Tenant::query()->findOrFail('older')->database()->getName();
        (require database_path('migrations/2026_12_17_000003_record_company_database_names.php'))->up();

        config(['tenancy.database.prefix' => 'changed_', 'tenancy.database.suffix' => '']);

        $this->assertSame($database, Tenant::query()->findOrFail('west')->database()->getName());
        $this->assertSame(1, Tenant::query()->findOrFail('west')->run(fn (): int => User::query()->where('role', UserRole::SuperAdmin)->count()));
        $this->assertSame($olderName, Tenant::query()->findOrFail('older')->database()->getName());
    }

    public function test_a_failed_setup_of_an_empty_database_made_beforehand_leaves_it_empty_to_prepare_again(): void
    {
        $database = $this->companyDatabaseName('south');
        $premade = $this->dropAfterwards($this->makeEmptyDatabase($database));
        $command = ['id' => 'south', 'name' => 'كهرباء الجنوب', '--domain' => 'power-south.com', '--database' => $database, '--existing-database' => true];
        $this->mock(PermissionSeeder::class, fn ($mock) => $mock->shouldReceive('run')->once()->andThrow(new RuntimeException('Seeding failed.')));

        $this->artisan('tenants:create', $command)->expectsOutputToContain('Seeding failed.')->assertFailed();

        $this->assertNull(Tenant::query()->find('south'));
        $this->assertTrue($premade->database()->manager()->databaseExists($database));
        $this->assertSame([], $premade->run(fn (): array => Schema::getTableListing(Schema::getCurrentSchemaListing())));
        $this->instance(PermissionSeeder::class, new PermissionSeeder);
        $this->artisan('tenants:create', $command)->assertSuccessful();
        $this->assertSame(1, Tenant::query()->findOrFail('south')->run(fn (): int => User::query()->where('role', UserRole::SuperAdmin)->count()));
    }

    public function test_a_database_an_earlier_attempt_left_half_migrated_is_taken_up_where_it_stopped(): void
    {
        $database = $this->companyDatabaseName('south');
        $premade = $this->dropAfterwards($this->makeEmptyDatabase($database));
        $premade->run(function (): void {
            Artisan::call('migrate', ['--database' => 'tenant', '--path' => database_path('migrations/tenant'), '--realpath' => true, '--force' => true]);
            Artisan::call('migrate:rollback', ['--database' => 'tenant', '--path' => database_path('migrations/tenant'), '--realpath' => true, '--force' => true, '--step' => 1]);
        });

        $this->artisan('tenants:create', ['id' => 'south', 'name' => 'كهرباء الجنوب', '--domain' => 'power-south.com', '--database' => $database, '--existing-database' => true])
            ->assertSuccessful();

        Tenant::query()->findOrFail('south')->run(function (): void {
            $this->assertSame(count(File::glob(database_path('migrations/tenant/*.php'))), DB::table('migrations')->count());
            $this->assertSame(1, User::query()->where('role', UserRole::SuperAdmin)->count());
        });
    }

    public function test_another_applications_database_with_an_empty_users_table_is_refused_and_left_alone(): void
    {
        $database = $this->companyDatabaseName('south');
        $premade = $this->dropAfterwards($this->makeEmptyDatabase($database));
        $premade->run(function (): void {
            Schema::create('migrations', fn ($table) => [$table->id(), $table->string('migration'), $table->integer('batch')]);
            DB::table('migrations')->insert(['migration' => '2020_01_01_000000_create_orders_table', 'batch' => 1]);
            Schema::create('users', fn ($table) => $table->id());
            Schema::create('orders', fn ($table) => [$table->id(), $table->string('reference')]);
            DB::table('orders')->insert(['reference' => 'ORD-1']);
        });

        $this->artisan('tenants:create', ['id' => 'south', 'name' => 'كهرباء الجنوب', '--domain' => 'power-south.com', '--database' => $database, '--existing-database' => true])
            ->expectsOutputToContain('not a company setup left unfinished')
            ->assertFailed();

        $this->assertNull(Tenant::query()->find('south'));
        $premade->run(function (): void {
            $this->assertSame(['ORD-1'], DB::table('orders')->pluck('reference')->all());
            $this->assertEqualsCanonicalizing(['migrations', 'orders', 'users'], Schema::getTableListing(Schema::getCurrentSchemaListing(), schemaQualified: false));
        });
    }

    public function test_a_database_that_is_not_there_leaves_no_company_behind(): void
    {
        $this->artisan('tenants:create', ['id' => 'east', 'name' => 'الشرق', '--domain' => 'east.test', '--database' => $this->companyDatabaseName('east'), '--existing-database' => true])
            ->expectsOutputToContain('does not exist')
            ->assertFailed();

        $this->assertNull(Tenant::query()->find('east'));
        $this->assertDatabaseMissing('domains', ['domain' => 'east.test'], config('tenancy.database.central_connection'));
    }

    public function test_a_database_that_already_exists_is_never_overwritten_nor_dropped(): void
    {
        $database = $this->companyDatabaseName('west');
        $this->dropAfterwards($this->makeEmptyDatabase($database));

        $this->artisan('tenants:create', ['id' => 'west', 'name' => 'الغرب', '--domain' => 'west.test', '--database' => $database])->assertFailed();

        $this->assertNull(Tenant::query()->find('west'));
        $this->assertTrue((new Tenant)->database()->manager()->databaseExists($database));
    }

    public function test_a_database_that_already_holds_a_company_is_left_to_adoption(): void
    {
        $existing = $this->makeCompany('alpha');
        // Its record gone, as the single-company install's database before adoption.
        $existing->delete();

        $this->artisan('tenants:create', ['id' => 'copy', 'name' => 'نسخة', '--domain' => 'copy.test', '--database' => $existing->database()->getName(), '--existing-database' => true])
            ->expectsOutputToContain('tenants:adopt')
            ->assertFailed();

        $this->assertNull(Tenant::query()->find('copy'));
    }

    public function test_a_database_another_company_uses_is_refused(): void
    {
        $alpha = $this->makeCompany('alpha');

        $this->artisan('tenants:create', ['id' => 'copy', 'name' => 'نسخة', '--domain' => 'copy.test', '--database' => $alpha->database()->getName(), '--existing-database' => true])
            ->expectsOutputToContain('Another company already uses the database')
            ->assertFailed();

        $this->assertNull(Tenant::query()->find('copy'));
    }

    public function test_the_platform_addresses_cannot_be_a_company_address(): void
    {
        config(['tenancy.central_domains' => ['superpowers.test'], 'tenancy.subdomain_base' => 'companies.test']);

        $this->artisan('tenants:create', ['id' => 'central', 'name' => 'المنصة', '--domain' => 'superpowers.test'])->expectsOutputToContain("the platform's own address")->assertFailed();
        $this->artisan('tenants:create', ['id' => 'base', 'name' => 'الأساس', '--domain' => 'Companies.test'])->expectsOutputToContain("the platform's own address")->assertFailed();

        $this->assertSame(['test'], Tenant::query()->pluck('id')->all());
    }

    public function test_codes_and_addresses_must_be_usable(): void
    {
        $this->artisan('tenants:create', ['id' => 'Bad Code', 'name' => 'خطأ', '--domain' => 'bad.test'])->assertFailed();
        $this->artisan('tenants:create', ['id' => 'nodomain', 'name' => 'بلا عنوان'])->expectsOutputToContain('TENANCY_SUBDOMAIN_BASE')->assertFailed();
        $this->artisan('tenants:create', ['id' => 'taken', 'name' => 'مأخوذ', '--domain' => 'localhost'])->assertFailed();

        $this->assertSame(['test'], Tenant::query()->pluck('id')->all());
    }

    private function makeEmptyDatabase(string $name): Tenant
    {
        $tenant = (new Tenant)->forceFill(['id' => 'empty', 'tenancy_db_name' => $name]);
        $tenant->database()->manager()->createDatabase($tenant);

        return $tenant;
    }

    private function dropAfterwards(Tenant $tenant): Tenant
    {
        $this->beforeApplicationDestroyed(fn () => $tenant->database()->manager()->deleteDatabase($tenant));

        return $tenant;
    }
}
