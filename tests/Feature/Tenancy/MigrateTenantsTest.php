<?php

namespace Tests\Feature\Tenancy;

use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;

class MigrateTenantsTest extends TestCase
{
    use MakesCompanies;
    use RefreshDatabase;

    public function test_every_company_is_migrated_and_one_failure_is_reported_without_stopping_the_others(): void
    {
        $this->makeCompany('alpha');
        $this->makeCompany('broken', ['tenancy_db_name' => $missing = $this->companyDatabaseName('missing')]);
        $this->makeCompany('resting', ['status' => 'suspended']);
        tenancy()->end();
        Tenant::query()->whereKeyNot(['alpha', 'broken', 'resting'])->delete();

        [$code, $report] = $this->migrateAll();

        $this->assertSame(1, $code);
        $this->assertStringContainsString('| alpha | migrated | Nothing to migrate. |', $report);
        $this->assertStringContainsString("| broken | FAILED | Its database {$missing} was not found. |", $report);
        $this->assertStringContainsString('| resting | migrated | Nothing to migrate. |', $report);
        $this->assertStringContainsString('1 of 3 companies failed', $report);
        // A missing database is reported, never created.
        $this->assertFalse((new Tenant)->database()->manager()->databaseExists($missing));
    }

    public function test_the_run_can_be_limited_to_some_companies(): void
    {
        $this->makeCompany('alpha');
        $this->makeCompany('beta', ['tenancy_db_name' => $this->companyDatabaseName('missing')]);
        tenancy()->end();

        [$code, $report] = $this->migrateAll(['--tenants' => ['alpha']]);

        $this->assertSame(0, $code);
        $this->assertStringContainsString('1 companies migrated.', $report);
        $this->assertStringNotContainsString('beta', $report);
    }

    /**
     * The command's exit code and its report, spaces squeezed. It runs
     * migrate inside itself, whose output the mocked one of artisan() would swallow.
     *
     * @param  array<string, mixed>  $options
     * @return array{int, string}
     */
    private function migrateAll(array $options = []): array
    {
        $output = new BufferedOutput;
        $code = Artisan::call('tenants:migrate-all', $options, $output);

        return [$code, preg_replace('/ +/', ' ', $output->fetch())];
    }
}
