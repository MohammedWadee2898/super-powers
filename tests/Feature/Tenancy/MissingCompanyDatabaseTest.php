<?php

namespace Tests\Feature\Tenancy;

use App\Enums\TenantStatus;
use App\Models\Tenant;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use PDOException;
use Stancl\Tenancy\Bootstrappers\FilesystemTenancyBootstrapper;
use Tests\TestCase;

/**
 * A company whose database is gone answers 503 «الشركة غير متاحة مؤقتاً»
 * on the website and in the APIs, logged as that company's problem.
 */
class MissingCompanyDatabaseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $missing = function (): never {
            $connect = new PDOException("SQLSTATE[HY000] [1049] Unknown database 'tenant_gone'", 1049);
            throw new QueryException('tenant', 'select * from users', [], $connect);
        };
        Route::middleware('web')->get('/__missing-company', $missing);
        Route::get('/api/v2/__missing-company', $missing);
        Route::get('/api/mobile/__missing-company', $missing);
    }

    public function test_the_website_shows_the_arabic_unavailable_page_and_logs_the_company(): void
    {
        $company = tenant('id');
        Log::spy();

        $this->get('/__missing-company')
            ->assertStatus(503)
            ->assertHeader('Retry-After', '300')
            ->assertSee('الشركة غير متاحة مؤقتاً');

        // Still reported in full, with the exception itself, and marked as that company's.
        Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message, array $context): bool => $context['tenant_id'] === $company
            && $context['company_problem'] === 'database_missing' && $context['exception'] instanceof QueryException);
    }

    public function test_a_query_whose_values_mention_1049_is_still_a_server_error(): void
    {
        Route::middleware('web')->get('/__search-1049', function (): never {
            $failure = new PDOException('SQLSTATE[42S22]: Column not found', 0);
            $failure->errorInfo = ['42S22', 1054, 'Unknown column'];
            throw new QueryException('tenant', 'select * from subscriptions where full_name like ?', ['%[1049] Unknown database%'], $failure);
        });
        Route::middleware('web')->get('/__central-1049', function (): never {
            throw new QueryException(config('tenancy.database.central_connection'), 'select 1', [], new PDOException("SQLSTATE[HY000] [1049] Unknown database 'central'", 1049));
        });

        $this->get('/__search-1049')->assertStatus(500);
        $this->get('/__central-1049')->assertStatus(500);
    }

    public function test_the_apis_answer_a_json_503(): void
    {
        $this->getJson('/api/v2/__missing-company')
            ->assertStatus(503)
            ->assertJsonPath('code', 'server_error')
            ->assertJsonPath('message', 'الشركة غير متاحة مؤقتاً');

        tenancy()->initialize($this->makeTestTenant());
        $this->getJson('/api/mobile/__missing-company')
            ->assertStatus(503)
            ->assertExactJson(['message' => 'الشركة غير متاحة مؤقتاً']);
    }

    /**
     * The database is already gone when the company is opened (the local environment checks it): the first
     * bootstrapper throws, the others never run, and leaving the company must not fail in turn.
     */
    public function test_a_company_whose_database_is_gone_before_it_is_opened_answers_503_on_the_website_and_in_the_api(): void
    {
        $ghost = Tenant::query()->create([
            'id' => 'ghost',
            'name' => 'شركة بلا قاعدة',
            'status' => TenantStatus::Active,
            'tenancy_db_name' => 'ghost_missing_database',
            'install_defaults' => true,
        ]);
        $ghost->createDomain('ghost.company.test');
        tenancy()->end();
        // A request starts a fresh process: the paths this test's own opening of the test company saved are not there.
        $this->app->forgetInstance(FilesystemTenancyBootstrapper::class);
        $this->app['env'] = 'local';
        config(['session.driver' => 'database', 'cache.default' => 'database']);

        $this->get('http://ghost.company.test/login')
            ->assertStatus(503)
            ->assertHeader('Retry-After', '300')
            ->assertSee('الشركة غير متاحة مؤقتاً');
        $this->assertFalse(tenancy()->initialized);

        $this->getJson('http://ghost.company.test/api/v2/brand')
            ->assertStatus(503)
            ->assertJsonPath('code', 'server_error')
            ->assertJsonPath('message', 'الشركة غير متاحة مؤقتاً');
        $this->assertFalse(tenancy()->initialized);
    }
}
