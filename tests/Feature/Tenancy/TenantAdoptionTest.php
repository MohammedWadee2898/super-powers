<?php

namespace Tests\Feature\Tenancy;

use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * The single-company install (MA) becomes the platform's first company on
 * its own database, as it is: nothing in it is migrated, seeded or changed.
 */
class TenantAdoptionTest extends TestCase
{
    use MakesCompanies;
    use RefreshDatabase;

    /** The single-company install's database. */
    private string $database;

    private string $disks;

    protected function setUp(): void
    {
        parent::setUp();

        // The install's database: migrated as it is live, with its staff and a branch with its own link.
        $install = $this->makeCompany('install');
        $this->database = $install->database()->getName();
        $install->run(function (): void {
            DB::table('users')->insert(['name' => 'مدير MA', 'username' => 'ma-owner', 'password' => Hash::make('ma-password'), 'role' => 'super_admin', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('branches')->insert(['name' => 'فرع الشمال', 'is_active' => true, 'domain' => 'north.ma-power.com', 'domain_enabled' => true, 'created_at' => now(), 'updated_at' => now()]);
        });
        $install->delete();
        tenancy()->end();

        $this->disks = sys_get_temp_dir().'/powercollect-disks-'.uniqid();
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($this->disks));
        config(['filesystems.disks.local.root' => "{$this->disks}/local", 'filesystems.disks.public.root' => "{$this->disks}/public"]);
        File::ensureDirectoryExists("{$this->disks}/local/brand");
        File::put("{$this->disks}/local/brand/brand.json", '{}');
        File::ensureDirectoryExists("{$this->disks}/public/company-documents");
        File::put("{$this->disks}/public/company-documents/licence.pdf", 'licence');
        File::put("{$this->disks}/public/.gitignore", '*');
    }

    public function test_the_single_company_database_is_adopted_unchanged_with_its_branch_links_and_files(): void
    {
        $before = $this->contentsOf($this->database);

        $this->artisan('tenants:adopt', ['id' => 'ma', 'name' => 'MA', '--domain' => ['ma-power.com', 'www.ma-power.com'], '--database' => $this->database])
            ->expectsOutputToContain('north.ma-power.com')
            ->assertSuccessful();

        $this->assertSame($before, $this->contentsOf($this->database));
        $tenant = Tenant::query()->findOrFail('ma');
        $this->assertFalse($tenant->getInternal('create_database'));
        $this->assertTrue($tenant->usesInstallDefaults());
        $this->assertSame(['ma-power.com', 'www.ma-power.com', 'north.ma-power.com'], $tenant->domains->sortBy('id')->pluck('domain')->values()->all());
        $this->assertSame('ma-power.com', $tenant->primaryDomain());

        // The files are in the company's folder now; the disks' own hidden files stay.
        $this->assertFileExists("{$this->disks}/local/tenantma/brand/brand.json");
        $this->assertFileExists("{$this->disks}/public/tenantma/company-documents/licence.pdf");
        $this->assertFileDoesNotExist("{$this->disks}/public/company-documents/licence.pdf");
        $this->assertFileExists("{$this->disks}/public/.gitignore");

        // Its staff sign in on its address as before.
        $this->post('https://ma-power.com/login', ['username' => 'ma-owner', 'password' => 'ma-password'])->assertRedirect('https://ma-power.com/dashboard');
        $this->assertSame('ma', tenant('id'));
    }

    public function test_a_database_that_is_not_a_company_database_is_refused_and_nothing_is_recorded(): void
    {
        $empty = (new Tenant)->forceFill(['tenancy_db_name' => $this->companyDatabaseName('empty')]);
        $empty->database()->manager()->createDatabase($empty);
        $this->beforeApplicationDestroyed(fn () => $empty->database()->manager()->deleteDatabase($empty));

        $this->artisan('tenants:adopt', ['id' => 'ma', 'name' => 'MA', '--domain' => ['ma-power.com'], '--database' => $empty->database()->getName()])
            ->expectsOutputToContain('not a company database')
            ->assertFailed();

        $this->assertNull(Tenant::query()->find('ma'));
        $this->assertFileExists("{$this->disks}/public/company-documents/licence.pdf");
    }

    public function test_a_database_without_a_super_admin_is_refused(): void
    {
        $install = (new Tenant)->forceFill(['id' => 'reader', 'tenancy_db_name' => $this->database]);
        config(['database.connections.reader' => $install->database()->connection()]);
        DB::connection('reader')->table('users')->where('role', 'super_admin')->delete();
        DB::purge('reader');

        $this->artisan('tenants:adopt', ['id' => 'ma', 'name' => 'MA', '--domain' => ['ma-power.com'], '--database' => $this->database])
            ->expectsOutputToContain('no Super Admin')
            ->assertFailed();

        $this->assertNull(Tenant::query()->find('ma'));
    }

    public function test_a_database_another_company_uses_is_refused(): void
    {
        $alpha = $this->makeCompany('alpha');

        $this->artisan('tenants:adopt', ['id' => 'ma', 'name' => 'MA', '--domain' => ['ma-power.com'], '--database' => $alpha->database()->getName()])
            ->expectsOutputToContain('Another company already uses the database')
            ->assertFailed();

        $this->assertNull(Tenant::query()->find('ma'));
        $this->assertFileExists("{$this->disks}/public/company-documents/licence.pdf");
    }

    /**
     * Every row of every table in the database, to show nothing in it changed.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private function contentsOf(string $database): array
    {
        $tenant = (new Tenant)->forceFill(['id' => 'reader', 'tenancy_db_name' => $database]);
        config(['database.connections.reader' => $tenant->database()->connection()]);

        try {
            $schema = DB::connection('reader')->getSchemaBuilder();

            return collect($schema->getTableListing($schema->getCurrentSchemaListing(), schemaQualified: false))
                ->mapWithKeys(fn (string $table): array => [$table => DB::connection('reader')->table($table)->get()->map(fn (object $row): array => (array) $row)->all()])
                ->all();
        } finally {
            DB::purge('reader');
        }
    }
}
