<?php

namespace Tests\Feature\Platform;

use App\Enums\TenantStatus;
use App\Models\Plan;
use App\Models\PlatformAuditLog;
use App\Models\Tenant;
use App\Models\TenantPlan;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * A company whose trial or plan has ended is suspended the next day, and
 * the panel lists those ending within a week. The adopted install and
 * companies without a plan are never touched.
 */
class ExpireCompaniesTest extends TestCase
{
    use RefreshDatabase;
    use WorksOnThePlatform;

    public function test_companies_whose_trial_or_plan_ended_are_suspended_and_audited(): void
    {
        $this->company('trial-over', TenantStatus::Trial, ['trial_ends_at' => today()->subDay()]);
        $this->company('plan-over', TenantStatus::Active, ['ends_at' => today()->subDay()]);
        $this->company('ends-today', TenantStatus::Active, ['ends_at' => today()]);
        // Moved off its trial (it paid): the old trial end no longer counts.
        $this->company('paid', TenantStatus::Active, ['trial_ends_at' => today()->subMonth(), 'ends_at' => today()->addYear()]);
        $this->company('already-stopped', TenantStatus::Suspended, ['ends_at' => today()->subMonth()]);
        $this->company('no-plan', TenantStatus::Active);
        // The adopted install, on a plan that ended.
        TenantPlan::query()->create(['tenant_id' => self::TENANT, 'plan_id' => Plan::factory()->create()->id, 'starts_at' => today()->subYear(), 'ends_at' => today()->subMonth()]);

        $this->artisan('platform:expire-companies')->expectsOutputToContain('2 companies suspended.')->assertSuccessful();

        $statuses = Tenant::query()->orderBy('id')->pluck('status', 'id')->map(fn (TenantStatus $status): string => $status->value)->all();
        $this->assertSame(['already-stopped' => 'suspended', 'ends-today' => 'active', 'no-plan' => 'active', 'paid' => 'active', 'plan-over' => 'suspended', self::TENANT => 'active', 'trial-over' => 'suspended'], $statuses);
        // MySQL keeps a JSON object's keys in its own order.
        $this->assertSameJson([
            'plan-over' => ['from' => 'active', 'to' => 'suspended', 'ended_on' => today()->subDay()->toDateString()],
            'trial-over' => ['from' => 'trial', 'to' => 'suspended', 'ended_on' => today()->subDay()->toDateString()],
        ], PlatformAuditLog::query()->where('action', 'company.expired')->orderBy('tenant_id')->pluck('details', 'tenant_id')->all());
    }

    public function test_it_runs_every_day(): void
    {
        $event = collect($this->app->make(Schedule::class)->events())->first(fn (Event $event): bool => str_contains($event->command, 'platform:expire-companies'));

        $this->assertSame('20 0 * * *', $event?->expression);
    }

    public function test_the_panel_lists_the_companies_ending_within_a_week(): void
    {
        $this->company('soon', TenantStatus::Trial, ['trial_ends_at' => today()->addDays(3)]);
        $this->company('today', TenantStatus::Active, ['ends_at' => today()]);
        $this->company('later', TenantStatus::Active, ['ends_at' => today()->addDays(8)]);
        $this->company('stopped', TenantStatus::Suspended, ['ends_at' => today()->addDay()]);
        $this->signInToThePanel();

        $this->get($this->panel())->assertInertia(fn (AssertableInertia $page) => $page->where('endingSoon', [
            ['id' => 'today', 'name' => 'شركة today', 'endsOn' => today()->toDateString(), 'onTrial' => false],
            ['id' => 'soon', 'name' => 'شركة soon', 'endsOn' => today()->addDays(3)->toDateString(), 'onTrial' => true],
        ]));
    }

    /**
     * A company record (no database is needed here) with a plan's dates, or no plan.
     *
     * @param  array<string, mixed>|null  $plan
     */
    private function company(string $id, TenantStatus $status, ?array $plan = null): void
    {
        Tenant::query()->create(['id' => $id, 'name' => "شركة {$id}", 'status' => $status]);

        if ($plan !== null) {
            TenantPlan::query()->create(['tenant_id' => $id, 'plan_id' => Plan::factory()->create()->id, 'starts_at' => today()->subYear(), ...$plan]);
        }
    }
}
