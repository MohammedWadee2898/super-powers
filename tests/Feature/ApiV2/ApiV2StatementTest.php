<?php

namespace Tests\Feature\ApiV2;

use App\Enums\PermissionKey;
use App\Models\Subscription;
use App\Models\SubscriptionTransaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 5b subscriber screens: browsing with filters, the full statement,
 * a payment's receipt and changing the phone number.
 */
class ApiV2StatementTest extends TestCase
{
    use CallsApiV2;
    use RefreshDatabase;

    private function owing(User $user, string $balance, array $attributes = []): Subscription
    {
        $subscription = Subscription::factory()->create(['branch_id' => $user->branch_id, ...$attributes]);
        SubscriptionTransaction::factory()->for($subscription)->create(['amount' => $balance]);

        return $subscription;
    }

    private function paid(User $collector, Subscription $subscription): int
    {
        return $this->asApp($collector)->postJson("/api/v2/subscriptions/{$subscription->id}/payments", [
            'operation_id' => $this->operationId(), 'collector_confirmed' => true, 'amount' => '40', 'currency' => 'ILS', 'payment_method' => 'cash',
        ])->assertCreated()->json('id');
    }

    public function test_the_browse_filters_by_status_balance_and_meter_box(): void
    {
        $viewer = $this->userWith([PermissionKey::ViewSubscriptions]);
        $owing = $this->owing($viewer, '50.00');
        $credit = $this->owing($viewer, '-20.00', ['status' => 'suspended']);
        $zero = $this->owing($viewer, '0.00');

        $this->asApp($viewer)->getJson('/api/v2/subscriptions?balance=owing')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $owing->id);
        $this->getJson('/api/v2/subscriptions?balance=credit')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $credit->id);
        $this->getJson('/api/v2/subscriptions?balance=zero')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $zero->id);
        $this->getJson('/api/v2/subscriptions?status=suspended')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $credit->id);
        $this->getJson("/api/v2/subscriptions?meter_box_id={$zero->meter_box_id}")->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $zero->id);
        $this->getJson('/api/v2/subscriptions?balance=all')->assertUnprocessable()->assertJsonPath('code', 'validation_failed')->assertJsonValidationErrors('balance');
    }

    public function test_the_statement_shows_the_lines_and_what_the_user_may_do(): void
    {
        $collector = $this->userWith([PermissionKey::ViewSubscriptions, PermissionKey::RecordCollections, PermissionKey::RecordCashPayments]);
        $subscription = $this->owing($collector, '100.00');
        $paymentId = $this->paid($collector, $subscription);

        $response = $this->getJson("/api/v2/subscriptions/{$subscription->id}/statement")->assertOk()
            ->assertJsonPath('subscription.id', $subscription->id)
            ->assertJsonPath('summary.balance', '60.00')
            ->assertJsonPath('summary.paid', '40.00')
            ->assertJsonPath('summary.payments_count', 1)
            ->assertJsonCount(2, 'entries')
            ->assertJsonPath('entries.1.id', $paymentId)
            ->assertJsonPath('entries.1.has_receipt', true)
            ->assertJsonPath('entries.1.balance', '60.00')
            ->assertJsonPath('abilities.record_payment', true)
            ->assertJsonPath('abilities.add_charge', false);

        $this->assertArrayNotHasKey('receiptUrl', $response->json('entries.1'));
        $this->assertArrayNotHasKey('available_actions', $response->json('entries.1'));
    }

    public function test_the_statement_needs_the_view_permission_and_the_branch(): void
    {
        $collector = $this->userWith([PermissionKey::RecordCollections, PermissionKey::RecordCashPayments]);
        $own = $this->owing($collector, '10.00');
        $viewer = $this->userWith([PermissionKey::ViewSubscriptions]);
        $foreign = Subscription::factory()->create();

        $this->asApp($collector)->getJson("/api/v2/subscriptions/{$own->id}/statement")->assertForbidden()->assertJsonPath('code', 'forbidden');
        $this->asApp($viewer)->getJson("/api/v2/subscriptions/{$foreign->id}/statement")->assertNotFound()->assertJsonPath('code', 'not_found');
    }

    public function test_the_receipt_is_for_whoever_takes_the_payments_and_only_for_payments(): void
    {
        $collector = $this->userWith([PermissionKey::RecordCollections, PermissionKey::RecordCashPayments]);
        $subscription = $this->owing($collector, '100.00');
        $paymentId = $this->paid($collector, $subscription);
        $charge = $subscription->transactions()->where('amount', '>', 0)->value('id');
        $other = $this->owing($collector, '5.00');

        $this->getJson("/api/v2/subscriptions/{$subscription->id}/payments/{$paymentId}/receipt")->assertOk()
            ->assertJsonPath('subscription.account_number', $subscription->account_number)
            ->assertJsonPath('receipt.id', $paymentId)
            ->assertJsonPath('receipt.amount', '40.00')
            ->assertJsonPath('receipt.payment_method', 'cash')
            ->assertJsonPath('receipt.balance_after', '60.00')
            ->assertJsonPath('receipt.recorded_by', $collector->name);
        $this->getJson("/api/v2/subscriptions/{$subscription->id}/payments/{$charge}/receipt")->assertNotFound();
        // The payment of one subscription is not found under another.
        $this->getJson("/api/v2/subscriptions/{$other->id}/payments/{$paymentId}/receipt")->assertNotFound();
        $this->asApp($this->userWith([PermissionKey::RecordMeterReadings], ['branch_id' => $collector->branch_id]))
            ->getJson("/api/v2/subscriptions/{$subscription->id}/payments/{$paymentId}/receipt")->assertForbidden();
    }

    public function test_the_phone_is_changed_once_per_operation(): void
    {
        $editor = $this->userWith([PermissionKey::ViewSubscriptions, PermissionKey::UpdateSubscriptions]);
        $subscription = Subscription::factory()->create(['branch_id' => $editor->branch_id, 'subscription_phone' => '0599000111']);
        $payload = ['operation_id' => $this->operationId(), 'phone' => '٠٥٩٩-١٢٣ ٤٥٦'];
        $url = "/api/v2/subscriptions/{$subscription->id}/phone";

        $this->asApp($editor)->patchJson($url, $payload)->assertOk()->assertJsonPath('phone', '0599123456');
        $this->patchJson($url, $payload)->assertOk()->assertHeader('Idempotent-Replayed', 'true');
        $this->patchJson($url, [...$payload, 'phone' => '0599000999'])->assertConflict()->assertJsonPath('code', 'operation_conflict');
        $this->patchJson($url, ['operation_id' => $this->operationId(), 'phone' => '123'])->assertUnprocessable()
            ->assertJsonPath('errors.phone.0', 'رقم الجوال يجب أن يتكون من 10 أرقام ويبدأ بـ 059 أو 056.');
        $this->assertSame('0599123456', $subscription->refresh()->subscription_phone);
    }

    public function test_the_phone_needs_the_update_permission_and_the_branch(): void
    {
        $viewer = $this->userWith([PermissionKey::ViewSubscriptions]);
        $own = Subscription::factory()->create(['branch_id' => $viewer->branch_id]);
        $editor = $this->userWith([PermissionKey::UpdateSubscriptions]);
        $foreign = Subscription::factory()->create();

        $this->asApp($viewer)->patchJson("/api/v2/subscriptions/{$own->id}/phone", ['operation_id' => $this->operationId(), 'phone' => '0599123456'])->assertForbidden();
        $this->asApp($editor)->patchJson("/api/v2/subscriptions/{$foreign->id}/phone", ['operation_id' => $this->operationId(), 'phone' => '0599123456'])->assertNotFound();
    }
}
