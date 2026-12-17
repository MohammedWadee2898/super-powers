<?php

/** Follow-up of pay.php on 2026-12-17 (Gaza, before the real clock): payment deletions (refunds), a USD payment, a reading-bill cancellation. */

use App\Models\Subscription;
use App\Models\SubscriptionTransaction;
use App\Models\User;
use Illuminate\Support\Str;

$qa = require __DIR__.'/boot.php';
$check = function ($response, string $what) {
    $e = session('errors');
    $errors = is_object($e) ? $e->getBag('default')->all() : (array) $e;
    if ($response->status() >= 400 || $errors) {
        echo "FAIL {$what}: {$response->status()} ".json_encode($errors, JSON_UNESCAPED_UNICODE)."\n";
    }
    app('session')->forget('errors');
};
$u = fn (string $name) => User::query()->where('username', $name)->sole();
[$admin, $c1a] = [$u('admin'), $u('qa_col1a')];
$subs = Subscription::query()->orderBy('id')->get()->values();
$pay = function (User $who, Subscription $sub, string $amount, array $extra = []) use ($qa, $check) {
    $check($qa->actingAs($who)->post($qa->url("/subscriptions/{$sub->id}/payments"), ['amount' => $amount, 'currency' => 'ILS', 'payment_method' => 'cash', 'payment_token' => (string) Str::uuid(), 'confirm_overpayment' => true, ...$extra]), "pay {$sub->id}");

    return SubscriptionTransaction::query()->where('subscription_id', $sub->id)->where('type', 'payment')->latest('id')->first();
};
$act = function (User $who, SubscriptionTransaction $line, string $action, array $extra = []) use ($qa, $check) {
    $check($qa->actingAs($who)->post($qa->url("/subscriptions/{$line->subscription_id}/transactions/{$line->id}/actions"), ['action' => $action, 'correction_notes' => 'تصحيح تجريبي', ...$extra]), "{$action} {$line->id}");
};
at('2026-12-17 13:00');
$same = $pay($c1a, $subs[4], '40.00');
at('2026-12-17 13:10');
$act($admin, $same, 'delete');                                   // deleted (refunded) the same day
$earlier = SubscriptionTransaction::query()->where('type', 'payment')->whereBetween('created_at', ['2026-12-14 06:00:00', '2026-12-14 09:00:00'])->orderBy('id')->first();
at('2026-12-17 13:20');
$act($admin, $earlier, 'delete');                                // a 2026-12-14 payment deleted on 2026-12-17
at('2026-12-17 13:30');
$pay($c1a, $subs[6], '20.00', ['currency' => 'USD', 'exchange_rate' => '3.6543']);
$bill = SubscriptionTransaction::query()->where('type', 'meter_reading')->where('subscription_id', $subs[20]->id)->latest('id')->first();
at('2026-12-17 13:40');
$act($admin, $bill, 'cancel', ['correction_reason' => 'wrong_reading']);   // a reading bill cancelled
echo 'same-day deleted payment: '.$same->id.' earlier deleted: '.$earlier->id.' bill cancelled: '.$bill->id."\n";
