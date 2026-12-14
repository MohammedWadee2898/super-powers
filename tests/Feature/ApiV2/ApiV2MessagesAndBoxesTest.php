<?php

namespace Tests\Feature\ApiV2;

use App\Enums\PermissionKey;
use App\Jobs\SendSubscriptionMessage;
use App\Models\CashBox;
use App\Models\CollectorDebt;
use App\Models\Subscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Messages to subscribers, the collector's own cash boxes and the
 * diagnostics upload.
 */
class ApiV2MessagesAndBoxesTest extends TestCase
{
    use CallsApiV2;
    use RefreshDatabase;

    public function test_a_message_is_queued_once_and_its_history_lists_it(): void
    {
        Queue::fake([SendSubscriptionMessage::class]);
        config(['services.sms.driver' => 'http']);
        $sender = $this->userWith([PermissionKey::SendMessages, PermissionKey::ViewMessages]);
        $subscription = Subscription::factory()->create(['branch_id' => $sender->branch_id, 'full_name' => 'أحمد', 'subscription_phone' => '0599000222']);
        $payload = ['operation_id' => $this->operationId(), 'body' => 'مرحباً {الاسم}'];
        $url = "/api/v2/subscriptions/{$subscription->id}/messages";

        $id = $this->asApp($sender)->postJson($url, $payload)->assertCreated()->assertJsonPath('status', 'pending')->assertJsonPath('phone', '0599000222')->json('id');
        $this->postJson($url, $payload)->assertCreated()->assertHeader('Idempotent-Replayed', 'true')->assertJsonPath('id', $id);
        $this->postJson($url, [...$payload, 'body' => 'نص آخر'])->assertConflict()->assertJsonPath('code', 'operation_conflict');
        $this->postJson($url, ['operation_id' => $this->operationId()])->assertUnprocessable()->assertJsonPath('errors.body.0', 'اكتب نص الرسالة أولاً.');

        $this->getJson($url)->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.body', 'مرحباً أحمد')->assertJsonPath('data.0.kind', 'custom')->assertJsonPath('data.0.created_by', $sender->name)
            ->assertJsonStructure(['data' => [['kind_label', 'channel_label', 'status_label', 'created_at', 'sent_at', 'error']]]);
        $this->getJson('/api/v2/messages/subscribers?search=أحمد')->assertOk()->assertJsonPath('data.0.id', $subscription->id)
            ->assertJsonPath('messaging', ['can_send' => true, 'can_view_history' => true, 'sms_available' => true])->assertJsonPath('meta.total', 1);
        Queue::assertPushedOnce(SendSubscriptionMessage::class);
    }

    public function test_messages_need_their_permissions_the_branch_and_the_sms_service(): void
    {
        Queue::fake([SendSubscriptionMessage::class]);
        $viewer = $this->userWith([PermissionKey::ViewMessages]);
        $sender = $this->userWith([PermissionKey::SendMessages], ['branch_id' => $viewer->branch_id]);
        $own = Subscription::factory()->create(['branch_id' => $viewer->branch_id, 'subscription_phone' => '0599000222']);
        $foreign = Subscription::factory()->create();
        $collector = $this->userWith([PermissionKey::RecordCollections]);

        $this->asApp($viewer)->postJson("/api/v2/subscriptions/{$own->id}/messages", ['operation_id' => $this->operationId(), 'body' => 'مرحباً'])->assertForbidden();
        $this->getJson("/api/v2/subscriptions/{$foreign->id}/messages")->assertNotFound();
        $this->asApp($collector)->getJson('/api/v2/messages/subscribers')->assertForbidden();
        $this->asApp($sender)->postJson("/api/v2/subscriptions/{$foreign->id}/messages", ['operation_id' => $this->operationId(), 'body' => 'مرحباً'])->assertNotFound();
        $this->postJson("/api/v2/subscriptions/{$own->id}/messages", ['operation_id' => $this->operationId(), 'body' => 'مرحباً'])
            ->assertUnprocessable()->assertJsonValidationErrors('sms');

        Queue::assertNothingPushed();
    }

    public function test_my_cash_boxes_show_display_fields_only(): void
    {
        $collector = $this->userWith([PermissionKey::RecordCollections, PermissionKey::RecordCashPayments]);
        $box = CashBox::factory()->create(['branch_id' => $collector->branch_id, 'user_id' => $collector->id]);
        CashBox::factory()->create(['branch_id' => $collector->branch_id]);
        CollectorDebt::factory()->create(['user_id' => $collector->id, 'branch_id' => $collector->branch_id, 'cash_box_id' => $box->id, 'amount' => '10.00', 'remaining' => '4.00']);

        $response = $this->asApp($collector)->getJson('/api/v2/cash-boxes/mine')->assertOk()
            ->assertJsonCount(1, 'boxes')->assertJsonPath('boxes.0.id', $box->id)->assertJsonPath('boxes.0.can_confirm', false)
            ->assertJsonPath('debts.0.remaining', '4.00')
            ->assertJsonStructure(['started', 'boxes' => [['id', 'number', 'type', 'status', 'stage', 'opened_at', 'closed_at', 'totals', 'payments']], 'notes']);

        $this->assertArrayNotHasKey('open_key', $response->json('boxes.0'));
        $this->assertArrayNotHasKey('head_counts', $response->json('boxes.0'));
        $this->asApp($this->userWith([PermissionKey::RecordMeterReadings]))->getJson('/api/v2/cash-boxes/mine')->assertForbidden();
    }

    public function test_the_app_sends_its_error_log(): void
    {
        Log::spy();
        $user = $this->userWith([PermissionKey::RecordCollections]);

        $this->asApp($user)->postJson('/api/v2/diagnostics', ['log' => 'TypeError at payment_form'])->assertAccepted();
        $this->postJson('/api/v2/diagnostics', [])->assertUnprocessable()->assertJsonPath('code', 'validation_failed');

        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => $context['user_id'] === $user->id && $context['log'] === 'TypeError at payment_form');
    }
}
