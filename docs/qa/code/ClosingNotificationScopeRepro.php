<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashBoxPayment;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\BranchClosingNotification;
use App\Support\Closing\BranchClosingWorkflow;
use App\Support\Ledger\RecordClearing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * QA reproduction for docs/qa/code.md (not part of the suite): a Super Admin
 * viewing branch A rejects one of A's clearings; only A's closing managers
 * should be told, not branch B's head. Copy to tests/Feature/ and run it.
 */
class ClosingNotificationScopeRepro extends TestCase
{
    use RefreshDatabase;

    public function test_a_rejected_entry_is_not_announced_to_another_branchs_head(): void
    {
        $this->travelTo(now()->setDate(2026, 10, 11)->setTime(10, 0));
        $branchA = Branch::factory()->create();
        $branchB = Branch::factory()->create();
        $headA = User::factory()->branchAdmin()->for($branchA)->create();
        $headB = User::factory()->branchAdmin()->for($branchB)->create();
        $collector = User::factory()->collector()->for($branchA)->create();
        $owner = User::factory()->superAdmin()->create();
        app(BranchClosingWorkflow::class)->start($branchA->id, $headA);
        $clearing = RecordClearing::handle(Subscription::factory()->for($branchA)->create(), $collector, '100', 'صيانة مولد');
        $entry = CashBoxPayment::query()->where('subscription_transaction_id', $clearing->id)->sole();
        Notification::fake([BranchClosingNotification::class]);

        $this->actingAs($owner)->put(route('branch-view.update'), ['branch_id' => $branchA->id]);
        $this->post(route('payments.cash-boxes.actions', ['action' => 'electronic', 'record' => $entry->id]), ['branch_id' => $branchA->id, 'status' => 'rejected'])->assertSessionHasNoErrors();

        Notification::assertSentTo($headA, BranchClosingNotification::class);
        Notification::assertNotSentTo($headB, BranchClosingNotification::class);
    }
}
