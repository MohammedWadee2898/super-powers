<?php

namespace Tests\Feature\Platform;

use App\Enums\TenantStatus;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\TenantPayment;
use App\Models\TenantPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * QA reproduction for docs/qa/code.md H1 (not part of the suite): a trial made
 * without months (ends_at NULL, as NewCompany saves it) becomes open-ended
 * after its first payment. Copy to tests/Feature/Platform/ and run it.
 */
class TrialPaymentRepro extends TestCase
{
    use RefreshDatabase;
    use WorksOnThePlatform;

    public function test_a_trial_without_a_paid_end_gets_an_end_from_its_first_payment(): void
    {
        $this->freezeTime();
        $plan = Plan::factory()->create(['price' => 30, 'currency' => 'USD']);
        Tenant::query()->create(['id' => 'north', 'name' => 'شركة الشمال', 'status' => TenantStatus::Trial]);
        TenantPlan::query()->create(['tenant_id' => 'north', 'plan_id' => $plan->id, 'starts_at' => today(), 'ends_at' => null, 'trial_ends_at' => today()->addDays(14)]);
        $this->signInToThePanel();

        $this->post($this->panel('/companies/north/payments'), ['plan_id' => $plan->id, 'months' => 3, 'amount' => 90, 'currency' => 'USD', 'method' => 'bank_transfer', 'paid_on' => today()->toDateString()])
            ->assertSessionHasNoErrors();

        $this->assertNotNull(TenantPayment::query()->sole()->period_ends_on, 'The payment covers no end date.');
        $this->assertNotNull(TenantPlan::query()->where('tenant_id', 'north')->value('ends_at'), 'The paid plan never ends.');
    }
}
