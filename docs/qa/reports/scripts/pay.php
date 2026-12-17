<?php

/**
 * Payments phase of the QA seed (fake data): 2026-11-29 .. 2026-12-17 (Gaza).
 * Cash by three collectors, bank transfers, a USD payment, partial and over
 * payments, decimals, a payment at 00:30 and 01:30 (business-day boundary),
 * same-day and later cancellations, a refund, discounts, a clearing, and box
 * receiving by the branch managers. All through the web routes.
 */

use App\Models\Subscription;
use App\Models\SubscriptionTransaction;
use App\Models\User;
use App\Support\Closing\BranchClosingWorkflow;
use Illuminate\Support\Str;

$qa = require __DIR__.'/boot.php';
$log = fn (string $m) => fwrite(STDOUT, $m."\n");
$check = function ($response, string $what) use ($log) {
    $e = session('errors');
    $errors = is_object($e) ? $e->getBag('default')->all() : (array) $e;
    if ($response->status() >= 400 || $errors) {
        $log("FAIL {$what}: {$response->status()} ".json_encode($errors, JSON_UNESCAPED_UNICODE));
    }
    app('session')->forget('errors');

    return $response;
};
if (SubscriptionTransaction::query()->where('type', 'payment')->exists()) {
    exit("payments already seeded\n");
}
$u = fn (string $name) => User::query()->where('username', $name)->sole();
[$admin, $c1a, $c1b, $c2, $m1, $m2] = [$u('admin'), $u('qa_col1a'), $u('qa_col1b'), $u('qa_col2'), $u('qa_mgr1'), $u('qa_mgr2')];
$subs = Subscription::query()->orderBy('id')->get()->values();
$bank = \App\Models\Bank::query()->where('is_receiver', true)->value('name');
$pay = function (User $who, Subscription $sub, string $amount, array $extra = []) use ($qa, $check) {
    $data = ['amount' => $amount, 'currency' => 'ILS', 'payment_method' => 'cash', 'payment_token' => (string) Str::uuid(), 'confirm_overpayment' => true, 'confirm_duplicate_reference' => true, ...$extra];
    $check($qa->actingAs($who)->post($qa->url("/subscriptions/{$sub->id}/payments"), $data), "pay {$sub->id} {$amount}");

    return SubscriptionTransaction::query()->where('subscription_id', $sub->id)->where('type', 'payment')->latest('id')->first();
};
$transfer = fn (User $who, Subscription $sub, string $amount, string $ref) => $pay($who, $sub, $amount, [
    'payment_method' => 'bank_transfer', 'bank_name' => $bank, 'sender_name' => 'مرسل تجريبي', 'reference_number' => $ref,
]);
$act = function (User $who, SubscriptionTransaction $line, string $action, array $extra = []) use ($qa, $check) {
    $check($qa->actingAs($who)->post($qa->url("/subscriptions/{$line->subscription_id}/transactions/{$line->id}/actions"), ['action' => $action, 'correction_reason' => 'wrong_amount', 'correction_notes' => 'تصحيح تجريبي', ...$extra]), "{$action} {$line->id}");
};
$workflow = app(BranchClosingWorkflow::class);
$branchOf = fn (Subscription $s) => $s->branch_id;
$b1Subs = $subs->where('branch_id', $subs[0]->branch_id)->values();
$b2Subs = $subs->where('branch_id', '!=', $subs[0]->branch_id)->values();

$days = [];
for ($d = strtotime('2026-11-29'); $d <= strtotime('2026-12-17'); $d += 86400) {
    $days[] = date('Y-m-d', $d);
}
$n = 0;
foreach ($days as $di => $day) {
    $last = $day === '2026-12-17';
    // Collector 1a: 3 payments a day in branch 1, varied decimals.
    for ($k = 0; $k < 3; $k++) {
        at("{$day} ".sprintf('%02d', 9 + $k).':15');
        $sub = $b1Subs[($di * 3 + $k) % 30];
        $pay($c1a, $sub, number_format(10 + (($di * 7 + $k * 13) % 40) + 0.35 * ($k + 1), 2, '.', ''));
        $n++;
    }
    // Collector 1b: one payment every other day; collector 2 (branch 2): 2 a day.
    if ($di % 2 === 0) {
        at("{$day} 13:40");
        $pay($c1b, $b1Subs[($di * 5) % 30], '25.50');
        $n++;
    }
    for ($k = 0; $k < 2; $k++) {
        at("{$day} ".sprintf('%02d', 10 + $k * 4).':05');
        $pay($c2, $b2Subs[($di * 2 + $k) % 30], number_format(15 + ($di % 9) * 3.1 + $k, 2, '.', ''));
        $n++;
    }
    // A bank transfer every third day (recorded by the admin).
    if ($di % 3 === 0) {
        at("{$day} 12:00");
        $transfer($admin, $subs[($di * 4) % 60], '120.00', 'QA-REF-'.$di);
        $n++;
    }
    if (! $last) {
        foreach ([$subs[0]->branch_id, $b2Subs[0]->branch_id] as $branchId) {
            at("{$day} 23:59");
            $workflow->refresh($branchId);
        }
    }
}
$log("payments: {$n}");

/* Special cases on fixed days. */
at('2026-12-02 11:30');
$p = $pay($c1a, $b1Subs[4], '40.00');                         // cancelled the same day
at('2026-12-02 16:00');
$act($c1a, $p, 'cancel');
at('2026-12-03 10:00');
$p2 = $pay($c1a, $b1Subs[5], '33.33');                        // cancelled on a later day (by the admin)
at('2026-12-06 10:00');
$act($admin, $p2, 'cancel');
at('2026-12-04 09:30');
$over = $pay($c2, $b2Subs[10], '999.99');                     // overpayment
at('2026-12-08 10:10');
$usd = $pay($c1a, $b1Subs[6], '20.00', ['currency' => 'USD', 'exchange_rate' => '3.6543']); // foreign currency
at('2026-12-09 00:30');
$pay($c2, $b2Subs[11], '17.17');                              // just after Gaza midnight
at('2026-12-09 01:30');
$pay($c2, $b2Subs[12], '18.18');
at('2026-12-10 12:00');
$refunded = $transfer($admin, $b2Subs[13], '75.00', 'QA-REF-REFUND');
at('2026-12-11 12:00');
$act($admin, $refunded, 'refund', ['correction_reason' => null]);
at('2026-12-12 12:00');
$check($qa->actingAs($admin)->post($qa->url("/subscriptions/{$b1Subs[8]->id}/discounts"), ['method' => 'shekel', 'value' => '12.50', 'notes' => 'خصم تجريبي', 'operation_token' => (string) Str::uuid()]), 'discount');
$check($qa->actingAs($admin)->post($qa->url("/subscriptions/{$b2Subs[14]->id}/clearings"), ['amount' => '30.00', 'notes' => 'تسوية تجريبية', 'operation_token' => (string) Str::uuid()]), 'clearing');
at('2026-12-16 18:00');
$big = $pay($c1a, $b1Subs[9], '987654.32');                   // very large amount
at('2026-12-17 08:00');
foreach ([$subs[0]->branch_id, $b2Subs[0]->branch_id] as $branchId) {
    $workflow->refresh($branchId);
}
$log('lines: '.SubscriptionTransaction::query()->count().' boxes: '.\App\Models\CashBox::query()->count());
