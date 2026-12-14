<?php

namespace Tests\Feature\ApiV2;

use App\Enums\UserRole;
use App\Models\Branch;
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
        ];

        foreach ($probes as $screen => $probe) {
            $status = $probe()->getStatusCode();
            $this->assertSame(in_array($screen, $screens, true), ! in_array($status, [403, 404], true), "{$role->value}: {$screen} answered {$status}");
        }
    }
}
