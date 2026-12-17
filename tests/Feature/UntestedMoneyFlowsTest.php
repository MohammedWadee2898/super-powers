<?php

namespace Tests\Feature;

use App\Enums\ChargeType;
use App\Enums\DiscountMethod;
use App\Models\Branch;
use App\Models\CashBox;
use App\Models\Subscription;
use App\Models\SubscriptionTransaction;
use App\Models\User;
use App\Support\Closing\BranchClosingWorkflow;
use App\Support\Ledger\RecordCharge;
use App\Support\Ledger\RecordDiscount;
use App\Support\Ledger\RecordPayment;
use App\Support\Reports\DebtAging;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Flows the QA pass listed as untested: a collector's open box when they
 * move branch, and a discount and a payment settling charges of several
 * months, with the statement, the ledger and the aging in step.
 */
class UntestedMoneyFlowsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_collector_who_moves_branch_leaves_the_open_box_with_the_old_branch_and_opens_one_in_the_new(): void
    {
        $this->travelTo('2026-10-11 10:00:00');
        [$old, $new] = Branch::factory()->count(2)->create();
        $oldHead = User::factory()->branchAdmin()->for($old)->create();
        $newHead = User::factory()->branchAdmin()->for($new)->create();
        $collector = User::factory()->collector()->for($old)->create();
        app(BranchClosingWorkflow::class)->start($old->id, $oldHead);
        app(BranchClosingWorkflow::class)->start($new->id, $newHead);

        RecordPayment::handle(Subscription::factory()->for($old)->create(), $collector, ['amount' => '100', 'currency' => 'ILS', 'payment_method' => 'cash']);
        $oldBox = CashBox::query()->sole();
        $collector->update(['branch_id' => $new->id]);
        RecordPayment::handle(Subscription::factory()->for($new)->create(), $collector->fresh(), ['amount' => '40', 'currency' => 'ILS', 'payment_method' => 'cash']);

        $newBox = CashBox::query()->whereKeyNot($oldBox->id)->sole();
        $this->assertSame([$old->id, $new->id], [$oldBox->fresh()->branch_id, $newBox->branch_id]);
        $this->assertSame([$collector->id, $collector->id], [$oldBox->user_id, $newBox->user_id]);
        $this->assertSame(1, $oldBox->payments()->count());

        $receive = fn (User $head, Branch $branch, CashBox $box) => $this->actingAs($head)
            ->post(route('payments.cash-boxes.actions', ['action' => 'receive', 'record' => $box->id]), ['branch_id' => $branch->id]);
        $receive($newHead, $new, $oldBox)->assertNotFound();
        $receive($oldHead, $old, $oldBox)->assertSessionHasNoErrors();

        $this->assertSame('received', $oldBox->fresh()->status);
        $this->assertSame('100.00', $oldBox->fresh()->head_counts['ILS']);
        $this->assertSame('open', $newBox->fresh()->status);
    }

    public function test_a_discount_and_a_payment_settle_the_oldest_months_first_and_every_figure_agrees(): void
    {
        $branch = Branch::factory()->create();
        $head = User::factory()->branchAdmin()->for($branch)->create();
        $subscription = Subscription::factory()->for($branch)->create();
        foreach (['2026-07-01', '2026-08-01', '2026-09-01'] as $month) {
            $this->travelTo($month.' 09:00:00');
            RecordCharge::handle($subscription, $head, ChargeType::Penalty, '100', null);
        }
        $this->travelTo('2026-09-20 09:00:00');
        RecordDiscount::handle($subscription, $head, DiscountMethod::Shekel, '50', 'خصم');
        RecordPayment::handle($subscription, $head, ['amount' => '120', 'currency' => 'ILS', 'payment_method' => 'cash']);

        $this->assertSame('130.00', $subscription->balance());
        $this->assertSame('130.00', number_format((float) SubscriptionTransaction::query()->where('subscription_id', $subscription->id)->sum('amount'), 2, '.', ''));
        $this->actingAs($head)->get(route('subscriptions.statement', $subscription))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('summary.balance', '130.00'));

        $aged = (new DebtAging(CarbonImmutable::parse('2026-09-20', config('app.business_timezone'))))
            ->debtors(Subscription::query()->whereKey($subscription->id))->sole();
        $this->assertSame(13000, $aged['balance']);
        // July is settled; 30 of August and all of September remain.
        $this->assertSame(['current' => 10000, 'days_60' => 3000, 'days_90' => 0, 'older' => 0], $aged['buckets']);
        $this->assertSame('2026-08-01', $aged['oldestDate']);
    }
}
