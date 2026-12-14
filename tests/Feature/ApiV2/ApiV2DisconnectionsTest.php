<?php

namespace Tests\Feature\ApiV2;

use App\Enums\DisconnectionItemStatus;
use App\Enums\PermissionKey;
use App\Enums\SubscriptionStatus;
use App\Jobs\SendSubscriptionMessage;
use App\Models\DisconnectionList;
use App\Models\DisconnectionListItem;
use App\Models\MessageBatch;
use App\Models\Subscription;
use App\Models\SubscriptionTransaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Phase 5b disconnection screens: reading a list, warning its subscribers
 * and confirming disconnections in the field.
 */
class ApiV2DisconnectionsTest extends TestCase
{
    use CallsApiV2;
    use RefreshDatabase;

    private function listFor(User $user): DisconnectionList
    {
        return DisconnectionList::factory()->create(['branch_id' => $user->branch_id, 'created_by' => $user->id, 'title' => 'قائمة أكتوبر']);
    }

    private function item(DisconnectionList $list): DisconnectionListItem
    {
        $subscription = Subscription::factory()->create(['branch_id' => $list->branch_id, 'circuit_breaker_id' => null, 'phone' => '0599123456']);

        return DisconnectionListItem::factory()->create(['disconnection_list_id' => $list->id, 'subscription_id' => $subscription->id]);
    }

    public function test_the_lists_and_a_lists_items_show_what_the_user_may_do(): void
    {
        $viewer = $this->userWith([PermissionKey::ViewDisconnections, PermissionKey::WarnDisconnections]);
        $list = $this->listFor($viewer);
        $item = $this->item($list);
        $this->listFor($this->userWith([]));

        $this->asApp($viewer)->getJson('/api/v2/disconnection-lists')->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $list->id)->assertJsonPath('data.0.items_count', 1)
            ->assertJsonPath('summary.open_lists', 1);
        $this->getJson("/api/v2/disconnection-lists/{$list->id}")->assertOk()
            ->assertJsonPath('list.title', 'قائمة أكتوبر')->assertJsonPath('abilities', ['warn' => true, 'execute' => false, 'change_fee' => false])
            ->assertJsonPath('data.0.id', $item->id)->assertJsonPath('data.0.phone', '0599123456')->assertJsonPath('data.0.status', 'scheduled')
            ->assertJsonPath('summary.scheduled', 1);
        $this->getJson("/api/v2/disconnection-lists/{$list->id}?status=removed")->assertOk()->assertJsonPath('meta.total', 0);
        $this->postJson("/api/v2/disconnection-lists/{$list->id}/items/preview", ['ids' => [$item->id]])->assertOk()
            ->assertJsonPath('too_many', false)->assertJsonPath('items.0.fee', DisconnectionListItem::usualFee());
    }

    public function test_previewing_all_keeps_to_the_lists_filters(): void
    {
        $warner = $this->userWith([PermissionKey::ViewDisconnections, PermissionKey::WarnDisconnections]);
        $list = $this->listFor($warner);
        $today = $this->item($list);
        $today->update(['scheduled_for' => now(config('app.business_timezone'))->toDateString()]);
        $later = $this->item($list);
        $removed = $this->item($list);
        $removed->update(['status' => DisconnectionItemStatus::Removed]);
        $url = "/api/v2/disconnection-lists/{$list->id}";

        $shown = $this->asApp($warner)->getJson("{$url}?timing=today")->assertOk()->json('data.*.id');
        $this->assertSame([$today->id], $shown);
        $this->postJson("{$url}/items/preview", ['all' => true, 'timing' => 'today'])->assertOk()->assertJsonPath('items.*.id', $shown);
        $this->postJson("{$url}/items/preview", ['all' => true, 'status' => 'removed'])->assertOk()->assertJsonPath('items.*.id', [$removed->id]);
        $this->postJson("{$url}/items/preview", ['all' => true])->assertOk()->assertJsonCount(3, 'items');
        $this->postJson("{$url}/items/preview", ['all' => true, 'timing' => 'someday'])->assertUnprocessable()->assertJsonValidationErrors('timing');
        $this->assertNotNull($later->id);
    }

    public function test_lists_need_a_disconnection_permission_and_the_branch(): void
    {
        $viewer = $this->userWith([PermissionKey::ViewDisconnections]);
        $foreign = $this->listFor($this->userWith([]));

        $this->asApp($viewer)->getJson("/api/v2/disconnection-lists/{$foreign->id}")->assertForbidden();
        $this->postJson("/api/v2/disconnection-lists/{$foreign->id}/items/preview", ['all' => true])->assertForbidden();
        $this->asApp($this->userWith([PermissionKey::RecordCollections]))->getJson('/api/v2/disconnection-lists')->assertForbidden();
    }

    public function test_a_warning_is_sent_once_per_operation(): void
    {
        Queue::fake([SendSubscriptionMessage::class]);
        config(['services.sms.driver' => 'http']);
        $warner = $this->userWith([PermissionKey::ViewDisconnections, PermissionKey::WarnDisconnections]);
        $list = $this->listFor($warner);
        $item = $this->item($list);
        $payload = ['operation_id' => $this->operationId(), 'ids' => [$item->id], 'channel' => 'sms', 'body' => 'سيتم القطع في {موعد_القطع}'];
        $url = "/api/v2/disconnection-lists/{$list->id}/items/warn";

        $batch = $this->asApp($warner)->postJson($url, $payload)->assertOk()->assertJsonPath('succeeded', 1)->assertJsonPath('channel', 'sms')->json('batch_id');
        $this->postJson($url, $payload)->assertOk()->assertHeader('Idempotent-Replayed', 'true')->assertJsonPath('batch_id', $batch);
        $this->postJson($url, [...$payload, 'body' => 'نص آخر'])->assertConflict()->assertJsonPath('code', 'operation_conflict');
        $this->postJson($url, ['operation_id' => $this->operationId(), 'ids' => [$item->id], 'channel' => 'sms'])->assertUnprocessable()
            ->assertJsonPath('errors.body.0', 'اكتب نص الإنذار.');

        $this->assertSame(1, MessageBatch::query()->count());
        $this->assertSame(1, $item->refresh()->warnings_count);
        Queue::assertPushedOnce(SendSubscriptionMessage::class);
        $this->asApp($this->userWith([PermissionKey::ViewDisconnections], ['branch_id' => $warner->branch_id]))
            ->postJson($url, [...$payload, 'operation_id' => $this->operationId()])->assertForbidden();
    }

    public function test_a_disconnection_is_confirmed_once_with_the_usual_fee_without_the_fee_permission(): void
    {
        $executor = $this->userWith([PermissionKey::ViewDisconnections, PermissionKey::ExecuteDisconnections]);
        $list = $this->listFor($executor);
        $item = $this->item($list);
        $payload = ['operation_id' => $this->operationId(), 'ids' => [$item->id], 'fees' => [$item->id => '0'], 'confirmed' => true];
        $url = "/api/v2/disconnection-lists/{$list->id}/items/confirm";

        $this->asApp($executor)->postJson($url, ['operation_id' => $this->operationId(), 'ids' => [$item->id], 'fees' => [$item->id => '0']])->assertUnprocessable()
            ->assertJsonPath('errors.confirmed.0', 'أكّد أن القطع نُفّذ فعلًا للمشتركين المحددين.');
        $this->postJson($url, $payload)->assertOk()->assertJsonPath('succeeded', 1)->assertJsonPath('fees_total', DisconnectionListItem::usualFee());
        $this->postJson($url, $payload)->assertOk()->assertHeader('Idempotent-Replayed', 'true');
        $this->postJson($url, [...$payload, 'operation_id' => $this->operationId()])->assertUnprocessable()
            ->assertJsonPath('failed.0.reason', __(DisconnectionListItem::OUTCOMES['already_disconnected']));

        $this->assertSame(DisconnectionItemStatus::Disconnected, $item->refresh()->status);
        $this->assertSame(SubscriptionStatus::Disconnected, $item->subscription->refresh()->status);
        $this->assertSame(1, SubscriptionTransaction::query()->where('type', 'disconnection_fee')->count());
    }

    public function test_confirming_needs_the_execute_permission_and_the_branch(): void
    {
        $viewer = $this->userWith([PermissionKey::ViewDisconnections]);
        $list = $this->listFor($viewer);
        $item = $this->item($list);
        $foreignExecutor = $this->userWith([PermissionKey::ExecuteDisconnections]);
        $payload = fn (): array => ['operation_id' => $this->operationId(), 'ids' => [$item->id], 'fees' => [$item->id => '0'], 'confirmed' => true];

        $this->asApp($viewer)->postJson("/api/v2/disconnection-lists/{$list->id}/items/confirm", $payload())->assertForbidden();
        $this->asApp($foreignExecutor)->postJson("/api/v2/disconnection-lists/{$list->id}/items/confirm", $payload())->assertForbidden();
        // A list of the executor's own branch does not reach another branch's item either.
        $own = $this->listFor($foreignExecutor);
        $this->postJson("/api/v2/disconnection-lists/{$own->id}/items/confirm", $payload())->assertUnprocessable();
        $this->assertSame(DisconnectionItemStatus::Scheduled, $item->refresh()->status);
    }
}
