<?php

namespace Tests\Feature\Tenancy;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use PDOException;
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

        Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message, array $context): bool => $message === 'Company database is missing' && $context['tenant_id'] === $company);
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
}
