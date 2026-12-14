<?php

namespace Tests\Feature\ApiV2;

use App\Enums\PermissionKey;
use App\Models\AuditNote;
use App\Models\Bank;
use App\Models\BankTransferAudit;
use App\Models\CashBox;
use App\Models\CashBoxAudit;
use App\Models\Closing;
use App\Models\Subscription;
use App\Models\SubscriptionTransaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 5b cash box screens: the branch's boxes and its actions, the
 * collector's confirmation, reply and summary, and the auditor's approvals.
 */
class ApiV2CashBoxAdminTest extends TestCase
{
    use CallsApiV2;
    use RefreshDatabase;

    private User $head;

    private User $collector;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 10, 11)->setTime(10, 0));
        $this->head = $this->userWith([PermissionKey::ManageBranchClosings, PermissionKey::CloseCashBoxes]);
        $this->collector = $this->userWith([PermissionKey::RecordCollections, PermissionKey::RecordCashPayments, PermissionKey::RecordTransferPayments], ['branch_id' => $this->head->branch_id]);
        $this->asApp($this->head)->postJson("/api/v2/branches/{$this->head->branch_id}/cash-boxes/actions/start", ['operation_id' => $this->operationId()])->assertOk();
    }

    private function pay(string $method = 'cash', string $amount = '100'): SubscriptionTransaction
    {
        $subscription = Subscription::factory()->create(['branch_id' => $this->head->branch_id]);
        SubscriptionTransaction::factory()->for($subscription)->create(['amount' => '500.00']);
        $id = $this->asApp($this->collector)->postJson("/api/v2/subscriptions/{$subscription->id}/payments", [
            'operation_id' => $this->operationId(), 'collector_confirmed' => true, 'amount' => $amount, 'currency' => 'ILS', 'payment_method' => $method,
            ...($method === 'cash' ? [] : ['bank_name' => Bank::receiverNames()[0], 'sender_name' => 'سامي', 'reference_number' => 'R-'.$amount]),
        ])->assertCreated()->json('id');

        return SubscriptionTransaction::query()->with('boxEntry.box')->findOrFail($id);
    }

    private function auditor(): User
    {
        return $this->userWith([PermissionKey::AuditClosings, PermissionKey::ViewSubscriptions]);
    }

    public function test_the_branch_receives_a_box_once_and_lists_it_closed(): void
    {
        $box = $this->pay()->boxEntry->box;
        $url = "/api/v2/branches/{$this->head->branch_id}/cash-boxes";
        $payload = ['operation_id' => $this->operationId(), 'record' => $box->id];

        $this->asApp($this->head)->getJson("{$url}?place=open")->assertOk()
            ->assertJsonPath('started', true)->assertJsonPath('place', 'open')->assertJsonPath('access.receive', true)
            ->assertJsonPath('boxes.0.id', $box->id)->assertJsonPath('boxes.0.can_receive', true)->assertJsonPath('boxes.0.totals.ILS', '100.00')
            ->assertJsonPath('boxes.0.payments.0.amount', '100.00');
        $this->postJson("{$url}/actions/receive", $payload)->assertOk()->assertJsonPath('status', 'saved');
        $this->postJson("{$url}/actions/receive", $payload)->assertOk()->assertHeader('Idempotent-Replayed', 'true');
        $this->postJson("{$url}/actions/receive", [...$payload, 'record' => $box->id + 1])->assertConflict();
        $this->postJson("{$url}/actions/receive", ['operation_id' => $this->operationId()])->assertUnprocessable()->assertJsonValidationErrors('record');
        $this->postJson("{$url}/actions/confirm", ['operation_id' => $this->operationId(), 'record' => $box->id])->assertNotFound();

        $this->assertSame('received', $box->refresh()->status);
        $this->getJson($url)->assertOk()->assertJsonPath('place', 'closed')->assertJsonPath('boxes.0.id', $box->id)->assertJsonPath('boxes.0.status', 'received');
    }

    public function test_branch_boxes_need_closing_access_and_the_users_branch(): void
    {
        $box = $this->pay()->boxEntry->box;
        $outsider = $this->userWith([PermissionKey::CloseCashBoxes]);

        $this->asApp($this->collector)->getJson("/api/v2/branches/{$this->head->branch_id}/cash-boxes")->assertForbidden();
        $this->postJson("/api/v2/branches/{$this->head->branch_id}/cash-boxes/actions/receive", ['operation_id' => $this->operationId(), 'record' => $box->id])->assertForbidden();
        $this->asApp($outsider)->getJson("/api/v2/branches/{$this->head->branch_id}/cash-boxes")->assertNotFound();
        $this->postJson("/api/v2/branches/{$this->head->branch_id}/cash-boxes/actions/receive", ['operation_id' => $this->operationId(), 'record' => $box->id])->assertNotFound();
        // The outsider's own branch does not hold the box either.
        $this->postJson("/api/v2/branches/{$outsider->branch_id}/cash-boxes/actions/receive", ['operation_id' => $this->operationId(), 'record' => $box->id])->assertNotFound();
        $this->assertSame('open', $box->refresh()->status);
    }

    public function test_the_collector_confirms_only_their_own_received_box(): void
    {
        $box = $this->pay()->boxEntry->box;
        $this->asApp($this->head)->postJson("/api/v2/branches/{$this->head->branch_id}/cash-boxes/actions/receive", ['operation_id' => $this->operationId(), 'record' => $box->id])->assertOk();
        // A branch that asks its collectors to confirm the handover leaves it open to them.
        $box->refresh()->update(['confirmed_at' => null]);
        $payload = ['operation_id' => $this->operationId()];

        $this->asApp($this->head)->postJson("/api/v2/cash-boxes/{$box->id}/confirm", $payload)->assertForbidden();
        $this->asApp($this->userWith([PermissionKey::RecordCollections], ['branch_id' => $this->head->branch_id]))
            ->postJson("/api/v2/cash-boxes/{$box->id}/confirm", ['operation_id' => $this->operationId()])->assertNotFound();
        $this->asApp($this->collector)->postJson("/api/v2/cash-boxes/{$box->id}/confirm", $payload)->assertOk();
        $this->postJson("/api/v2/cash-boxes/{$box->id}/confirm", $payload)->assertOk()->assertHeader('Idempotent-Replayed', 'true');

        $this->assertNotNull($box->refresh()->confirmed_at);
    }

    public function test_the_collector_replies_to_a_note_waiting_on_them(): void
    {
        $box = $this->pay()->boxEntry->box;
        $note = AuditNote::factory()->create(['closing_id' => Closing::factory()->submitted()->create(['branch_id' => $this->head->branch_id])->id, 'cash_box_id' => $box->id, 'assigned_to' => $this->collector->id, 'status' => 'with_collector']);
        $payload = ['operation_id' => $this->operationId(), 'body' => 'سلّمت المبلغ كاملاً'];

        $this->asApp($this->head)->postJson("/api/v2/audit-notes/{$note->id}/reply", [...$payload, 'operation_id' => $this->operationId()])->assertForbidden();
        $this->asApp($this->collector)->postJson("/api/v2/audit-notes/{$note->id}/reply", ['operation_id' => $this->operationId()])->assertUnprocessable()->assertJsonValidationErrors('body');
        $this->postJson("/api/v2/audit-notes/{$note->id}/reply", $payload)->assertOk();
        $this->postJson("/api/v2/audit-notes/{$note->id}/reply", $payload)->assertOk()->assertHeader('Idempotent-Replayed', 'true');
        $this->postJson("/api/v2/audit-notes/{$note->id}/reply", [...$payload, 'operation_id' => $this->operationId()])->assertNotFound();

        $this->assertSame('collector_replied', $note->refresh()->status);
        $this->assertSame(1, $note->replies()->count());
    }

    public function test_the_collectors_summary_counts_today(): void
    {
        $payment = $this->pay('cash', '40');
        $this->pay('bank_transfer', '60');

        $this->asApp($this->collector)->getJson('/api/v2/collections/summary')->assertOk()
            ->assertJsonPath('today.count', 2)->assertJsonPath('today.total', '100.00')->assertJsonPath('today.cash', '40.00')->assertJsonPath('today.transfers', '60.00')
            ->assertJsonPath('today.payments.1.id', $payment->id)->assertJsonPath('today.payments.1.subscription_id', $payment->subscription_id)
            ->assertJsonPath('started', true)->assertJsonCount(7, 'recent_days')->assertJsonCount(2, 'current_boxes');
        $this->asApp($this->userWith([PermissionKey::RecordMeterReadings]))->getJson('/api/v2/collections/summary')->assertForbidden();
    }

    public function test_the_auditor_reviews_a_transfer_and_approves_its_box_once(): void
    {
        $entry = $this->pay('bank_transfer')->boxEntry;
        $this->asApp($this->head)->postJson("/api/v2/branches/{$this->head->branch_id}/cash-boxes/actions/receive", ['operation_id' => $this->operationId(), 'record' => $entry->box->id])->assertOk();
        $auditor = $this->auditor();
        $review = ['operation_id' => $this->operationId(), 'bank_amount' => '80', 'reason' => 'وصل أقل'];

        $this->asApp($auditor)->getJson("/api/v2/cash-box-entries/{$entry->id}/bank-audit")->assertOk()
            ->assertJsonPath('recorded_amount', '100.00')->assertJsonPath('bank_amount', null)->assertJsonPath('split', null)->assertJsonPath('can_save', true);
        $this->postJson("/api/v2/cash-box-entries/{$entry->id}/bank-audit", $review)->assertOk()->assertJsonPath('difference', '20.00')->assertJsonPath('posted', false);
        $this->postJson("/api/v2/cash-box-entries/{$entry->id}/bank-audit", $review)->assertOk()->assertHeader('Idempotent-Replayed', 'true');
        $this->postJson("/api/v2/cash-box-entries/{$entry->id}/bank-audit", ['operation_id' => $this->operationId(), 'bank_amount' => 'x'])->assertUnprocessable()->assertJsonValidationErrors('bank_amount');
        $this->postJson("/api/v2/cash-boxes/{$entry->box->id}/audit", ['operation_id' => $this->operationId()])->assertUnprocessable()->assertJsonValidationErrors('confirmed');
        $approve = ['operation_id' => $this->operationId(), 'confirmed' => true];
        $this->postJson("/api/v2/cash-boxes/{$entry->box->id}/audit", $approve)->assertOk();
        $this->postJson("/api/v2/cash-boxes/{$entry->box->id}/audit", $approve)->assertOk()->assertHeader('Idempotent-Replayed', 'true');

        $this->assertSame(1, CashBoxAudit::query()->count());
        $this->assertNotNull(BankTransferAudit::query()->sole()->posted_at);
    }

    public function test_the_auditor_approves_a_whole_period_from_its_snapshot(): void
    {
        $entry = $this->pay('bank_transfer')->boxEntry;
        $this->asApp($this->head)->postJson("/api/v2/branches/{$this->head->branch_id}/cash-boxes/actions/receive", ['operation_id' => $this->operationId(), 'record' => $entry->box->id])->assertOk();
        $auditor = $this->auditor();

        $preview = $this->asApp($auditor)->getJson("/api/v2/branches/{$this->head->branch_id}/cash-boxes")->assertOk()
            ->assertJsonPath('access.approve_period', true)->assertJsonPath('period_audit.box_ids', [$entry->box->id])->json();
        $payload = ['operation_id' => $this->operationId(), 'branch_id' => $this->head->branch_id, 'week' => $preview['week'], 'box_ids' => $preview['period_audit']['box_ids'], 'snapshot' => $preview['period_audit']['snapshot'], 'confirmed' => true];
        $this->postJson('/api/v2/period-audits', [...$payload, 'operation_id' => $this->operationId(), 'snapshot' => str_repeat('0', 64)])->assertUnprocessable();
        $this->postJson('/api/v2/period-audits', $payload)->assertOk();

        $this->assertSame(1, CashBoxAudit::query()->where('cash_box_id', $entry->box->id)->count());
    }

    public function test_audits_need_the_auditor_and_their_branches(): void
    {
        $entry = $this->pay('bank_transfer')->boxEntry;
        $this->asApp($this->head)->postJson("/api/v2/branches/{$this->head->branch_id}/cash-boxes/actions/receive", ['operation_id' => $this->operationId(), 'record' => $entry->box->id])->assertOk();
        $elsewhere = $this->auditor();
        $elsewhere->audit_settings = ['scope' => 'selected', 'branch_ids' => [$elsewhere->branch_id], 'actions' => ['review_transfers', 'approve_boxes', 'approve_periods']];
        $elsewhere->save();

        $this->getJson("/api/v2/cash-box-entries/{$entry->id}/bank-audit")->assertForbidden();
        $this->postJson("/api/v2/cash-boxes/{$entry->box->id}/audit", ['operation_id' => $this->operationId(), 'confirmed' => true])->assertForbidden();
        $this->asApp($elsewhere)->getJson("/api/v2/cash-box-entries/{$entry->id}/bank-audit")->assertNotFound();
        $this->postJson("/api/v2/cash-boxes/{$entry->box->id}/audit", ['operation_id' => $this->operationId(), 'confirmed' => true])->assertNotFound();
        $this->assertSame(0, CashBoxAudit::query()->count());
        $this->assertInstanceOf(CashBox::class, $entry->box);
    }
}
