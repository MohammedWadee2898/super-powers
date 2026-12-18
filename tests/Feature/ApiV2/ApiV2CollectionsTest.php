<?php

namespace Tests\Feature\ApiV2;

use App\Enums\PermissionKey;
use App\Models\Branch;
use App\Models\ClosingSetting;
use App\Models\Subscription;
use App\Models\SubscriptionTransaction;
use App\Models\User;
use App\Support\Ledger\RecordPayment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/**
 * The collection screens: finding a subscription, its account and
 * statement, payments, charges/discounts/clearings, split transfers, the
 * reference check and today's payments.
 */
class ApiV2CollectionsTest extends TestCase
{
    use CallsApiV2;
    use RefreshDatabase;

    private const TAKES_PAYMENTS = [PermissionKey::RecordCollections, PermissionKey::RecordCashPayments, PermissionKey::RecordTransferPayments];

    private function owing(User $user, string $balance = '100.00', array $attributes = []): Subscription
    {
        $subscription = Subscription::factory()->create(['branch_id' => $user->branch_id, ...$attributes]);
        SubscriptionTransaction::factory()->for($subscription)->create(['amount' => $balance]);

        return $subscription;
    }

    public function test_the_search_lists_the_branch_subscriptions_in_pages(): void
    {
        $collector = $this->userWith(self::TAKES_PAYMENTS);
        $first = $this->owing($collector, '300.00', ['account_number' => 'ACC-1', 'phone' => '0599000111']);
        $this->owing($collector, '200.00');
        $this->owing($collector, '100.00');
        $hidden = Subscription::factory()->create(['account_number' => 'ACC-OTHER']);

        $this->asApp($collector)->getJson('/api/v2/subscriptions?per_page=2')
            ->assertOk()
            ->assertJsonPath('meta', ['current_page' => 1, 'last_page' => 2, 'per_page' => 2, 'total' => 3])
            ->assertJsonPath('data.0.id', $first->id)
            ->assertJsonPath('data.0.balance', '300.00')
            ->assertJsonPath('data.0.phone', '0599000111');
        $this->getJson('/api/v2/subscriptions?search=ACC-OTHER')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v2/subscriptions?per_page=101')->assertUnprocessable()->assertJsonValidationErrors('per_page');
        $this->assertNotNull($hidden->id);
    }

    public function test_todays_collections_end_at_the_cut_off_of_the_branch_worked_in(): void
    {
        config(['app.business_timezone' => 'Asia/Gaza']);
        $workBranch = Branch::factory()->create();
        ClosingSetting::startFor($workBranch)->update(['cutoff_time' => '02:30']);
        $admin = User::factory()->superAdmin()->create(['branch_id' => Branch::factory()->create()->id]);
        $this->travelTo('2026-10-05 20:30:00'); // 23:30 on the 5th in Gaza
        RecordPayment::handle(Subscription::factory()->create(['branch_id' => $workBranch->id]), $admin, ['amount' => '10', 'currency' => 'ILS', 'payment_method' => 'cash']);
        $this->asApp($admin)->putJson('/api/v2/me/work-branch', ['branch_id' => $workBranch->id])->assertOk();

        // 01:45 on the 6th in Gaza: the branch worked in has not reached its 02:30 cut-off, so it is still the 5th there.
        $this->travelTo('2026-10-05 22:45:00');

        $this->getJson('/api/v2/collections/today')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('total', '10.00');
    }

    public function test_the_search_needs_a_collection_permission(): void
    {
        $reader = $this->userWith([PermissionKey::RecordMeterReadings]);

        $this->asApp($reader)->getJson('/api/v2/subscriptions')->assertForbidden()->assertJsonPath('code', 'forbidden');
    }

    public function test_the_subscriber_page_says_what_the_user_may_do(): void
    {
        $collector = $this->userWith([...self::TAKES_PAYMENTS, PermissionKey::AddCharges]);
        $subscription = $this->owing($collector);

        $this->asApp($collector)->getJson("/api/v2/subscriptions/{$subscription->id}")
            ->assertOk()
            ->assertJsonPath('subscription.balance', '100.00')
            ->assertJsonPath('permissions.record_payment', true)
            ->assertJsonPath('permissions.add_charge', true)
            ->assertJsonPath('permissions.add_discount', false)
            ->assertJsonPath('permissions.update_phone', false)
            ->assertJsonPath('permissions.view_statement', false)
            ->assertJsonStructure(['charge_types' => [['value', 'label', 'usual_amount', 'needs_reason']], 'messaging' => ['can_send', 'can_view_history', 'sms_available']]);
        $this->getJson('/api/v2/subscriptions/'.Subscription::factory()->create()->id)->assertNotFound();
    }

    public function test_the_statement_pages_with_the_balance_each_line_left(): void
    {
        $clerk = $this->userWith([PermissionKey::ViewSubscriptions]);
        $subscription = $this->owing($clerk, '100.00');
        $this->travel(1)->minutes();
        SubscriptionTransaction::factory()->for($subscription)->create(['amount' => '50.00', 'source_key' => 'second-line']);

        $this->asApp($clerk)->getJson("/api/v2/subscriptions/{$subscription->id}/transactions?per_page=1")
            ->assertOk()
            ->assertJsonPath('balance', '150.00')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.balance_after', '150.00');
        $this->getJson("/api/v2/subscriptions/{$subscription->id}/transactions?page=2&per_page=1")->assertJsonPath('data.0.balance_after', '100.00');
    }

    public function test_the_statement_needs_the_view_permission_in_the_branch(): void
    {
        $collector = $this->userWith(self::TAKES_PAYMENTS);
        $clerk = $this->userWith([PermissionKey::ViewSubscriptions]);

        $this->asApp($collector)->getJson('/api/v2/subscriptions/'.$this->owing($collector)->id.'/transactions')->assertForbidden();
        $this->asApp($clerk)->getJson('/api/v2/subscriptions/'.Subscription::factory()->create()->id.'/transactions')->assertNotFound();
    }

    public function test_a_transfer_payment_is_recorded_with_its_details(): void
    {
        $collector = $this->userWith(self::TAKES_PAYMENTS);
        $subscription = $this->owing($collector);

        $this->asApp($collector)->postJson("/api/v2/subscriptions/{$subscription->id}/payments", [
            'operation_id' => $operationId = $this->operationId(), 'collector_confirmed' => true, 'amount' => '30', 'currency' => 'ILS',
            'payment_method' => 'bank_transfer', 'bank_name' => 'بنك فلسطين', 'sender_name' => 'سامي', 'reference_number' => 'REF-1',
        ])->assertCreated()
            ->assertJsonPath('payment_method', 'bank_transfer')
            ->assertJsonPath('reference_number', 'REF-1')
            ->assertJsonPath('amount_in_shekels', '30.00')
            ->assertJsonPath('balance_after', '70.00');

        $this->assertDatabaseHas('subscription_transactions', ['subscription_id' => $subscription->id, 'mobile_operation_id' => $operationId, 'reference_number' => 'REF-1', 'recorded_by' => $collector->id]);
    }

    public function test_a_payment_names_the_confirmations_it_needs_with_their_codes(): void
    {
        $collector = $this->userWith(self::TAKES_PAYMENTS);
        $subscription = $this->owing($collector, '10.00');
        $transfer = ['collector_confirmed' => true, 'currency' => 'ILS', 'payment_method' => 'bank_transfer', 'bank_name' => 'بنك فلسطين', 'sender_name' => 'سامي'];
        $this->asApp($collector)->postJson("/api/v2/subscriptions/{$subscription->id}/payments", [...$transfer, 'operation_id' => $this->operationId(), 'amount' => '5', 'reference_number' => 'DUP-1'])->assertCreated();

        $this->postJson("/api/v2/subscriptions/{$subscription->id}/payments", [...$transfer, 'operation_id' => $this->operationId(), 'amount' => '5000', 'reference_number' => 'NEW-1'])
            ->assertUnprocessable()->assertJsonPath('code', 'overpayment_needs_confirmation')->assertJsonValidationErrors('confirm_overpayment');
        $this->postJson("/api/v2/subscriptions/{$subscription->id}/payments", [...$transfer, 'operation_id' => $this->operationId(), 'amount' => '5', 'reference_number' => 'DUP-1'])
            ->assertUnprocessable()->assertJsonPath('code', 'reference_duplicate')->assertJsonValidationErrors('reference_number');
        $this->postJson("/api/v2/subscriptions/{$subscription->id}/payments", [...$transfer, 'operation_id' => $this->operationId(), 'amount' => '5', 'reference_number' => 'DUP-1', 'confirm_duplicate_reference' => true])
            ->assertCreated();
    }

    public function test_a_payment_needs_the_permission_its_method_and_the_branch(): void
    {
        $cashOnly = $this->userWith([PermissionKey::RecordCollections, PermissionKey::RecordCashPayments]);
        $reader = $this->userWith([PermissionKey::RecordMeterReadings], ['branch_id' => $cashOnly->branch_id]);
        $subscription = $this->owing($cashOnly);
        $payment = ['collector_confirmed' => true, 'amount' => '5', 'currency' => 'ILS', 'payment_method' => 'cash'];

        $this->asApp($reader)->postJson("/api/v2/subscriptions/{$subscription->id}/payments", [...$payment, 'operation_id' => $this->operationId()])->assertForbidden();
        $this->asApp($cashOnly)->postJson('/api/v2/subscriptions/'.Subscription::factory()->create()->id.'/payments', [...$payment, 'operation_id' => $this->operationId()])->assertNotFound();
        $this->postJson("/api/v2/subscriptions/{$subscription->id}/payments", [...$payment, 'operation_id' => $this->operationId(), 'payment_method' => 'bank_transfer', 'bank_name' => 'بنك فلسطين', 'sender_name' => 'س', 'reference_number' => 'X'])
            ->assertUnprocessable()->assertJsonValidationErrors('payment_method');
        $this->postJson("/api/v2/subscriptions/{$subscription->id}/payments", ['operation_id' => $this->operationId()])
            ->assertUnprocessable()->assertJsonValidationErrors(['collector_confirmed', 'amount', 'currency', 'payment_method']);

        $this->assertSame(0, SubscriptionTransaction::query()->where('type', SubscriptionTransaction::TYPE_PAYMENT)->count());
    }

    #[TestWith(['charges', 'collections.charge', ['type' => 'penalty', 'amount' => '25', 'notes' => 'تأخير'], '25.00', '125.00'])]
    #[TestWith(['discounts', 'collections.discount', ['method' => 'shekel', 'value' => '25'], '-25.00', '75.00'])]
    #[TestWith(['clearings', 'collections.clearing', ['amount' => '25', 'notes' => 'صيانة'], '-25.00', '75.00'])]
    public function test_an_adjustment_is_recorded_once_with_its_own_permission(string $path, string $permission, array $data, string $amount, string $balance): void
    {
        $clerk = $this->userWith([PermissionKey::from($permission)]);
        $subscription = $this->owing($clerk);
        $payload = ['operation_id' => $this->operationId(), ...$data];
        $url = "/api/v2/subscriptions/{$subscription->id}/{$path}";

        $id = $this->asApp($clerk)->postJson($url, $payload)->assertCreated()->assertJsonPath('amount', $amount)->assertJsonPath('balance_after', $balance)->json('id');
        $this->postJson($url, $payload)->assertCreated()->assertHeader('Idempotent-Replayed', 'true')->assertJsonPath('id', $id);
        $this->postJson($url, [...$payload, 'notes' => 'غير ذلك'])->assertConflict();
        $this->postJson($url, ['operation_id' => $this->operationId()])->assertUnprocessable()->assertJsonPath('code', 'validation_failed');

        $collector = $this->userWith(self::TAKES_PAYMENTS, ['branch_id' => $clerk->branch_id]);
        $this->asApp($collector)->postJson($url, [...$payload, 'operation_id' => $this->operationId()])->assertForbidden();
        $this->asApp($clerk)->postJson('/api/v2/subscriptions/'.Subscription::factory()->create()->id."/{$path}", [...$payload, 'operation_id' => $this->operationId()])->assertNotFound();

        $this->assertSame(2, SubscriptionTransaction::query()->where('subscription_id', $subscription->id)->count());
    }

    public function test_a_split_transfer_is_recorded_once_and_needs_the_transfer_permission(): void
    {
        $collector = $this->userWith(self::TAKES_PAYMENTS);
        $first = $this->owing($collector);
        $second = $this->owing($collector);
        $payload = ['operation_id' => $this->operationId(), 'collector_confirmed' => true, 'total_amount' => '100', 'bank_name' => 'بنك فلسطين',
            'sender_name' => 'محمد', 'reference_number' => 'SPLIT-V2', 'parts' => [['subscription_id' => $first->id, 'amount' => '40'], ['subscription_id' => $second->id, 'amount' => '60']]];

        $id = $this->asApp($collector)->postJson('/api/v2/split-payments', $payload)->assertCreated()->assertJsonCount(2, 'parts')->assertJsonPath('total_amount', '100.00')->json('id');
        $this->postJson('/api/v2/split-payments', $payload)->assertCreated()->assertHeader('Idempotent-Replayed', 'true')->assertJsonPath('id', $id);
        $this->postJson('/api/v2/split-payments', [...$payload, 'total_amount' => '99'])->assertConflict();
        $this->postJson('/api/v2/split-payments', [...$payload, 'operation_id' => $this->operationId(), 'parts' => [['subscription_id' => $first->id, 'amount' => '100']]])
            ->assertUnprocessable()->assertJsonValidationErrors('parts');

        $cashOnly = $this->userWith([PermissionKey::RecordCollections, PermissionKey::RecordCashPayments], ['branch_id' => $collector->branch_id]);
        $this->asApp($cashOnly)->postJson('/api/v2/split-payments', [...$payload, 'operation_id' => $this->operationId()])->assertForbidden();

        $this->assertDatabaseCount('split_payments', 1);
    }

    public function test_validation_errors_name_the_field_in_arabic(): void
    {
        $collector = $this->userWith(self::TAKES_PAYMENTS);
        $payload = ['operation_id' => $this->operationId(), 'total_amount' => '100', 'bank_name' => 'بنك فلسطين', 'sender_name' => 'محمد', 'reference_number' => 'SPLIT-AR'];

        $errors = $this->asApp($collector)->postJson('/api/v2/split-payments', $payload)->assertUnprocessable()->json('errors');

        $this->assertStringContainsString('تأكيد المحصّل', $errors['collector_confirmed'][0]);
        $this->assertDoesNotMatchRegularExpression('/[a-z]/i', implode(' ', array_merge(...array_values($errors))));
    }

    public function test_the_reference_check_and_todays_payments(): void
    {
        $collector = $this->userWith(self::TAKES_PAYMENTS);
        $subscription = $this->owing($collector);
        $this->asApp($collector)->postJson("/api/v2/subscriptions/{$subscription->id}/payments", [
            'operation_id' => $this->operationId(), 'collector_confirmed' => true, 'amount' => '30', 'currency' => 'ILS',
            'payment_method' => 'bank_transfer', 'bank_name' => 'بنك فلسطين', 'sender_name' => 'سامي', 'reference_number' => 'REF-9',
        ])->assertCreated();

        $this->getJson('/api/v2/payments/reference-status?reference_number=REF-9')->assertOk()->assertJsonPath('available', false)->assertJsonStructure(['conflict' => ['voucher_number', 'subscription_name']]);
        $this->getJson('/api/v2/payments/reference-status?reference_number=REF-10')->assertOk()->assertJsonPath('available', true);
        $this->getJson('/api/v2/payments/reference-status')->assertUnprocessable()->assertJsonValidationErrors('reference_number');
        $this->getJson('/api/v2/collections/today')->assertOk()->assertJsonPath('total', '30.00')->assertJsonPath('bank_transfer_total', '30.00')->assertJsonCount(1, 'data');

        $reader = $this->userWith([PermissionKey::RecordMeterReadings]);
        $this->asApp($reader)->getJson('/api/v2/collections/today')->assertForbidden();
        $this->getJson('/api/v2/payments/reference-status?reference_number=REF-9')->assertForbidden();
    }
}
