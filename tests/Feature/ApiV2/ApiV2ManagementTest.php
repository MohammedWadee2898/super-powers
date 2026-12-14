<?php

namespace Tests\Feature\ApiV2;

use App\Enums\PermissionKey;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\Subscription;
use App\Models\SubscriptionTransaction;
use App\Models\User;
use App\Notifications\ActionCompleted;
use App\Support\Platform\PlanFeatures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Phase 5b management screens: the dashboard, the financial log, debt
 * aging, the transaction audit log, the financial report, branch
 * performance and the notifications.
 */
class ApiV2ManagementTest extends TestCase
{
    use CallsApiV2;
    use RefreshDatabase;

    private function charged(User $user, string $amount, array $attributes = []): Subscription
    {
        $subscription = Subscription::factory()->create(['branch_id' => $user->branch_id, ...$attributes]);
        SubscriptionTransaction::factory()->for($subscription)->create(['amount' => $amount, 'created_at' => now()->subDays(40)]);

        return $subscription;
    }

    private function paid(User $collector, Subscription $subscription, string $amount = '30'): void
    {
        $this->asApp($collector)->postJson("/api/v2/subscriptions/{$subscription->id}/payments", [
            'operation_id' => $this->operationId(), 'collector_confirmed' => true, 'amount' => $amount, 'currency' => 'ILS', 'payment_method' => 'cash',
        ])->assertCreated();
    }

    public function test_the_dashboard_shows_only_the_sections_the_user_may_open(): void
    {
        $manager = $this->userWith([PermissionKey::ViewCollections, PermissionKey::ViewSubscriptions, PermissionKey::ViewDebtAging, PermissionKey::RecordCollections, PermissionKey::RecordCashPayments]);
        $subscription = $this->charged($manager, '100.00');
        $this->paid($manager, $subscription);
        $this->charged($this->userWith([]), '999.00');

        $this->asApp($manager)->getJson('/api/v2/dashboard?days=7')->assertOk()
            ->assertJsonPath('scope.company', false)->assertJsonPath('filters.days', 7)
            ->assertJsonPath('sections.collections.total', '30.00')->assertJsonPath('sections.collections.today.count', 1)
            ->assertJsonPath('sections.subscriptions.total', 1)
            ->assertJsonMissingPath('sections.meter_boxes')->assertJsonMissingPath('sections.readings')
            ->assertJsonPath('has_debts', true)->assertJsonPath('has_latest_payments', true)
            ->assertJsonPath('branch_options', null);
        $this->getJson('/api/v2/dashboard/debts')->assertOk()->assertJsonPath('total', '70.00')->assertJsonPath('top.0.subscription_id', $subscription->id);
        $this->getJson('/api/v2/dashboard/latest-payments')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('sum', '30.00')
            ->assertJsonPath('data.0.subscription_id', $subscription->id)->assertJsonPath('data.0.is_cash', true);
        $this->getJson('/api/v2/dashboard?days=5')->assertUnprocessable()->assertJsonValidationErrors('days');
    }

    public function test_the_dashboard_parts_need_their_permissions(): void
    {
        $sender = $this->userWith([PermissionKey::SendMessages]);

        $this->asApp($sender)->getJson('/api/v2/dashboard')->assertOk()->assertJsonPath('sections', [])->assertJsonPath('has_debts', false);
        $this->getJson('/api/v2/dashboard/debts')->assertForbidden();
        $this->getJson('/api/v2/dashboard/latest-payments')->assertForbidden();
    }

    public function test_the_ledger_lists_the_branch_lines_with_totals(): void
    {
        $viewer = $this->userWith([PermissionKey::ViewCollections, PermissionKey::RecordCollections, PermissionKey::RecordCashPayments]);
        $subscription = $this->charged($viewer, '100.00');
        $this->paid($viewer, $subscription);
        $this->charged($this->userWith([]), '999.00');

        $this->asApp($viewer)->getJson('/api/v2/ledger?period=all')->assertOk()
            ->assertJsonPath('meta.total', 2)->assertJsonPath('totals.charged', '100.00')->assertJsonPath('totals.credited', '30.00')
            ->assertJsonPath('data.0.subscription_id', $subscription->id)->assertJsonPath('data.0.type', 'payment')->assertJsonPath('data.0.is_credit', true);
        $this->getJson('/api/v2/ledger?period=7')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('opening_balance', '100.00');
        $this->getJson('/api/v2/ledger?period=custom')->assertUnprocessable()->assertJsonValidationErrors(['from', 'to']);
        $this->asApp($this->userWith([PermissionKey::RecordCollections]))->getJson('/api/v2/ledger')->assertForbidden();
    }

    public function test_receivables_age_the_branch_debts(): void
    {
        $viewer = $this->userWith([PermissionKey::ViewDebtAging]);
        $debtor = $this->charged($viewer, '100.00');
        $this->charged($this->userWith([]), '999.00');

        $this->asApp($viewer)->getJson('/api/v2/receivables')->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('summary.total', '100.00')
            ->assertJsonPath('data.0.subscription_id', $debtor->id)->assertJsonPath('data.0.balance', '100.00')
            ->assertJsonPath('collection.charged_30', '0.00')
            ->assertJsonStructure(['buckets' => [['key', 'label', 'amount', 'count', 'share']]]);
        $this->getJson('/api/v2/receivables?age=90')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v2/receivables?age=45')->assertUnprocessable()->assertJsonValidationErrors('age');
        $this->asApp($this->userWith([PermissionKey::ViewCollections]))->getJson('/api/v2/receivables')->assertForbidden();
    }

    public function test_the_transaction_audit_lists_the_branch_changes(): void
    {
        $auditor = $this->userWith([PermissionKey::ViewTransactionAudit]);

        $this->asApp($auditor)->getJson('/api/v2/transaction-audit?period=all')->assertOk()
            ->assertJsonPath('meta.total', 0)->assertJsonPath('counts.amendment', 0)->assertJsonPath('kinds.0.key', 'amendment');
        $this->getJson('/api/v2/transaction-audit?kind=other')->assertUnprocessable()->assertJsonValidationErrors('kind');
        $this->asApp($this->userWith([PermissionKey::ViewCollections]))->getJson('/api/v2/transaction-audit')->assertForbidden();
    }

    public function test_the_financial_report_summarizes_the_period_against_the_one_before(): void
    {
        $viewer = $this->userWith([PermissionKey::ViewFinancialReports, PermissionKey::RecordCollections, PermissionKey::RecordCashPayments]);
        $this->paid($viewer, $this->charged($viewer, '100.00'));
        $today = now(config('app.business_timezone'))->toDateString();

        $this->asApp($viewer)->getJson("/api/v2/reports/summary?from={$today}&to={$today}")->assertOk()
            ->assertJsonPath('filters.branch', $viewer->branch_id)->assertJsonPath('collections.total', '30.00')
            ->assertJsonPath('comparison.total', '0.00')->assertJsonPath('comparison.difference', '30.00')
            ->assertJsonPath('branch_summary', [])->assertJsonStructure(['flow' => ['opening', 'charges_total', 'credits_total', 'closing'], 'period']);
        $this->getJson('/api/v2/reports/summary?from=2020-01-01&to=2026-01-01')->assertUnprocessable()->assertJsonValidationErrors('from');
        $this->asApp($this->userWith([PermissionKey::ViewCollections]))->getJson('/api/v2/reports/summary')->assertForbidden();
    }

    public function test_branch_performance_ranks_branches_for_the_super_admin_and_sends_others_to_their_own(): void
    {
        $admin = User::factory()->create(['role' => UserRole::SuperAdmin, 'branch_id' => null]);
        $branches = Branch::factory()->count(2)->create();
        $manager = $this->userWith([PermissionKey::ViewBranchPerformance], ['branch_id' => $branches[0]->id]);

        $this->asApp($admin)->getJson('/api/v2/branch-performance?sort=debts')->assertOk()
            ->assertJsonPath('sort', 'debts')->assertJsonPath('summary.branches', Branch::query()->count())->assertJsonStructure(['branches' => [['id', 'name', 'rank', 'charges_total', 'owed']]]);
        $this->getJson("/api/v2/branch-performance/{$branches[1]->id}")->assertOk()->assertJsonPath('branch.id', $branches[1]->id)->assertJsonPath('can_compare_branches', true);
        $this->asApp($manager)->getJson('/api/v2/branch-performance')->assertStatus(303)->assertJsonPath('branch_id', $branches[0]->id);
        $this->getJson("/api/v2/branch-performance/{$branches[0]->id}")->assertOk()->assertJsonPath('can_compare_branches', false)->assertJsonStructure(['team', 'daily_charges']);
        $this->getJson("/api/v2/branch-performance/{$branches[1]->id}")->assertForbidden();
        $this->asApp($this->userWith([PermissionKey::ViewCollections]))->getJson('/api/v2/branch-performance')->assertForbidden();
    }

    /** @return array<string, array{string, list<string>, list<array{string, string}>}> */
    public static function planFeatures(): array
    {
        return [
            'advanced reports' => ['advanced_reports', ['finance.ledger', 'finance.receivables', 'reports.summary', 'reports.branch_performance'], [['get', '/api/v2/ledger'], ['get', '/api/v2/reports/summary'], ['get', '/api/v2/branch-performance']]],
            'financial audit' => ['financial_audit', ['audit.approvals', 'audit.transactions'], [['get', '/api/v2/transaction-audit'], ['post', '/api/v2/period-audits']]],
            'disconnections' => ['disconnections', ['disconnections.field'], [['get', '/api/v2/disconnection-lists']]],
            'dashboard' => ['dashboard', ['dashboard'], [['get', '/api/v2/dashboard']]],
        ];
    }

    /**
     * @param  list<string>  $screens
     * @param  list<array{string, string}>  $probes
     */
    #[DataProvider('planFeatures')]
    public function test_a_5b_screen_leaves_me_and_its_endpoints_refuse_without_its_plan_feature(string $feature, array $screens, array $probes): void
    {
        $this->app->instance(PlanFeatures::class, new class($feature) extends PlanFeatures
        {
            public function __construct(private string $missing) {}

            public function enabled(string $key): bool
            {
                return $key !== $this->missing;
            }
        });
        $admin = User::factory()->superAdmin()->create();

        $listed = array_column($this->asApp($admin)->getJson('/api/v2/me')->assertOk()->json('screens'), 'key');

        $this->assertSame([], array_values(array_intersect($screens, $listed)));
        $this->assertContains('subscriptions.browse', $listed);
        foreach ($probes as [$method, $url]) {
            $this->json($method, $url, ['operation_id' => $this->operationId()])->assertForbidden()->assertJsonPath('code', 'plan_feature_missing');
        }
    }

    public function test_notifications_are_the_users_own_and_are_marked_read(): void
    {
        $user = $this->userWith([PermissionKey::RecordCollections]);
        $other = $this->userWith([PermissionKey::RecordCollections]);
        $user->notify(new ActionCompleted('subscription-phone-updated', 'أحمد'));
        $user->notify(new ActionCompleted('meter-readings-approved', 'عدد القراءات: 2'));
        $user->notify(new ActionCompleted('a-later-action', 'قائمة'));
        $other->notify(new ActionCompleted('subscription-phone-updated', 'سامي'));
        $first = $user->notifications()->latest()->first()->id;

        $this->asApp($user)->getJson('/api/v2/notifications')->assertOk()->assertJsonPath('meta.total', 3)->assertJsonPath('unread_count', 3)
            ->assertJsonPath('data.0.read_at', null)->assertJsonStructure(['data' => [['id', 'action', 'label', 'subject', 'created_at']]]);
        $read = ['operation_id' => $this->operationId(), 'ids' => [$first, $other->notifications()->first()->id]];
        $this->postJson('/api/v2/notifications/read', $read)->assertNoContent();
        $this->postJson('/api/v2/notifications/read', $read)->assertNoContent()->assertHeader('Idempotent-Replayed', 'true');
        $this->postJson('/api/v2/notifications/read', [...$read, 'ids' => []])->assertConflict()->assertJsonPath('code', 'operation_conflict');
        $this->postJson('/api/v2/notifications/read')->assertUnprocessable()->assertJsonValidationErrors('operation_id');
        $this->getJson('/api/v2/notifications')->assertJsonPath('unread_count', 2);
        $this->postJson('/api/v2/notifications/read', ['operation_id' => $this->operationId()])->assertNoContent();
        $this->getJson('/api/v2/notifications')->assertJsonPath('unread_count', 0);
        $this->assertSame(1, $other->unreadNotifications()->count());
    }

    public function test_a_notification_carries_the_websites_wording_of_its_action(): void
    {
        $user = $this->userWith([PermissionKey::RecordCollections]);
        $user->notify(new ActionCompleted('meter-readings-approved', 'عدد القراءات: 2'));
        $user->notify(new ActionCompleted('a-later-action', 'قائمة'));
        $labels = collect($this->asApp($user)->getJson('/api/v2/notifications')->assertOk()->json('data'))->pluck('label', 'action');

        $this->assertEquals(['meter-readings-approved' => 'تم اعتماد القراءات بنجاح.', 'a-later-action' => null], $labels->all());
    }

    public function test_the_servers_wording_is_the_websites_list(): void
    {
        preg_match_all("/^ {4}'([^']+)': '([^']*)',$/m", file_get_contents(resource_path('js/lib/actionMessages.js')), $website, PREG_SET_ORDER);
        $messages = collect($website)->mapWithKeys(fn (array $line): array => [$line[1] => $line[2]])->all();

        $this->assertNotEmpty($messages);
        $this->assertSame($messages, require lang_path('ar/actions.php'));
    }
}
