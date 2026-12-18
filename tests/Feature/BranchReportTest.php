<?php

namespace Tests\Feature;

use App\Enums\ChargeType;
use App\Enums\CorrectionReason;
use App\Enums\DiscountMethod;
use App\Enums\PermissionKey;
use App\Enums\TransactionAction;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Branch;
use App\Models\Closing;
use App\Models\ClosingSetting;
use App\Models\MeterReading;
use App\Models\Permission;
use App\Models\Subscription;
use App\Models\SubscriptionTransaction;
use App\Models\User;
use App\Support\Branches\BranchViewContext;
use App\Support\Ledger\CancelLine;
use App\Support\Ledger\LinePresenter;
use App\Support\Ledger\RecordCharge;
use App\Support\Ledger\RecordDiscount;
use App\Support\Ledger\RecordPayment;
use App\Support\Ledger\TransactionActions;
use App\Support\Reports\BranchReport;
use App\Support\Reports\FinancialReportPage;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BranchReportTest extends TestCase
{
    use RefreshDatabase;

    private Branch $north;

    private Branch $south;

    private Subscription $subscription;

    private User $collector;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.business_timezone' => 'Asia/Gaza']);
        $this->travelTo(Carbon::parse('2026-10-01 10:00', 'Asia/Gaza'));
        $this->north = Branch::factory()->create(['name' => 'North']);
        $this->south = Branch::factory()->create(['name' => 'South']);
        $this->subscription = Subscription::factory()->create(['branch_id' => $this->north->id]);
        $this->collector = User::factory()->collector()->create(['name' => 'Sami', 'branch_id' => $this->north->id]);
    }

    public function test_the_days_flow_adds_up_from_what_was_owed_to_what_is_owed(): void
    {
        $this->at('2026-09-30 09:00', fn () => RecordCharge::handle($this->subscription, $this->collector, ChargeType::Penalty, '100', 'late'));
        $this->at('2026-10-01 08:00', fn () => RecordCharge::handle($this->subscription, $this->collector, ChargeType::DisconnectionFee, '30', null));
        $this->at('2026-10-01 08:10', fn () => $this->pay('40'));
        $this->at('2026-10-01 08:20', fn () => $this->pay('25', ['payment_method' => 'bank_transfer', 'bank_name' => 'Bank of Palestine', 'reference_number' => 'T-1']));
        $this->at('2026-10-01 08:30', fn () => RecordDiscount::handle($this->subscription, $this->collector, DiscountMethod::Shekel, '5', null));
        $mistake = $this->at('2026-10-01 08:40', fn () => $this->pay('15'));
        $this->at('2026-10-01 08:45', fn () => CancelLine::cancel($mistake, $this->collector, CorrectionReason::Duplicate, null));
        $this->at('2026-10-01 09:00', fn () => $this->pay('999', [], Subscription::factory()->create(['branch_id' => $this->south->id])));

        $this->actingAs($this->preparer())->get(route('reports.index'))->assertInertia(fn ($page) => $page
            ->component('Reports/Index')
            ->where('filters', ['branch' => $this->north->id, 'from' => '2026-10-01', 'to' => '2026-10-01', 'kind' => 'all'])
            ->where('flow.opening', '100.00')
            ->where('flow.charges', [['type' => 'disconnection_fee', 'label' => __(ChargeType::DisconnectionFee->label()), 'count' => 1, 'total' => '30.00']])
            ->where('flow.creditsTotal', '70.00')
            ->where('flow.corrections', ['count' => 1, 'total' => '0.00'])
            ->where('flow.closing', '60.00')
            ->where('collections.total', '65.00')
            ->where('collections.cash', '40.00')
            ->where('collections.accounts', [
                ['key' => 'cash', 'label' => 'الصندوق النقدي', 'count' => 1, 'total' => '40.00'],
                ['key' => 'Bank of Palestine', 'label' => 'Bank of Palestine', 'count' => 1, 'total' => '25.00'],
            ])
            ->where('collections.collectors', [['name' => 'Sami', 'count' => 2, 'total' => '65.00', 'cash' => '40.00']])
            ->missing('check')
            ->has('transactions.data', 6));
    }

    public function test_a_past_period_keeps_its_figures_when_a_line_is_cancelled_later(): void
    {
        $payment = $this->at('2026-09-29 10:00', fn () => $this->pay('80'));
        $this->at('2026-09-30 10:00', fn () => CancelLine::cancel($payment, $this->collector, CorrectionReason::NotReceived, null));
        $this->actingAs($this->preparer());

        $this->get(route('reports.index', ['from' => '2026-09-29', 'to' => '2026-09-29']))->assertInertia(fn ($page) => $page
            ->where('flow.creditsTotal', '80.00')
            ->where('flow.corrections.total', '0.00')
            ->where('flow.closing', '-80.00'));
        $this->get(route('reports.index', ['from' => '2026-09-29', 'to' => '2026-09-30']))->assertInertia(fn ($page) => $page
            ->where('flow.creditsTotal', '80.00')
            ->where('flow.corrections.total', '80.00')
            ->where('flow.closing', '0.00')
            ->where('days', fn ($days): bool => collect($days)->map(fn ($day) => [$day['day'], $day['payments'], $day['corrections'], $day['balance']])->all() === [
                ['2026-09-29', '80.00', '0.00', '-80.00'],
                ['2026-09-30', '0.00', '80.00', '0.00'],
            ]));
    }

    public function test_historical_closings_do_not_expose_controls_or_change_report_totals(): void
    {
        $this->at('2026-09-30 10:00', fn () => $this->pay('120'));
        $closing = Closing::factory()->approved()->forDay('2026-09-30')->create(['branch_id' => $this->north->id]);
        $before = $closing->fresh()->getAttributes();
        $this->at('2026-09-30 11:00', fn () => $this->pay('30'));

        $this->actingAs($this->preparer())->get(route('reports.index', ['from' => '2026-09-30', 'to' => '2026-09-30']))
            ->assertInertia(fn ($page) => $page
                ->missing('check')
                ->missing('days.0.closing')
                ->where('collections.cash', '150.00')
                ->where('days.0.payments', '150.00')
                ->where('flow.closing', '-150.00'));

        $this->assertSame($before, $closing->fresh()->getAttributes());
    }

    public function test_the_readings_entered_approved_and_still_pending_are_counted(): void
    {
        MeterReading::factory()->for($this->subscription)->create(['consumption' => 40]);
        MeterReading::factory()->for($this->subscription)->approved()->create(['week_start' => '2026-09-18', 'week_end' => '2026-09-24', 'consumption' => 10, 'amount_due' => '25.50', 'approved_at' => now()]);
        MeterReading::factory()->for(Subscription::factory()->create(['branch_id' => $this->south->id]))->create();

        $this->actingAs($this->preparer())->get(route('reports.index'))->assertInertia(fn ($page) => $page
            ->where('readings', ['entered' => 2, 'consumption' => 50, 'approved' => 1, 'billed' => '25.50', 'pending' => 1]));
    }

    public function test_a_preparer_reports_only_on_their_own_branch_and_company_report_permission_reaches_all(): void
    {
        $this->at('2026-10-01 08:00', fn () => $this->pay('10'));
        $this->at('2026-10-01 08:00', fn () => $this->pay('20', [], Subscription::factory()->create(['branch_id' => $this->south->id])));

        $this->actingAs($this->preparer())->get(route('reports.index', ['branch' => $this->south->id]))->assertInertia(fn ($page) => $page
            ->where('filters.branch', $this->north->id)
            ->where('branchScope', null)
            ->where('scopeLabel', 'North')
            ->where('collections.total', '10.00'));
        $this->get(route('reports.index', ['branch' => 'all']))->assertInertia(fn ($page) => $page->where('collections.total', '10.00'));
        $this->assertStringNotContainsString('South', $this->get(route('reports.export'))->streamedContent());

        $auditor = User::factory()->accountant()->create(['branch_id' => $this->north->id]);
        $auditor->permissions()->sync(Permission::idsFor([PermissionKey::ViewAllFinancialReports, PermissionKey::ExportFinancialReports]));

        $this->actingAs($auditor)->get(route('reports.index', ['branch' => 'all']))->assertInertia(fn ($page) => $page
            ->where('filters.branch', 'all')
            ->where('scopeLabel', 'كل الفروع')
            ->where('branchScope', null)
            ->where('collections.total', '30.00'));

        $this->actingAs(User::factory()->superAdmin()->create())->get(route('reports.index', ['branch' => 'all']))->assertInertia(fn ($page) => $page
            ->where('branchScope.all', true)
            ->where('branchScope.name', 'جميع الفروع')
            ->where('branchScope.branches', Branch::count())
            ->where('branchScope.subscribers', Subscription::count()));
        $this->get(route('reports.index', ['branch' => $this->north->id]))->assertInertia(fn ($page) => $page
            ->where('branchScope.all', false)
            ->where('branchScope.name', 'North')
            ->where('branchScope.subscribers', 1));
    }

    public function test_moving_a_subscriber_after_a_closing_leaves_the_old_branchs_period_and_sealed_box_unchanged(): void
    {
        $this->at('2026-09-28 09:00', fn () => RecordCharge::handle($this->subscription, $this->collector, ChargeType::Penalty, '100', null));
        $box = $this->at('2026-09-29 09:00', fn () => $this->pay('30'))->boxEntry->box;
        $box->update(['status' => 'received', 'closed_at' => Carbon::parse('2026-09-30 18:00', 'Asia/Gaza'), 'received_at' => Carbon::parse('2026-09-30 19:00', 'Asia/Gaza')]);
        $admin = User::factory()->superAdmin()->create();
        $this->actingAs($admin)->withSession([BranchViewContext::sessionKey($admin) => $this->north->id]);
        $closedWeek = ['branch' => $this->north->id, 'from' => '2026-09-28', 'to' => '2026-09-30'];
        $figures = fn (array $query): array => [
            $this->get(route('reports.index', $query))->viewData('page')['props'],
            $this->get(route('reports.index', [...$query, 'section' => 'boxes']))->viewData('page')['props']['detailTable']['rows'],
        ];
        $before = $figures($closedWeek);

        request()->attributes->remove('view_branch');
        $this->subscription->update(['branch_id' => $this->south->id]);
        $southCollector = User::factory()->collector()->create(['branch_id' => $this->south->id]);
        $this->at('2026-10-01 08:00', fn () => RecordPayment::handle($this->subscription, $southCollector, ['amount' => '10', 'currency' => 'ILS', 'payment_method' => 'cash']));

        [$report, $boxes] = $figures($closedWeek);
        $this->assertSame([$before[0]['flow'], $before[0]['collections']['total'], $before[0]['days']], [$report['flow'], $report['collections']['total'], $report['days']]);
        $this->assertSame(['100.00', '70.00', '30.00'], [$report['flow']['chargesTotal'], $report['flow']['closing'], $report['collections']['total']]);
        $this->assertSame($before[1], $boxes);
        $this->assertSame([[$box->id, '30.00', 1]], array_map(fn (array $row): array => [$row['boxId'], $row['amount'], $row['count']], $boxes));
        $this->assertSame(0, $this->get(route('reports.index', [...$closedWeek, 'to' => '2026-10-01']))->viewData('page')['props']['days'][3]['lines']);

        $this->withSession([BranchViewContext::sessionKey($admin) => $this->south->id]);
        $this->get(route('reports.index', ['branch' => $this->south->id, 'from' => '2026-09-28', 'to' => '2026-10-01']))->assertInertia(fn ($page) => $page
            ->where('flow.opening', '0.00')
            ->where('flow.chargesTotal', '0.00')
            ->where('collections.total', '10.00')
            ->where('flow.closing', '-10.00')
            ->has('transactions.data', 1));
    }

    public function test_cancelling_refunding_or_reversing_after_a_move_books_the_correction_where_the_line_was_recorded(): void
    {
        $penalty = $this->at('2026-09-29 08:00', fn () => RecordCharge::handle($this->subscription, $this->collector, ChargeType::Penalty, '100', null));
        $refunded = $this->at('2026-09-29 08:10', fn () => $this->pay('40'));
        $reversed = $this->at('2026-09-29 08:20', fn () => $this->pay('15'));
        $this->subscription->update(['branch_id' => $this->south->id]);
        $southHead = User::factory()->branchAdmin()->create(['branch_id' => $this->south->id]);

        $corrections = $this->at('2026-10-01 08:00', fn () => [
            TransactionActions::applyAction($penalty, $southHead, TransactionAction::Cancel, ['correction_reason' => 'other']),
            TransactionActions::applyAction($refunded, $southHead, TransactionAction::Refund, []),
            CancelLine::cancel($reversed, $southHead, CorrectionReason::Duplicate, null),
        ]);

        $this->assertSame([$this->north->id, $this->north->id, $this->north->id], array_map(fn (SubscriptionTransaction $line): int => $line->fresh()->branch_id, $corrections));
        $north = new BranchReport(collect([$this->north]), CarbonImmutable::parse('2026-09-29'), CarbonImmutable::parse('2026-10-01'));
        $south = new BranchReport(collect([$this->south]), CarbonImmutable::parse('2026-09-29'), CarbonImmutable::parse('2026-10-01'));
        $this->assertSame(['3', '-45.00', '0.00'], [(string) $north->flow()['corrections']['count'], $north->flow()['corrections']['total'], $north->flow()['closing']]);
        $this->assertSame(['0', '0.00', '0.00', 0], [(string) $south->flow()['corrections']['count'], $south->flow()['corrections']['total'], $south->flow()['closing'], $south->lines()->count()]);
    }

    public function test_after_a_move_each_branchs_ledger_holds_the_lines_it_recorded_and_agrees_with_its_report(): void
    {
        $this->at('2026-09-29 08:00', fn () => RecordCharge::handle($this->subscription, $this->collector, ChargeType::Penalty, '100', null));
        $this->at('2026-09-29 08:10', fn () => $this->pay('40'));
        $this->subscription->update(['branch_id' => $this->south->id]);
        $this->at('2026-09-30 09:00', fn () => RecordPayment::handle($this->subscription, User::factory()->collector()->create(['branch_id' => $this->south->id]), ['amount' => '10', 'currency' => 'ILS', 'payment_method' => 'cash']));
        $period = ['period' => 'custom', 'from' => '2026-09-29', 'to' => '2026-09-30'];

        foreach ([[$this->north, 2, '60.00'], [$this->south, 1, '-10.00']] as [$branch, $lines, $net]) {
            $report = (new BranchReport(collect([$branch]), CarbonImmutable::parse('2026-09-29'), CarbonImmutable::parse('2026-09-30')))->flow();
            $this->actingAs(User::factory()->branchAdmin()->create(['branch_id' => $branch->id]))
                ->get(route('ledger.index', $period))->assertOk()->assertInertia(fn ($page) => $page
                ->where('entries.total', $lines)
                ->where('ledgerTotals.net', $net)
                ->where('ledgerTotals.net', $report['change']));
        }
    }

    public function test_the_old_branchs_box_pages_still_name_a_subscriber_who_moved_away(): void
    {
        $this->subscription->update(['full_name' => 'Moved Away']);
        $this->at('2026-09-30 09:00', fn () => $this->pay('30'));
        $this->subscription->update(['branch_id' => $this->south->id]);
        $admin = User::factory()->superAdmin()->create();
        $this->actingAs($admin)->withSession([BranchViewContext::sessionKey($admin) => $this->north->id]);

        $this->get(route('payments.cash-boxes.entries'))->assertOk()->assertSee('Moved Away');
    }

    public function test_a_report_across_branches_counts_each_branchs_payments_by_its_own_cutoff(): void
    {
        ClosingSetting::create(['branch_id' => $this->north->id, 'cutoff_time' => '18:00', 'auto_open' => true]);
        $southSubscription = Subscription::factory()->create(['branch_id' => $this->south->id]);
        // North closes its day at 18:00, so anything it takes from then on counts for the next day; South closes at midnight.
        $this->at('2026-09-29 17:00', fn () => $this->pay('50'));
        $this->at('2026-09-29 18:30', fn () => $this->pay('11'));
        $this->at('2026-09-30 10:00', fn () => $this->pay('100'));
        $this->at('2026-09-30 19:00', fn () => $this->pay('20'));
        $this->at('2026-09-30 19:00', fn () => $this->pay('7', [], $southSubscription));
        $this->at('2026-10-01 08:00', fn () => $this->pay('3', [], $southSubscription));

        $auditor = User::factory()->accountant()->create(['branch_id' => $this->north->id]);
        $auditor->permissions()->sync(Permission::idsFor([PermissionKey::ViewAllFinancialReports, PermissionKey::ExportFinancialReports]));

        $this->actingAs($auditor)->get(route('reports.index', ['branch' => 'all', 'from' => '2026-09-30', 'to' => '2026-10-01']))->assertInertia(fn ($page) => $page
            // North's 50 was taken on its 29 Sep, before the period; South's 7 on 30 Sep.
            ->where('flow.opening', '-50.00')
            ->where('collections.total', '141.00')
            ->where('flow.closing', '-191.00')
            ->where('days', fn ($days): bool => collect($days)->map(fn ($day) => [$day['day'], $day['payments']])->all() === [
                ['2026-09-30', '118.00'],
                ['2026-10-01', '23.00'],
            ])
            ->has('transactions.data', 5));

        $this->get(route('reports.index', ['branch' => $this->north->id, 'from' => '2026-09-30', 'to' => '2026-09-30']))->assertInertia(fn ($page) => $page
            ->where('cutoff', '18:00')
            ->where('collections.total', '111.00'));
        $this->get(route('reports.index', ['branch' => $this->south->id, 'from' => '2026-09-30', 'to' => '2026-09-30']))->assertInertia(fn ($page) => $page
            ->where('cutoff', '00:00')
            ->where('collections.total', '7.00'));
    }

    public function test_someone_who_cannot_open_the_closings_cannot_open_the_reports(): void
    {
        $this->actingAs($this->collector)->get(route('reports.index'))->assertForbidden();
        $this->get(route('reports.export'))->assertForbidden();
    }

    public function test_cancellations_and_refunds_count_with_the_corrections_and_never_as_charges(): void
    {
        $penalty = $this->at('2026-10-01 08:00', fn () => RecordCharge::handle($this->subscription, $this->collector, ChargeType::Penalty, '100', 'late'));
        $payment = $this->at('2026-10-01 08:10', fn () => $this->pay('40'));
        $head = User::factory()->branchAdmin()->create(['branch_id' => $this->north->id]);
        $this->at('2026-10-01 08:20', fn () => TransactionActions::applyAction($penalty, $head, TransactionAction::Cancel, ['correction_reason' => 'other', 'correction_notes' => 'إعفاء']));
        $this->at('2026-10-01 08:30', fn () => TransactionActions::applyAction($payment, $head, TransactionAction::Refund, []));
        $this->actingAs($this->preparer());

        $this->get(route('reports.index'))->assertInertia(fn ($page) => $page
            ->where('flow.corrections', ['count' => 2, 'total' => '0.00'])
            ->where('flow.closing', '0.00'));
        $this->get(route('reports.index', ['kind' => 'charges']))->assertInertia(fn ($page) => $page
            ->where('transactions.data', fn ($lines): bool => collect($lines)->pluck('type')->all() === ['penalty']));
        $this->get(route('reports.index', ['kind' => 'corrections']))->assertInertia(fn ($page) => $page
            ->where('transactions.total', 4));
    }

    public function test_an_opening_credit_balance_counts_off_what_is_owed_on_its_day(): void
    {
        $this->at('2026-10-01 08:00', fn () => $this->subscription->transactions()->create([
            'recorded_by' => $this->collector->id, 'type' => SubscriptionTransaction::TYPE_CREDIT, 'source_key' => 'import:LEGACY-1', 'amount' => '-25.00', 'notes' => 'رصيد افتتاحي من النظام القديم',
        ]));
        $this->at('2026-10-01 08:10', fn () => RecordCharge::handle($this->subscription, $this->collector, ChargeType::Penalty, '100', 'late'));
        $this->actingAs($this->preparer());

        $this->get(route('reports.index'))->assertInertia(fn ($page) => $page
            ->where('flow.chargesTotal', '100.00')
            ->where('flow.creditsTotal', '25.00')
            ->where('days', fn ($days): bool => collect($days)->map(fn ($day) => [$day['charges'], $day['payments'], $day['discounts'], $day['balance']])->all() === [
                ['100.00', '0.00', '25.00', '75.00'],
            ]));
    }

    public function test_the_lines_download_as_csv_narrowed_to_one_kind(): void
    {
        $this->at('2026-10-01 08:00', fn () => RecordCharge::handle($this->subscription, $this->collector, ChargeType::Penalty, '100', 'late'));
        $payment = $this->at('2026-10-01 08:10', fn () => $this->pay('40'));
        $this->actingAs($this->preparer());

        $response = $this->get(route('reports.export', ['kind' => 'payments']))->assertOk();
        $csv = $response->streamedContent();

        $this->assertStringContainsString(rawurlencode('التقارير_North_2026-10-01_2026-10-01.csv'), $response->headers->get('Content-Disposition'));

        $this->assertStringStartsWith("\u{FEFF}\"North — التقارير المالية\"\n\"الفترة: 01/10/2026 – 01/10/2026\"\n\nالتاريخ,الوقت,الفرع", $csv);
        // Written as text, so a spreadsheet keeps the voucher's leading zeros.
        $this->assertStringContainsString(',"=""'.LinePresenter::printedVoucherNumber($payment).'""",', $csv);
        $this->assertStringNotContainsString(__(ChargeType::Penalty->label()), $csv);
        $this->get(route('reports.index', ['kind' => 'charges']))->assertInertia(fn ($page) => $page
            ->where('transactions.data', fn ($lines): bool => collect($lines)->pluck('type')->all() === ['penalty']));
    }

    public function test_the_csv_download_reads_a_fixed_number_of_queries_however_many_lines_it_holds(): void
    {
        $this->actingAs($this->preparer());
        $queries = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('reports.export'))->assertOk()->streamedContent();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $others = Subscription::factory()->count(40)->create(['branch_id' => $this->north->id, 'circuit_breaker_id' => $this->subscription->circuit_breaker_id]);
        $this->at('2026-10-01 08:00', fn () => $this->pay('1'));
        $this->at('2026-10-01 08:00', fn () => $this->pay('1', [], $others->first()));
        $queries();
        $few = $queries();
        $others->skip(1)->each(fn (Subscription $other) => $this->at('2026-10-01 08:00', fn () => $this->pay('1', [], $other)));

        $this->assertSame($few, $queries());
        $this->assertSame(41 + 4, substr_count($this->get(route('reports.export'))->streamedContent(), "\n"));
    }

    public function test_the_report_debts_and_dashboard_read_a_fixed_number_of_queries_however_many_subscribers_they_cover(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $pages = [
            route('reports.index', ['branch' => 'all', 'from' => '2026-09-01', 'to' => '2026-10-01']),
            route('reports.index', ['branch' => 'all', 'section' => 'debts']),
            route('dashboard', ['days' => 90]),
        ];
        $queries = function (string $page) use ($admin): int {
            Cache::flush();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($admin)->get($page)->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $record = function (Subscription $subscription): void {
            $this->at('2026-09-10 09:00', fn () => RecordCharge::handle($subscription, $this->collector, ChargeType::Penalty, '50', null));
            $this->at('2026-09-20 09:00', fn () => $this->pay('20', [], $subscription));
            $this->at('2026-10-01 08:00', fn () => $this->pay('5', ['payment_method' => 'bank_transfer', 'bank_name' => 'Bank', 'reference_number' => 'R-'.$subscription->id], $subscription));
        };
        $others = Subscription::factory()->count(12)->create(['branch_id' => $this->south->id, 'circuit_breaker_id' => $this->subscription->circuit_breaker_id]);
        $record($this->subscription);
        $record($others->first());
        array_map($queries, $pages);
        $few = array_map($queries, $pages);
        $others->skip(1)->each($record);

        $this->assertSame($few, array_map($queries, $pages));
    }

    public function test_the_csv_builds_every_kind_of_line_exactly_as_the_report_rows_do(): void
    {
        $this->at('2026-09-30 08:00', fn () => RecordCharge::handle($this->subscription, $this->collector, ChargeType::Penalty, '100', 'late'));
        $this->at('2026-09-30 08:10', fn () => $this->pay('40'));
        $this->at('2026-09-30 08:20', fn () => $this->pay('25.5', ['payment_method' => 'bank_transfer', 'bank_name' => 'Bank of Palestine', 'sender_name' => 'Sender', 'reference_number' => 'T-9']));
        $this->at('2026-09-30 08:30', fn () => RecordDiscount::handle($this->subscription, $this->collector, DiscountMethod::Shekel, '5', null));
        $mistake = $this->at('2026-09-30 08:40', fn () => $this->pay('15'));
        $this->at('2026-10-01 08:45', fn () => CancelLine::cancel($mistake, $this->collector, CorrectionReason::Duplicate, null));
        foreach ([null, '12.50'] as $index => $billed) {
            $reading = MeterReading::factory()->create(['subscription_id' => $this->subscription->id, 'recorded_by' => $this->collector->id, 'week_start' => '2026-09-'.(20 + $index), 'week_end' => '2026-09-'.(26 + $index)]);
            SubscriptionTransaction::factory()->for($this->subscription)->create(['type' => SubscriptionTransaction::TYPE_METER_READING, 'amount' => '30', 'meter_reading_id' => $reading->id, 'billed_consumption' => $billed, 'source_key' => 'meter-reading:'.$reading->id, 'created_at' => Carbon::parse('2026-09-30 09:0'.$index, 'Asia/Gaza')]);
        }
        $lines = (new BranchReport(collect([$this->north]), Carbon::parse('2026-09-30')->toImmutable(), Carbon::parse('2026-10-01')->toImmutable()))->lines();

        $expected = (clone $lines)->with(FinancialReportPage::rowRelations())->orderBy('subscription_transactions.created_at')->orderBy('subscription_transactions.id')->get()
            ->map(fn (SubscriptionTransaction $line): array => FinancialReportPage::row($line))->all();

        $this->assertCount(8, $expected);
        $this->assertSame($expected, FinancialReportPage::exportRows($lines)->all());
        // The Excel editor's pages carry the same rows.
        $this->assertSame($expected, $this->actingAs($this->preparer())->getJson(route('reports.lines', ['from' => '2026-09-30', 'to' => '2026-10-01']))->assertOk()->json('lines'));
    }

    public function test_the_excel_editor_gets_every_line_oldest_first_with_the_pages_filters(): void
    {
        $this->at('2026-10-01 08:00', fn () => RecordCharge::handle($this->subscription, $this->collector, ChargeType::Penalty, '100', 'late'));
        $first = $this->at('2026-10-01 08:10', fn () => $this->pay('40'));
        $second = $this->at('2026-10-01 09:00', fn () => $this->pay('15.5'));
        $this->at('2026-10-01 09:30', fn () => $this->pay('20', [], Subscription::factory()->create(['branch_id' => $this->south->id])));
        $this->actingAs($this->preparer());

        $this->getJson(route('reports.lines', ['kind' => 'payments', 'branch' => $this->south->id]))
            ->assertOk()
            ->assertJsonCount(2, 'lines')
            ->assertJsonPath('lines.0.id', $first->id)
            ->assertJsonPath('lines.0.amount', '40.00')
            ->assertJsonPath('lines.0.isCredit', true)
            ->assertJsonPath('lines.0.branchName', 'North')
            ->assertJsonPath('lines.1.id', $second->id);
        $this->getJson(route('reports.lines'))->assertJsonCount(3, 'lines');
        $this->getJson(route('reports.lines', ['from' => '2026-10-02']))->assertUnprocessable();

        $this->actingAs($this->collector)->getJson(route('reports.lines'))->assertForbidden();
    }

    public function test_a_period_is_valid_and_at_most_a_quarter_and_never_past_today(): void
    {
        $this->actingAs($this->preparer());

        $this->get(route('reports.index', ['from' => '2026-01-01', 'to' => '2026-09-30']))
            ->assertSessionHasErrors(['from' => 'اختر فترة صحيحة لا تزيد على ثلاثة أشهر ولا تتجاوز اليوم.']);
        $this->get(route('reports.index', ['from' => '2026-09-30', 'to' => '2026-12-31']))
            ->assertInertia(fn ($page) => $page->where('filters.to', '2026-10-01'));
    }

    public function test_comparison_uses_the_same_branch_and_shows_no_percentage_when_the_previous_total_is_zero(): void
    {
        $this->at('2026-09-30 09:00', fn () => $this->pay('40'));
        $this->at('2026-10-01 09:00', fn () => $this->pay('60'));
        $this->at('2026-09-30 09:00', fn () => $this->pay('999', [], Subscription::factory()->create(['branch_id' => $this->south->id])));
        $this->actingAs($this->preparer());

        $this->get(route('reports.index', ['kind' => 'charges']))->assertInertia(fn ($page) => $page
            ->where('comparison', ['from' => '2026-09-30', 'to' => '2026-09-30', 'total' => '40.00', 'difference' => '20.00', 'percentage' => 50])
            ->where('collections.total', '60.00'));
        $this->get(route('reports.index', ['from' => '2026-09-30', 'to' => '2026-09-30']))->assertInertia(fn ($page) => $page
            ->where('comparison.total', '0.00')
            ->where('comparison.difference', '40.00')
            ->where('comparison.percentage', null));
    }

    public function test_excel_lines_are_bounded_and_cursor_pages_do_not_skip_or_duplicate_records(): void
    {
        $lines = SubscriptionTransaction::factory()->count(501)->for($this->subscription)
            ->sequence(fn (Sequence $sequence): array => ['source_key' => 'export-test:'.$sequence->index])->create([
                'recorded_by' => $this->collector->id, 'type' => 'payment',
                'amount' => '-1.00', 'created_at' => now(),
            ]);
        $this->actingAs($this->preparer());

        $first = $this->getJson(route('reports.lines', ['kind' => 'payments']))->assertJsonCount(500, 'lines');
        $second = $this->getJson(route('reports.lines', ['kind' => 'payments', 'cursor' => $first->json('nextCursor')]))
            ->assertJsonCount(1, 'lines')->assertJsonPath('nextCursor', null);

        $this->assertSame($lines->pluck('id')->all(), array_merge(array_column($first->json('lines'), 'id'), array_column($second->json('lines'), 'id')));
    }

    public function test_print_designer_receives_the_chosen_summary_or_filtered_details_with_company_templates(): void
    {
        $payment = $this->at('2026-10-01 08:10', fn () => $this->pay('40'));
        $this->at('2026-10-01 08:20', fn () => RecordCharge::handle($this->subscription, $this->collector, ChargeType::Penalty, '100', 'late'));
        $this->actingAs($this->preparer());

        $this->get(route('reports.index', ['print' => 1, 'print_view' => 'summary']))->assertInertia(fn ($page) => $page
            ->where('printData.columns.0.label', 'البند')
            ->where('printData.context.branchName', 'North')
            ->where('printData.rows', fn ($rows): bool => collect($rows)->contains(fn ($row): bool => $row['cells']['البند'] === 'إجمالي المقبوضات المسجّلة' && $row['cells']['المبلغ ₪'] === '40.00'))
            ->has('printTemplates'));
        $this->get(route('reports.index', ['print' => 1, 'print_all' => 1, 'print_view' => 'lines', 'kind' => 'payments']))->assertInertia(fn ($page) => $page
            ->where('printData.total', 1)
            ->where('printData.rows.0.cells.السند', LinePresenter::printedVoucherNumber($payment))
            ->where('printData.rows.0.cells.له', '40.00')
            ->where('printData.context.templatePage', '/reports'));
    }

    public function test_report_presents_weekly_and_monthly_periods_without_changing_the_filter_shape(): void
    {
        $this->actingAs($this->preparer());

        $this->get(route('reports.index', [
            'from' => '2026-09-26', 'to' => '2026-10-01', 'view' => 'weekly',
        ]))->assertInertia(fn ($page) => $page
            ->where('period.mode', 'weekly')
            ->where('filters', ['branch' => $this->north->id, 'from' => '2026-09-26', 'to' => '2026-10-01', 'kind' => 'all']));

        $this->get(route('reports.index', [
            'from' => '2026-10-01', 'to' => '2026-10-01', 'view' => 'monthly',
        ]))->assertInertia(fn ($page) => $page->where('period.mode', 'monthly'));
    }

    public function test_a_branch_report_weeks_start_on_the_branchs_own_day_like_its_cash_boxes(): void
    {
        ClosingSetting::startFor($this->north)->update(['week_starts_on' => 1]);
        $this->actingAs($this->preparer());

        $response = $this->get(route('reports.index', ['from' => '2026-09-28', 'to' => '2026-10-01', 'view' => 'weekly']));

        $response->assertInertia(fn ($page) => $page
            ->where('period.mode', 'weekly')
            ->where('period.previous', ['from' => '2026-09-21', 'to' => '2026-09-27'])
            ->where('presets.2', ['key' => 'week', 'label' => __('This week'), 'from' => '2026-09-28', 'to' => '2026-10-01']));
    }

    private function preparer(): User
    {
        $user = User::factory()->accountant()->create(['branch_id' => $this->north->id]);
        $user->permissions()->sync(Permission::idsFor([PermissionKey::ViewFinancialReports, PermissionKey::ExportFinancialReports]));

        return $user;
    }

    public function test_historical_debts_keep_later_cancellations_out_and_separate_credit_balances(): void
    {
        $charge = $this->at('2026-06-01 09:00', fn () => RecordCharge::handle($this->subscription, $this->collector, ChargeType::Penalty, '100', null));
        $this->at('2026-09-29 09:00', fn () => $this->pay('20'));
        $this->at('2026-09-30 09:00', fn () => RecordCharge::handle($this->subscription, $this->collector, ChargeType::Penalty, '50', null));
        $credited = Subscription::factory()->create(['branch_id' => $this->north->id]);
        $this->at('2026-09-30 09:30', fn () => $this->pay('30', [], $credited));
        $this->at('2026-10-01 09:00', fn () => CancelLine::cancel($charge, $this->collector, CorrectionReason::Duplicate, null));
        $this->at('2026-09-30 10:00', fn () => RecordCharge::handle(Subscription::factory()->create(['branch_id' => $this->south->id]), $this->collector, ChargeType::Penalty, '999', null));

        $this->actingAs($this->preparer())->get(route('reports.index', ['section' => 'debts', 'from' => '2026-09-30', 'to' => '2026-09-30', 'print' => 1]))->assertInertia(fn ($page) => $page
            ->where('debts.total', '130.00')
            ->where('debts.credit', '-30.00')
            ->where('debts.count', 1)
            ->where('debts.topTenShare', 100)
            ->where('detailTable.rows.0.id', $this->subscription->id)
            ->where('detailTable.rows.0.buckets.current', '50.00')
            ->where('detailTable.rows.0.buckets.older', '80.00')
            ->where('printData.rows.1.cells.الرصيد عليه', '130.00'));
    }

    public function test_report_statement_prints_signed_balances_and_positive_debit_credit_amounts(): void
    {
        $this->at('2026-09-30 09:00', fn () => RecordCharge::handle($this->subscription, $this->collector, ChargeType::Penalty, '100', null));
        $this->at('2026-10-01 09:00', fn () => $this->pay('150'));
        $owner = User::factory()->superAdmin()->create();

        $this->actingAs($owner)->get(route('reports.index', ['section' => 'statement', 'subscription' => $this->subscription->id, 'print' => 1]))->assertInertia(fn ($page) => $page
            ->where('reportStatement.opening', '100.00')
            ->where('reportStatement.credit', '150.00')
            ->where('reportStatement.debit', '0.00')
            ->where('reportStatement.closing', '-50.00')
            ->where('detailTable.rows.0.balance', '-50.00')
            ->where('detailTable.rows.0.credit', '150.00')
            ->where('printData.rows.1.cells.الرصيد', '-50.00')
            ->where('printData.rows.1.cells.له (دائن)', '150.00')
            ->where('printData.rows.2.cells.الرصيد', '-50.00')
            ->where('printData.rows.2.cells.له (دائن)', '150.00'));
    }

    public function test_report_accounts_require_subscription_access_and_respect_selected_branches(): void
    {
        $preparer = $this->preparer();
        $this->actingAs($preparer)->get(route('reports.index', ['section' => 'statement', 'subscription' => $this->subscription->id]))->assertForbidden();
        $foreign = Subscription::factory()->create(['branch_id' => $this->south->id]);
        $this->actingAs(User::factory()->superAdmin()->create());
        $this->get(route('reports.index', ['section' => 'statement', 'branch' => $this->north->id, 'subscription' => $foreign->id]))->assertNotFound();
        $this->get(route('reports.index', ['section' => 'statement', 'branch' => $this->north->id, 'search' => $foreign->account_number]))->assertInertia(fn ($page) => $page
            ->where('reportAccounts.total', 0));
    }

    public function test_box_report_uses_recorded_shekel_amounts_and_excludes_later_entries(): void
    {
        $payment = $this->at('2026-09-30 09:00', fn () => $this->pay('12.50', ['currency' => 'USD', 'exchange_rate' => '4.00']));
        $box = $payment->boxEntry->box;
        $this->at('2026-10-01 09:00', fn () => $this->pay('99', ['currency' => 'USD', 'exchange_rate' => '4.00']));

        $this->actingAs($this->preparer())->get(route('reports.index', ['section' => 'boxes', 'from' => '2026-09-30', 'to' => '2026-09-30']))->assertOk()->assertInertia(fn ($page) => $page
            ->has('detailTable.rows', 1)
            ->where('detailTable.rows.0.currency', 'ILS')
            ->where('detailTable.rows.0.amount', '50.00')
            ->where('detailTable.rows.0.count', 1)
            ->where('detailTable.rows.0.number', $box->number));
        $this->get(route('reports.index', ['section' => 'collections', 'from' => '2026-09-30', 'to' => '2026-09-30']))->assertInertia(fn ($page) => $page
            ->where('collections.currencies.0.currency', 'USD')
            ->where('collections.currencies.0.amount', '12.50')
            ->where('collections.currencies.0.total', '50.00'));
    }

    public function test_box_report_lists_only_boxes_open_during_the_period(): void
    {
        $earlier = $this->at('2026-09-20 09:00', fn () => $this->pay('30'))->boxEntry->box;
        $earlier->update(['status' => 'received', 'closed_at' => Carbon::parse('2026-09-21 18:00', 'Asia/Gaza'), 'received_at' => Carbon::parse('2026-09-22 09:00', 'Asia/Gaza')]);
        $other = User::factory()->collector()->create(['branch_id' => $this->north->id]);
        $current = $this->at('2026-09-29 09:00', fn () => RecordPayment::handle($this->subscription, $other, ['amount' => '20', 'currency' => 'ILS', 'payment_method' => 'cash']))->boxEntry->box;

        $this->actingAs($this->preparer())->get(route('reports.index', ['section' => 'boxes', 'from' => '2026-09-30', 'to' => '2026-09-30']))->assertInertia(fn ($page) => $page
            ->has('detailTable.rows', 1)
            ->where('detailTable.rows.0.boxId', $current->id)
            ->where('detailTable.rows.0.status', 'مفتوح'));
        $this->get(route('reports.index', ['section' => 'boxes', 'from' => '2026-09-20', 'to' => '2026-09-30']))->assertInertia(fn ($page) => $page
            ->has('detailTable.rows', 2)
            ->where('boxData.byStatus', [
                ['status' => 'مفتوح', 'boxes' => 1, 'currencies' => [['currency' => 'ILS', 'amount' => '20.00']]],
                ['status' => 'مغلق', 'boxes' => 0, 'currencies' => []],
                ['status' => 'مستلم', 'boxes' => 1, 'currencies' => [['currency' => 'ILS', 'amount' => '30.00']]],
            ])
            ->where('boxData.byType.0.type', 'cash')
            ->where('boxData.byType.0.stages', [
                ['status' => 'مفتوح', 'boxes' => 1, 'amount' => '20.00'],
                ['status' => 'مغلق', 'boxes' => 0, 'amount' => '0.00'],
                ['status' => 'مستلم', 'boxes' => 1, 'amount' => '30.00'],
            ])
            ->where('boxData.byType.1.label', 'حوالات بنكية'));
    }

    public function test_detail_sections_skip_the_period_summary_that_only_summary_sections_show(): void
    {
        $this->at('2026-10-01 08:00', fn () => $this->pay('40'));
        $this->actingAs(User::factory()->superAdmin()->create());

        foreach (['boxes', 'debts', 'statement'] as $section) {
            $this->get(route('reports.index', ['section' => $section]))->assertOk()->assertInertia(fn ($page) => $page
                ->where('flow', null)
                ->where('collections', null)
                ->where('comparison', null)
                ->where('transactions', null)
                ->where('readings', null)
                ->where('days', [])
                ->where('branchSummary', []));
        }
        $this->get(route('reports.index', ['section' => 'movements']))->assertInertia(fn ($page) => $page
            ->where('collections.total', '40.00')
            ->has('transactions.data', 1)
            ->has('branchSummary', Branch::count()));
    }

    public function test_statement_filters_preserve_historical_balances_and_print_only_matching_lines(): void
    {
        $this->at('2026-10-01 08:00', fn () => RecordCharge::handle($this->subscription, $this->collector, ChargeType::Penalty, '100', null));
        $this->at('2026-10-01 09:00', fn () => $this->pay('150'));
        $this->actingAs(User::factory()->superAdmin()->create());

        $this->get(route('reports.index', ['section' => 'statement', 'subscription' => $this->subscription->id, 'filter' => ['side' => 'credit'], 'print' => 1]))->assertInertia(fn ($page) => $page
            ->where('reportStatement.closing', '-50.00')
            ->where('detailTable.unfilteredTotal', 2)
            ->where('detailTable.total', 1)
            ->where('detailTable.rows.0.credit', '150.00')
            ->where('detailTable.rows.0.balance', '-50.00')
            ->where('detailTable.totals.credit', '150.00')
            ->where('detailTable.totals.debit', '0.00')
            ->has('printData.rows', 2)
            ->where('printData.rows.0.cells.الرصيد', '-50.00')
            ->where('printData.rows.1.cells.له (دائن)', '150.00'));
    }

    public function test_statement_totals_leave_out_payments_cancelled_within_the_period(): void
    {
        $this->at('2026-09-29 08:00', fn () => RecordCharge::handle($this->subscription, $this->collector, ChargeType::Penalty, '100', null));
        $this->at('2026-09-29 09:00', fn () => $this->pay('40'));
        $mistake = $this->at('2026-09-29 10:00', fn () => $this->pay('15'));
        $this->at('2026-09-29 10:05', fn () => CancelLine::cancel($mistake, $this->collector, CorrectionReason::Duplicate, null));
        $later = $this->at('2026-09-30 09:00', fn () => $this->pay('10'));
        $this->at('2026-10-01 09:00', fn () => CancelLine::cancel($later, $this->collector, CorrectionReason::NotReceived, null));
        $this->actingAs(User::factory()->superAdmin()->create());

        $this->get(route('reports.index', ['section' => 'statement', 'subscription' => $this->subscription->id, 'from' => '2026-09-29', 'to' => '2026-09-30']))->assertInertia(fn ($page) => $page
            ->where('reportStatement.debit', '100.00')
            ->where('reportStatement.credit', '50.00')
            ->where('reportStatement.closing', '50.00')
            ->where('detailTable.total', 5)
            ->where('detailTable.totals.debit', '100.00')
            ->where('detailTable.totals.credit', '50.00'));
    }

    public function test_statement_without_period_movements_keeps_its_opening_balance_and_has_no_fake_table_rows(): void
    {
        $this->at('2026-09-30 09:00', fn () => RecordCharge::handle($this->subscription, $this->collector, ChargeType::Penalty, '7178', null));
        $this->actingAs(User::factory()->superAdmin()->create());

        $this->get(route('reports.index', ['section' => 'statement', 'subscription' => $this->subscription->id]))->assertInertia(fn ($page) => $page
            ->where('reportStatement.opening', '7178.00')
            ->where('reportStatement.closing', '7178.00')
            ->where('detailTable.total', 0)
            ->where('detailTable.active', false)
            ->where('detailTable.rows', []));
    }

    public function test_detail_tables_search_and_sort_debts_with_matching_print_totals(): void
    {
        $a = Subscription::factory()->create(['branch_id' => $this->north->id, 'full_name' => 'أحمد علي']);
        $b = Subscription::factory()->create(['branch_id' => $this->north->id, 'full_name' => 'احمد محمود']);
        $this->at('2026-10-01 08:00', fn () => RecordCharge::handle($a, $this->collector, ChargeType::Penalty, '20', null));
        $this->at('2026-10-01 08:30', fn () => RecordCharge::handle($b, $this->collector, ChargeType::Penalty, '100', null));
        $this->actingAs($this->preparer());

        $this->get(route('reports.index', ['section' => 'debts', 'search' => 'احمد', 'sort' => 'balance', 'direction' => 'asc', 'print' => 1]))->assertInertia(fn ($page) => $page
            ->where('detailTable.total', 2)
            ->where('detailTable.rows.0.balance', '20.00')
            ->where('detailTable.rows.1.balance', '100.00')
            ->where('detailTable.totals.balance', '120.00')
            ->where('printData.rows.2.cells.الرصيد عليه', '120.00'));
        $this->get(route('reports.index', ['section' => 'debts', 'search' => ['invalid']]))->assertSessionHasErrors('search');
    }

    public function test_viewing_without_the_export_permission_gets_the_screen_but_not_the_excel_rows_or_a_full_print(): void
    {
        $this->at('2026-10-01 08:00', fn () => RecordCharge::handle($this->subscription, $this->collector, ChargeType::Penalty, '10', null));
        $viewer = User::factory()->accountant()->create(['branch_id' => $this->north->id]);
        $viewer->permissions()->sync(Permission::idsFor([PermissionKey::ViewFinancialReports]));
        $this->actingAs($viewer);

        $this->get(route('reports.index', ['section' => 'debts']))->assertOk()->assertInertia(fn ($page) => $page
            ->where('canExport', false)
            ->has('detailTable.rows', 1));
        $this->get(route('reports.index', ['section' => 'debts']), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
            'X-Inertia-Partial-Component' => 'Reports/Index',
            'X-Inertia-Partial-Data' => 'detailExport',
        ])->assertForbidden();
        $this->get(route('reports.index', ['section' => 'debts', 'print' => 1]))->assertForbidden();
        $this->get(route('reports.index', ['print' => 1, 'print_view' => 'lines', 'per_page' => 100]))->assertForbidden();
        $this->get(route('reports.export'))->assertForbidden();
    }

    public function test_detail_tables_send_one_page_and_load_every_matching_row_only_for_export(): void
    {
        $debtors = Subscription::factory()->count(17)->create(['branch_id' => $this->north->id, 'circuit_breaker_id' => $this->subscription->circuit_breaker_id, 'meter_box_id' => $this->subscription->meter_box_id, 'registered_by' => $this->collector->id]);
        $debtors->each(fn (Subscription $debtor, int $index) => $this->at('2026-10-01 08:00', fn () => RecordCharge::handle($debtor, $this->collector, ChargeType::Penalty, (string) (10 + $index), null)));
        $this->actingAs($this->preparer());

        $this->get(route('reports.index', ['section' => 'debts', 'per_page' => 15, 'page' => 2]))->assertInertia(fn ($page) => $page
            ->has('detailTable.rows', 2)
            ->where('detailTable.total', 17)
            ->where('detailTable.meta', ['current_page' => 2, 'last_page' => 2, 'from' => 16, 'to' => 17, 'total' => 17])
            ->where('detailTable.totals.balance', '306.00')
            ->missing('debts.rows')
            ->missing('detailExport')
            ->reloadOnly('detailExport', fn ($reload) => $reload->has('detailExport', 17)));
        $this->get(route('reports.index', ['section' => 'debts', 'per_page' => 15, 'page' => 9]))->assertInertia(fn ($page) => $page
            ->where('detailTable.meta.current_page', 2));
    }

    public function test_account_directory_lists_and_searches_all_readable_subscribers_beyond_the_first_page(): void
    {
        $accounts = Subscription::factory()->count(31)->create(['branch_id' => $this->north->id, 'circuit_breaker_id' => $this->subscription->circuit_breaker_id, 'meter_box_id' => $this->subscription->meter_box_id, 'registered_by' => $this->collector->id]);
        $last = $accounts->last();
        $foreign = Subscription::factory()->create(['branch_id' => $this->south->id]);
        $this->actingAs(User::factory()->superAdmin()->create());
        $scope = ['section' => 'statement', 'branch' => $this->north->id];

        $this->get(route('reports.index', $scope))->assertInertia(fn ($page) => $page
            ->where('reportStatement', null)
            ->where('reportAccounts.total', 32)
            ->has('reportAccounts.data', 15));
        $this->get(route('reports.index', [...$scope, 'page' => 3]))->assertInertia(fn ($page) => $page
            ->where('reportAccounts.current_page', 3)
            ->has('reportAccounts.data', 2)
            ->where('reportAccounts.data.1.id', $last->id));
        $this->get(route('reports.index', [...$scope, 'search' => $last->account_number]))->assertInertia(fn ($page) => $page
            ->where('reportAccounts.total', 1)
            ->where('reportAccounts.data.0.id', $last->id));
        $this->get(route('reports.index', [...$scope, 'search' => $foreign->account_number]))->assertInertia(fn ($page) => $page->where('reportAccounts.total', 0));
    }

    public function test_account_directory_requires_subscriber_permission_and_hides_unreadable_archived_accounts(): void
    {
        $actor = $this->preparer();
        $this->actingAs($actor)->get(route('reports.index', ['section' => 'statement']))->assertInertia(fn ($page) => $page->where('reportAccounts', null));
        $actor->permissions()->sync(Permission::idsFor([PermissionKey::ViewFinancialReports, PermissionKey::ViewSubscriptions]));
        $actor->unsetRelation('permissions');
        $archived = Subscription::factory()->create(['branch_id' => $this->north->id, 'archived_at' => now()]);

        $this->get(route('reports.index', ['section' => 'statement']))->assertInertia(fn ($page) => $page
            ->where('reportAccounts.total', 1)
            ->where('reportAccounts.data.0.id', $this->subscription->id));
        $this->get(route('reports.index', ['section' => 'statement', 'search' => $archived->account_number]))->assertInertia(fn ($page) => $page
            ->where('reportAccounts.total', 0));
    }

    /**
     * @param  array<string, string>  $details
     */
    private function pay(string $amount, array $details = [], ?Subscription $subscription = null): SubscriptionTransaction
    {
        return RecordPayment::handle($subscription ?? $this->subscription, $this->collector, [
            'amount' => $amount, 'currency' => 'ILS', 'payment_method' => 'cash', ...$details,
        ]);
    }

    /**
     * @template TResult
     *
     * @param  callable(): TResult  $record
     * @return TResult
     */
    private function at(string $moment, callable $record): mixed
    {
        $this->travelTo(Carbon::parse($moment, 'Asia/Gaza'));
        $result = $record();
        $this->travelTo(Carbon::parse('2026-10-01 10:00', 'Asia/Gaza'));

        return $result;
    }

    public function test_the_csv_download_escapes_text_that_a_spreadsheet_would_run_as_a_formula(): void
    {
        $this->subscription->update(['full_name' => '=HYPERLINK("https://evil.example","x")']);
        $this->at('2026-10-01 08:10', fn () => $this->pay('40'));
        $this->actingAs($this->preparer());

        $csv = $this->get(route('reports.export'))->streamedContent();

        $this->assertStringContainsString("\"'=HYPERLINK(", $csv);
        $this->assertStringNotContainsString(',"=HYPERLINK(', $csv);
    }
}
