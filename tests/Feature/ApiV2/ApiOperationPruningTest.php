<?php

namespace Tests\Feature\ApiV2;

use App\Models\ApiOperation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Feature\Tenancy\MakesCompanies;
use Tests\TestCase;

/**
 * API v2's operation records are kept 30 days, in every company: the
 * scheduled `tenants:prune` removes the older ones company by company.
 */
class ApiOperationPruningTest extends TestCase
{
    use MakesCompanies;
    use RefreshDatabase;

    public function test_operations_older_than_thirty_days_are_pruned_in_every_company(): void
    {
        $alpha = $this->makeCompany('alpha');
        $beta = $this->makeCompany('beta');
        foreach ([$alpha, $beta] as $company) {
            $company->run(function (): void {
                $user = User::factory()->create();
                $this->travel(-31)->days();
                $this->operation($user, 'old');
                $this->travelBack();
                $this->travel(-29)->days();
                $this->operation($user, 'recent');
                $this->travelBack();
            });
        }
        tenancy()->end();

        $this->artisan('tenants:prune')->assertSuccessful();

        foreach ([$alpha, $beta] as $company) {
            $this->assertSame(['recent'], $company->run(fn (): array => ApiOperation::query()->pluck('route')->all()));
        }
    }

    private function operation(User $user, string $route): void
    {
        ApiOperation::query()->create(['operation_id' => (string) Str::uuid(), 'user_id' => $user->id, 'route' => $route, 'fingerprint' => str_repeat('0', 64), 'status_code' => 201, 'response' => '{}']);
    }
}
