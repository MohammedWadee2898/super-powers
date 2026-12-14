<?php

namespace Tests\Feature\ApiV2;

use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\ReadingCycle;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The screens `GET /me` lists follow the same rules the screens' endpoints
 * authorize with: for each starter role, a listed screen's endpoint is
 * open and an unlisted one's is refused (GAPS G1).
 */
class ScreenCatalogTest extends TestCase
{
    use CallsApiV2;
    use RefreshDatabase;

    /** @return array<string, array{UserRole}> */
    public static function roles(): array
    {
        return array_combine(
            array_map(fn (UserRole $role): string => $role->value, UserRole::cases()),
            array_map(fn (UserRole $role): array => [$role], UserRole::cases()),
        );
    }

    #[DataProvider('roles')]
    public function test_each_listed_screen_opens_and_each_hidden_one_is_refused(UserRole $role): void
    {
        $branch = Branch::factory()->create();
        $user = User::factory()->create(['role' => $role, 'branch_id' => $role === UserRole::SuperAdmin ? null : $branch->id]);
        $subscription = Subscription::factory()->create(['branch_id' => $branch->id]);
        $cycle = ReadingCycle::factory()->create(['branch_id' => $branch->id]);
        $this->asApp($user);
        if ($role === UserRole::FinancialAuditor) {
            // Audit-only accounts are refused before any screen (GAPS G9).
            $this->getJson('/api/v2/me')->assertForbidden()->assertJsonPath('code', 'audit_only');

            return;
        }
        $screens = array_column($this->getJson('/api/v2/me')->assertOk()->json('screens'), 'key');

        $probes = [
            'readings.entry' => fn () => $this->getJson('/api/v2/reading-assignments'),
            'readings.weekly' => fn () => $this->getJson('/api/v2/readings'),
            'readings.distribution' => fn () => $this->getJson('/api/v2/reading-distribution'),
            'collections.search' => fn () => $this->getJson('/api/v2/subscriptions'),
            'collections.history' => fn () => $this->getJson("/api/v2/subscriptions/{$subscription->id}/transactions"),
            'collections.payment' => fn () => $this->postJson("/api/v2/subscriptions/{$subscription->id}/payments", ['operation_id' => $this->operationId()]),
            'collections.split' => fn () => $this->postJson('/api/v2/split-payments', ['operation_id' => $this->operationId()]),
            'messages.subscribers' => fn () => $this->getJson('/api/v2/messages/subscribers'),
            'messages.send' => fn () => $this->postJson("/api/v2/subscriptions/{$subscription->id}/messages", ['operation_id' => $this->operationId()]),
            'cash_boxes.mine' => fn () => $this->getJson('/api/v2/cash-boxes/mine'),
            'dashboard' => fn () => $this->getJson('/api/v2/dashboard'),
            'subscriptions.statement' => fn () => $this->getJson("/api/v2/subscriptions/{$subscription->id}/statement"),
            'subscriptions.browse' => fn () => $this->getJson('/api/v2/subscriptions?status=active'),
            'readings.approval' => fn () => $this->postJson('/api/v2/meter-readings/approve', ['operation_id' => $this->operationId()]),
            'readings.submissions' => fn () => $this->getJson("/api/v2/reading-cycles/{$cycle->id}/submissions"),
            'cash_boxes.branch' => fn () => $this->getJson("/api/v2/branches/{$branch->id}/cash-boxes"),
            'cash_boxes.mine_actions' => fn () => $this->postJson('/api/v2/audit-notes/999999/reply', ['operation_id' => $this->operationId(), 'body' => 'رد']),
            'collections.summary' => fn () => $this->getJson('/api/v2/collections/summary'),
            'audit.approvals' => fn () => $this->postJson('/api/v2/period-audits', ['operation_id' => $this->operationId()]),
            'audit.transactions' => fn () => $this->getJson('/api/v2/transaction-audit'),
            'finance.ledger' => fn () => $this->getJson('/api/v2/ledger'),
            'finance.receivables' => fn () => $this->getJson('/api/v2/receivables'),
            'reports.summary' => fn () => $this->getJson('/api/v2/reports/summary'),
            'reports.branch_performance' => fn () => $this->getJson("/api/v2/branch-performance/{$branch->id}"),
            'disconnections.field' => fn () => $this->getJson('/api/v2/disconnection-lists'),
        ];
        // A screen reached through a record that does not exist answers 404 for those who may open it, 403 for the rest.
        $missingIsOpen = ['cash_boxes.mine_actions'];

        foreach ($probes as $screen => $probe) {
            $status = $probe()->getStatusCode();
            $refused = in_array($screen, $missingIsOpen, true) ? $status === 403 : in_array($status, [403, 404], true);
            $this->assertSame(in_array($screen, $screens, true), ! $refused, "{$role->value}: {$screen} answered {$status}");
        }
    }
}
