<?php

namespace Tests\Feature\Platform;

use App\Enums\PlatformRole;
use App\Enums\TenantStatus;
use App\Enums\UserRole;
use App\Models\Plan;
use App\Models\PlatformAuditLog;
use App\Models\Tenant;
use App\Models\TenantPayment;
use App\Models\TenantPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * The owner records a company's payment by hand: it extends the plan from
 * the later of today and its end, opens a closed company at once, is
 * audited and has a receipt; recorded by mistake, it is undone within the
 * allowed hours. The company's Super Admins read its payments.
 */
class TenantPaymentTest extends TestCase
{
    use RefreshDatabase;
    use WorksOnThePlatform;

    private Plan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeTime();
        $this->plan = Plan::factory()->create(['name' => 'الذهبية', 'price' => 30, 'currency' => 'USD']);
    }

    public function test_a_payment_extends_the_plan_from_its_end_and_ends_the_trial(): void
    {
        $this->company('north', TenantStatus::Trial, ['trial_ends_at' => today()->addDays(5), 'ends_at' => today()->addDays(5)]);
        $owner = $this->signInToThePanel();

        $response = $this->post($this->panel('/companies/north/payments'), $this->payment(['months' => 3]))->assertSessionHasNoErrors();

        $payment = TenantPayment::query()->sole();
        $response->assertRedirect($this->panel("/payments/{$payment->id}"));
        $plan = TenantPlan::query()->where('tenant_id', 'north')->sole();
        $this->assertSame([today()->addDays(5)->addMonthsNoOverflow(3)->toDateString(), null], [$plan->ends_at->toDateString(), $plan->trial_ends_at]);
        $this->assertSame(TenantStatus::Active, Tenant::query()->find('north')->status);
        $this->assertSame([today()->addDays(5)->toDateString(), today()->addDays(5)->addMonthsNoOverflow(3)->toDateString()], [$payment->period_starts_on->toDateString(), $payment->period_ends_on->toDateString()]);
        $this->assertSame(sprintf('SP-%06d', $payment->id), $payment->number());
        $this->assertDatabaseHas('platform_audit_log', ['action' => 'payment.recorded', 'tenant_id' => 'north', 'platform_admin_id' => $owner->id]);
    }

    public function test_a_trial_with_a_paid_end_already_set_is_extended_from_that_end(): void
    {
        $this->company('north', TenantStatus::Trial, ['trial_ends_at' => today()->addDays(14), 'ends_at' => today()->addYear()]);
        $this->signInToThePanel();

        $this->post($this->panel('/companies/north/payments'), $this->payment(['months' => 1]))->assertSessionHasNoErrors();

        $this->assertSame(today()->addYear()->addMonthNoOverflow()->toDateString(), TenantPlan::query()->where('tenant_id', 'north')->value('ends_at')->toDateString());
    }

    public function test_a_payment_is_not_undone_over_a_correction_made_in_the_panel_since(): void
    {
        $this->company('north', TenantStatus::Active, ['ends_at' => today()->addDays(2)]);
        $this->signInToThePanel();
        $this->post($this->panel('/companies/north/payments'), $this->payment());
        $payment = TenantPayment::query()->sole();
        $this->put($this->panel('/companies/north/plan'), ['plan_id' => $this->plan->id, 'starts_at' => today()->subYear()->toDateString(), 'ends_at' => today()->addYear()->toDateString()]);

        $this->post($this->panel("/payments/{$payment->id}/undo"))->assertSessionHasErrors('payment');

        $this->assertSame(today()->addYear()->toDateString(), TenantPlan::query()->where('tenant_id', 'north')->value('ends_at')->toDateString());
        $this->assertNull($payment->fresh()->voided_at);
    }

    public function test_a_payment_for_another_plan_starts_today_and_carries_nothing_over(): void
    {
        $this->company('north', TenantStatus::Active, ['ends_at' => today()->addDays(40)]);
        $other = Plan::factory()->create(['name' => 'الماسية']);
        $this->signInToThePanel();

        $this->post($this->panel('/companies/north/payments'), $this->payment(['plan_id' => $other->id, 'months' => 1]))->assertSessionHasNoErrors();

        $plan = TenantPlan::query()->where('tenant_id', 'north')->sole();
        $this->assertSame([$other->id, today()->addMonthNoOverflow()->toDateString()], [$plan->plan_id, $plan->ends_at->toDateString()]);
        $this->assertSame(today()->toDateString(), TenantPayment::query()->sole()->period_starts_on->toDateString());
    }

    public function test_a_payment_on_a_plan_with_no_end_date_gives_it_one_from_the_months(): void
    {
        $this->company('open', TenantStatus::Active, ['ends_at' => null]);
        $this->signInToThePanel();

        $this->post($this->panel('/companies/open/payments'), $this->payment(['months' => 12]))->assertSessionHasNoErrors();

        $payment = TenantPayment::query()->sole();
        $expected = today()->addMonthsNoOverflow(12)->toDateString();
        $this->assertSame($expected, TenantPlan::query()->where('tenant_id', 'open')->sole()->ends_at->toDateString());
        $this->assertSame($expected, $payment->period_ends_on->toDateString());
        $this->assertSame(today()->toDateString(), $payment->period_starts_on->toDateString());
        $this->assertNotNull(Tenant::query()->find('open')->endsOn());

        $this->post($this->panel("/payments/{$payment->id}/undo"))->assertSessionHasNoErrors();
        $this->assertNull(TenantPlan::query()->where('tenant_id', 'open')->value('ends_at'));
    }

    public function test_a_trial_company_whose_plan_has_no_paid_end_gets_one_when_it_pays(): void
    {
        $this->company('trial', TenantStatus::Trial, ['ends_at' => null, 'trial_ends_at' => today()->addDays(5)]);
        $this->signInToThePanel();

        $this->post($this->panel('/companies/trial/payments'), $this->payment(['months' => 2]))->assertSessionHasNoErrors();

        $plan = TenantPlan::query()->where('tenant_id', 'trial')->sole();
        $this->assertSame(today()->addDays(5)->addMonthsNoOverflow(2)->toDateString(), $plan->ends_at->toDateString());
        $this->assertNull($plan->trial_ends_at);
    }

    public function test_the_owner_may_explicitly_keep_the_plan_without_an_end(): void
    {
        $this->company('open', TenantStatus::Active, ['ends_at' => today()->addDays(10)]);
        $this->signInToThePanel();

        $this->post($this->panel('/companies/open/payments'), $this->payment(['months' => 12, 'open_ended' => true]))->assertSessionHasNoErrors()
            ->assertSessionHas('status', fn (string $status): bool => str_contains($status, 'بلا انتهاء'));

        $payment = TenantPayment::query()->sole();
        $this->assertNull(TenantPlan::query()->where('tenant_id', 'open')->value('ends_at'));
        $this->assertNull(Tenant::query()->find('open')->endsOn());
        $this->assertNull($payment->period_ends_on);
        $this->get($this->panel("/payments/{$payment->id}"))->assertInertia(fn (AssertableInertia $page) => $page->where('payment.periodEndsOn', null)->where('payment.canUndo', true));
        $this->post($this->panel("/payments/{$payment->id}/undo"))->assertSessionHasNoErrors();
        $this->assertSame(today()->addDays(10)->toDateString(), TenantPlan::query()->where('tenant_id', 'open')->sole()->ends_at->toDateString());
    }

    public function test_renewals_keep_the_day_of_the_month_instead_of_drifting_after_a_short_month(): void
    {
        $this->travelTo(Carbon::parse('2026-01-31 12:00:00'));
        $this->company('anchor', TenantStatus::Active, ['ends_at' => null]);
        $this->signInToThePanel();
        $ends = [];

        foreach ([1, 2, 3] as $renewal) {
            $this->post($this->panel('/companies/anchor/payments'), $this->payment(['months' => 1]))->assertSessionHasNoErrors();
            $ends[] = TenantPlan::query()->where('tenant_id', 'anchor')->value('ends_at');
        }

        $this->assertSame(['2026-02-28', '2026-03-31', '2026-04-30'], array_map(fn ($end): string => Carbon::parse($end)->toDateString(), $ends));
        $this->assertSame([31, 31, 31], TenantPayment::query()->orderBy('id')->pluck('anchor_day')->map(fn ($day): int => (int) $day)->all());

        // Undoing the last one puts the company back on the previous period's end.
        $this->post($this->panel('/payments/'.TenantPayment::query()->latest('id')->value('id').'/undo'))->assertSessionHasNoErrors();
        $this->assertSame('2026-03-31', TenantPlan::query()->where('tenant_id', 'anchor')->sole()->ends_at->toDateString());
    }

    public function test_a_payment_recorded_before_the_anchor_was_kept_still_renews_on_its_start_day(): void
    {
        $this->travelTo(Carbon::parse('2026-02-20 12:00:00'));
        $this->company('legacy', TenantStatus::Active, ['ends_at' => '2026-02-28']);
        TenantPayment::query()->create(['tenant_id' => 'legacy', 'company_name' => 'x', 'plan_id' => $this->plan->id, 'plan_name' => 'x', 'amount' => 1, 'currency' => 'USD', 'method' => 'bank_transfer', 'paid_on' => '2026-01-31', 'months' => 1, 'period_starts_on' => '2026-01-31', 'period_ends_on' => '2026-02-28', 'anchor_day' => null, 'previous' => ['status' => 'active', 'plan' => null]]);
        $this->signInToThePanel();

        $this->post($this->panel('/companies/legacy/payments'), $this->payment(['months' => 1]))->assertSessionHasNoErrors();

        $this->assertSame('2026-03-31', TenantPlan::query()->where('tenant_id', 'legacy')->sole()->ends_at->toDateString());
    }

    public function test_a_lapsed_company_counts_its_new_period_from_the_day_it_pays(): void
    {
        $this->travelTo(Carbon::parse('2026-03-15 12:00:00'));
        $this->company('lapsed', TenantStatus::Suspended, ['ends_at' => '2026-01-31']);
        TenantPayment::query()->create(['tenant_id' => 'lapsed', 'company_name' => 'x', 'plan_id' => $this->plan->id, 'plan_name' => 'x', 'amount' => 1, 'currency' => 'USD', 'method' => 'bank_transfer', 'paid_on' => '2026-01-01', 'months' => 1, 'period_starts_on' => '2026-01-01', 'period_ends_on' => '2026-01-31', 'anchor_day' => 31, 'previous' => ['status' => 'active', 'plan' => null]]);
        $this->signInToThePanel();

        $this->post($this->panel('/companies/lapsed/payments'), $this->payment(['months' => 1]))->assertSessionHasNoErrors();

        $this->assertSame('2026-04-15', TenantPlan::query()->where('tenant_id', 'lapsed')->sole()->ends_at->toDateString());
    }

    public function test_the_payment_form_starts_open_ended_only_for_a_company_agreed_open_ended(): void
    {
        $this->company('agreed', TenantStatus::Active, ['ends_at' => null]);
        $this->company('trial', TenantStatus::Trial, ['ends_at' => null, 'trial_ends_at' => today()->addDays(5)]);
        $this->company('dated', TenantStatus::Active, ['ends_at' => today()->addMonthNoOverflow()]);
        $this->signInToThePanel();

        foreach (['agreed' => true, 'trial' => false, 'dated' => false] as $id => $openEnded) {
            $this->get($this->panel("/companies/{$id}"))->assertInertia(fn (AssertableInertia $page) => $page->where('company.openEnded', $openEnded));
        }
    }

    public function test_the_same_form_sent_twice_records_one_payment(): void
    {
        $this->company('north', TenantStatus::Active, ['ends_at' => today()]);
        $this->signInToThePanel();
        $form = $this->payment(['operation_id' => '0f1c2d3e-4b5a-4c6d-8e9f-0a1b2c3d4e5f']);

        $first = $this->post($this->panel('/companies/north/payments'), $form);
        $second = $this->post($this->panel('/companies/north/payments'), $form);

        $payment = TenantPayment::query()->sole();
        $first->assertRedirect($this->panel("/payments/{$payment->id}"));
        $second->assertRedirect($this->panel("/payments/{$payment->id}"));
        $this->assertSame(today()->addMonthNoOverflow()->toDateString(), TenantPlan::query()->where('tenant_id', 'north')->value('ends_at')->toDateString());
    }

    public function test_no_payment_is_recorded_while_the_company_is_being_deleted(): void
    {
        $this->company('gone', TenantStatus::Archived, ['ends_at' => today()->subYear()]);
        Tenant::query()->find('gone')->forceFill(['deleting_at' => now()->toIso8601String()])->save();
        $this->signInToThePanel();

        $this->post($this->panel('/companies/gone/payments'), $this->payment())->assertSessionHasErrors(['payment' => 'الشركة قيد الحذف النهائي: لا تُسجَّل لها دفعة.']);
        $this->put($this->panel('/companies/gone/status'), ['status' => 'active'])->assertSessionHasErrors(['status' => 'الشركة قيد الحذف النهائي.']);

        $this->assertSame(0, TenantPayment::query()->count());
        $this->assertSame(TenantStatus::Archived, Tenant::query()->find('gone')->status);
    }

    public function test_the_payment_date_follows_the_companies_day_not_the_server_s(): void
    {
        // 22:30 on the server (UTC) is already the next day in Gaza.
        $this->travelTo(today()->setTime(22, 30));
        $gaza = today()->addDay()->toDateString();
        $this->company('north', TenantStatus::Active, ['ends_at' => $gaza]);
        $this->signInToThePanel();

        $this->get($this->panel('/companies/north'))->assertInertia(fn (AssertableInertia $page) => $page->where('today', $gaza)->where('currency', 'ILS')->where('company.subscription.days_left', 0));
        $this->post($this->panel('/companies/north/payments'), $this->payment(['paid_on' => $gaza]))->assertSessionHasNoErrors();
        $this->post($this->panel('/companies/north/payments'), $this->payment(['paid_on' => today()->addDays(2)->toDateString()]))->assertSessionHasErrors('paid_on');
    }

    public function test_a_payment_reopens_a_suspended_company_at_once_counting_from_today(): void
    {
        $this->company('late', TenantStatus::Suspended, ['ends_at' => today()->subMonth()]);
        $this->signInToThePanel(PlatformRole::Finance);

        $this->post($this->panel('/companies/late/payments'), $this->payment(['months' => 1]))->assertSessionHasNoErrors();

        $tenant = Tenant::query()->find('late');
        $this->assertTrue($tenant->isActive());
        $this->assertNull($tenant->suspendedAt());
        $this->assertSame(today()->addMonthNoOverflow()->toDateString(), $tenant->tenantPlan->ends_at->toDateString());
        $this->assertSameJson(['number' => TenantPayment::query()->sole()->number(), 'amount' => '30.00 USD', 'plan' => 'الذهبية', 'months' => 1, 'ends_at' => today()->addMonthNoOverflow()->toDateString(), 'from' => 'suspended', 'to' => 'active'], PlatformAuditLog::query()->where('action', 'payment.recorded')->sole()->details);
    }

    public function test_undoing_the_latest_payment_puts_the_plan_and_status_back_within_the_allowed_hours(): void
    {
        config(['platform.payment_undo_hours' => 24]);
        $this->company('late', TenantStatus::Suspended, ['ends_at' => today()->subMonth()]);
        $suspendedAt = Tenant::query()->find('late')->getAttribute('suspended_at');
        $owner = $this->signInToThePanel();
        $this->post($this->panel('/companies/late/payments'), $this->payment());
        $payment = TenantPayment::query()->sole();

        $this->post($this->panel("/payments/{$payment->id}/undo"))->assertSessionHasNoErrors();

        $tenant = Tenant::query()->find('late');
        $this->assertSame([TenantStatus::Suspended, $suspendedAt], [$tenant->status, $tenant->getAttribute('suspended_at')]);
        $this->assertSame(today()->subMonth()->toDateString(), $tenant->tenantPlan->ends_at->toDateString());
        $this->assertNotNull($payment->fresh()->voided_at);
        $this->assertDatabaseHas('platform_audit_log', ['action' => 'payment.voided', 'tenant_id' => 'late', 'platform_admin_id' => $owner->id]);

        // Once undone, never again.
        $this->post($this->panel("/payments/{$payment->id}/undo"))->assertSessionHasErrors('payment');
    }

    public function test_a_payment_cannot_be_undone_after_the_allowed_hours_or_under_a_later_one(): void
    {
        config(['platform.payment_undo_hours' => 24]);
        $this->company('north', TenantStatus::Active, ['ends_at' => today()->addDays(2)]);
        $this->signInToThePanel();
        $this->post($this->panel('/companies/north/payments'), $this->payment());
        $first = TenantPayment::query()->sole();
        $this->post($this->panel('/companies/north/payments'), $this->payment());

        // A later payment was built on it.
        $this->post($this->panel("/payments/{$first->id}/undo"))->assertSessionHasErrors(['payment' => 'لا يمكن التراجع عن هذه الدفعة: آخر دفعة للشركة فقط، خلال 24 ساعة من تسجيلها، وما دامت خطتها كما تركتها الدفعة.']);

        $extendedTo = today()->addDays(2)->addMonthsNoOverflow(2)->toDateString();
        $this->travel(25)->hours();
        $latest = TenantPayment::query()->latest('id')->first();
        $this->post($this->panel("/payments/{$latest->id}/undo"))->assertSessionHasErrors('payment');
        $this->assertSame(2, TenantPayment::query()->counted()->count());
        // Two months from its end: the second payment extended the first's.
        $this->assertSame($extendedTo, TenantPlan::query()->where('tenant_id', 'north')->value('ends_at')->toDateString());
    }

    public function test_a_payment_needs_a_plan_an_amount_a_method_and_a_past_date(): void
    {
        $this->company('north', TenantStatus::Active, ['ends_at' => today()]);
        $this->signInToThePanel();

        $this->post($this->panel('/companies/north/payments'), [])->assertSessionHasErrors(['plan_id' => 'حقل الخطة مطلوب.', 'months', 'amount', 'currency', 'method', 'paid_on']);
        $this->post($this->panel('/companies/north/payments'), $this->payment(['amount' => 0, 'method' => 'cash', 'paid_on' => today()->addDay()->toDateString()]))
            ->assertSessionHasErrors(['amount', 'method', 'paid_on']);

        $this->assertSame(0, TenantPayment::query()->count());
    }

    public function test_support_neither_records_nor_reads_payments(): void
    {
        $this->company('north', TenantStatus::Active, ['ends_at' => today()]);
        $owner = $this->admin();
        $payment = TenantPayment::query()->create([
            'tenant_id' => 'north', 'company_name' => 'شركة north', 'plan_id' => $this->plan->id, 'plan_name' => 'الذهبية', 'amount' => 30, 'currency' => 'USD',
            'method' => 'wallet', 'paid_on' => today(), 'months' => 1, 'period_starts_on' => today(), 'period_ends_on' => today()->addMonthNoOverflow(), 'previous' => ['status' => 'active', 'plan' => null], 'platform_admin_id' => $owner->id,
        ]);
        $this->signInToThePanel(PlatformRole::Support);

        $this->post($this->panel('/companies/north/payments'), $this->payment())->assertForbidden();
        $this->get($this->panel("/payments/{$payment->id}"))->assertForbidden();
        $this->post($this->panel("/payments/{$payment->id}/undo"))->assertForbidden();
        $this->get($this->panel('/companies/north'))->assertInertia(fn (AssertableInertia $page) => $page->where('payments', null));
    }

    public function test_the_receipt_and_the_month_s_revenue(): void
    {
        $this->company('north', TenantStatus::Active, ['ends_at' => today()]);
        $this->signInToThePanel();
        $this->post($this->panel('/companies/north/payments'), $this->payment(['reference' => 'TRX-77']));
        $this->post($this->panel('/companies/north/payments'), $this->payment(['amount' => 100, 'currency' => 'ILS']));
        $payment = TenantPayment::query()->oldest('id')->first();

        $this->get($this->panel("/payments/{$payment->id}"))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Platform/Payments/Show')
            ->where('payment.number', $payment->number())
            ->where('payment.reference', 'TRX-77')
            ->where('payment.canUndo', false));
        $this->get($this->panel())->assertInertia(fn (AssertableInertia $page) => $page->where('overview.revenue', ['ILS' => '100.00', 'USD' => '30.00']));
    }

    public function test_the_company_s_super_admins_read_its_payments_and_others_do_not(): void
    {
        TenantPlan::query()->create(['tenant_id' => self::TENANT, 'plan_id' => $this->plan->id, 'starts_at' => today()->subYear(), 'ends_at' => today()->addDays(3)]);
        TenantPayment::query()->create([
            'tenant_id' => self::TENANT, 'company_name' => 'شركة الاختبار', 'plan_id' => $this->plan->id, 'plan_name' => 'الذهبية', 'amount' => 30, 'currency' => 'USD',
            'method' => 'bank_transfer', 'paid_on' => today(), 'months' => 1, 'period_starts_on' => today(), 'period_ends_on' => today()->addMonthNoOverflow(), 'previous' => ['status' => 'active', 'plan' => null],
        ]);
        // Another company's payment never shows here.
        $this->company('other', TenantStatus::Active);
        TenantPayment::query()->create([
            'tenant_id' => 'other', 'company_name' => 'شركة other', 'plan_id' => $this->plan->id, 'plan_name' => 'الذهبية', 'amount' => 99, 'currency' => 'USD',
            'method' => 'wallet', 'paid_on' => today(), 'months' => 1, 'period_starts_on' => today(), 'period_ends_on' => today()->addMonthNoOverflow(), 'previous' => ['status' => 'active', 'plan' => null],
        ]);

        $this->actingAs(User::factory()->create(['role' => UserRole::SuperAdmin]))
            ->get('/settings/billing')
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Settings/Billing')->has('payments', 1)->where('payments.0.amount', '30.00')->where('plan', 'الذهبية'));

        $this->actingAs(User::factory()->create(['role' => UserRole::Collector]))->get('/settings/billing')->assertForbidden();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payment(array $overrides = []): array
    {
        return ['plan_id' => $this->plan->id, 'months' => 1, 'amount' => 30, 'currency' => 'USD', 'method' => 'bank_transfer', 'paid_on' => today()->toDateString(), ...$overrides];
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
            TenantPlan::query()->create(['tenant_id' => $id, 'plan_id' => $this->plan->id, 'starts_at' => today()->subYear(), ...$plan]);
        }
    }
}
