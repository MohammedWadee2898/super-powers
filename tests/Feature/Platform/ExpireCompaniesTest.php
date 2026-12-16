<?php

namespace Tests\Feature\Platform;

use App\Enums\TenantStatus;
use App\Models\Plan;
use App\Models\PlatformAuditLog;
use App\Models\Tenant;
use App\Models\TenantPlan;
use App\Support\Platform\CompanyLifecycle;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * A company whose trial or plan has ended works through its grace, then is
 * suspended, and the panel lists those ending within a week or in their
 * grace. The adopted install and companies without a plan are never touched.
 */
class ExpireCompaniesTest extends TestCase
{
    use RefreshDatabase;
    use WorksOnThePlatform;

    public function test_companies_whose_trial_or_plan_ended_are_suspended_after_their_grace_and_audited(): void
    {
        config(['platform.grace_days' => 3]);
        $this->company('trial-over', TenantStatus::Trial, ['trial_ends_at' => today()->subDays(4)]);
        $this->company('plan-over', TenantStatus::Active, ['ends_at' => today()->subDays(4)]);
        // The last day of its grace: it still works.
        $this->company('in-grace', TenantStatus::Active, ['ends_at' => today()->subDays(3)]);
        $this->company('ends-today', TenantStatus::Active, ['ends_at' => today()]);
        // Moved off its trial (it paid): the old trial end no longer counts.
        $this->company('paid', TenantStatus::Active, ['trial_ends_at' => today()->subMonth(), 'ends_at' => today()->addYear()]);
        $this->company('already-stopped', TenantStatus::Suspended, ['ends_at' => today()->subMonth()]);
        $this->company('no-plan', TenantStatus::Active);
        // The adopted install, on a plan that ended.
        TenantPlan::query()->create(['tenant_id' => self::TENANT, 'plan_id' => Plan::factory()->create()->id, 'starts_at' => today()->subYear(), 'ends_at' => today()->subMonth()]);

        $this->artisan('platform:expire-companies')->expectsOutputToContain('2 companies suspended.')->assertSuccessful();

        $statuses = Tenant::query()->orderBy('id')->pluck('status', 'id')->map(fn (TenantStatus $status): string => $status->value)->all();
        $this->assertSame(['already-stopped' => 'suspended', 'ends-today' => 'active', 'in-grace' => 'active', 'no-plan' => 'active', 'paid' => 'active', 'plan-over' => 'suspended', self::TENANT => 'active', 'trial-over' => 'suspended'], $statuses);
        // MySQL keeps a JSON object's keys in its own order.
        $this->assertSameJson([
            'plan-over' => ['from' => 'active', 'to' => 'suspended', 'ended_on' => today()->subDays(4)->toDateString(), 'grace_days' => 3],
            'trial-over' => ['from' => 'trial', 'to' => 'suspended', 'ended_on' => today()->subDays(4)->toDateString(), 'grace_days' => 3],
        ], PlatformAuditLog::query()->where('action', 'company.expired')->orderBy('tenant_id')->pluck('details', 'tenant_id')->all());
        // Kept for platform:archive-companies.
        $this->assertSame(now()->toDateString(), Tenant::query()->find('plan-over')->suspendedAt()->toDateString());

        // Run again the same day: nothing more.
        $this->artisan('platform:expire-companies')->expectsOutputToContain('0 companies suspended.')->assertSuccessful();
        $this->assertSame(2, PlatformAuditLog::query()->where('action', 'company.expired')->count());
    }

    public function test_a_company_paid_for_after_the_list_was_read_is_not_suspended_nor_its_record_overwritten(): void
    {
        config(['platform.grace_days' => 0]);
        $this->company('late', TenantStatus::Active, ['ends_at' => today()->subDays(3)]);
        // The command lists it as past its grace; a payment and a contact edit land before it is saved.
        $lifecycle = $this->partialMock(CompanyLifecycle::class);
        $lifecycle->shouldReceive('isPastGrace')->once()->andReturnUsing(function (): bool {
            TenantPlan::query()->where('tenant_id', 'late')->update(['ends_at' => today()->addMonth()]);
            Tenant::query()->find('late')->forceFill(['contact_email' => 'billing@late.test'])->save();

            return true;
        });
        $lifecycle->shouldReceive('isPastGrace')->passthru();

        $this->artisan('platform:expire-companies')->expectsOutputToContain('0 companies suspended.')->assertSuccessful();

        $tenant = Tenant::query()->find('late');
        $this->assertSame([TenantStatus::Active, 'billing@late.test'], [$tenant->status, $tenant->contactEmail()]);
    }

    public function test_a_company_in_its_grace_is_suspended_the_day_after_it_ends(): void
    {
        config(['platform.grace_days' => 2]);
        $this->company('late', TenantStatus::Active, ['ends_at' => today()]);

        foreach ([1 => 'active', 2 => 'active', 3 => 'suspended'] as $days => $status) {
            $this->travelTo(today()->addDays($days)->setTime(0, 20), function () use ($status): void {
                $this->artisan('platform:expire-companies')->assertSuccessful();
                $this->assertSame($status, Tenant::query()->find('late')->status->value);
            });
        }
    }

    public function test_it_runs_every_day(): void
    {
        $event = collect($this->app->make(Schedule::class)->events())->first(fn (Event $event): bool => str_contains($event->command, 'platform:expire-companies'));

        $this->assertSame('20 0 * * *', $event?->expression);
    }

    public function test_the_panel_lists_the_companies_ending_within_a_week_or_in_their_grace_with_a_whatsapp_reminder(): void
    {
        config(['platform.grace_days' => 7]);
        $this->company('soon', TenantStatus::Trial, ['trial_ends_at' => today()->addDays(3)]);
        $this->company('today', TenantStatus::Active, ['ends_at' => today()]);
        $this->company('ended', TenantStatus::Active, ['ends_at' => today()->subDays(2)]);
        $this->company('later', TenantStatus::Active, ['ends_at' => today()->addDays(8)]);
        $this->company('stopped', TenantStatus::Suspended, ['ends_at' => today()->addDay()]);
        Tenant::query()->find('soon')->forceFill(['contact_phone' => '0599000001'])->save();
        $this->signInToThePanel();

        $list = $this->get($this->panel())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('endingSoon.2.onTrial', true)
            ->where('endingSoon.2.whatsapp', fn (string $link): bool => str_starts_with($link, 'https://wa.me/970599000001?text=') && str_contains(urldecode($link), 'الفترة التجريبية'))
            ->where('endingSoon.0.whatsapp', fn (string $link): bool => str_starts_with($link, 'https://wa.me/?text=') && str_contains(urldecode($link), 'فترة سماح'))
            ->where('overview.counts.grace', 1)
            ->where('overview.counts.ending_soon', 2))->inertiaProps('endingSoon');

        $this->assertSame([['ended', 'grace', -2], ['today', 'ending_soon', 0], ['soon', 'ending_soon', 3]], array_map(fn (array $company): array => [$company['id'], $company['state'], $company['daysLeft']], $list));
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
