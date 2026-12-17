<?php

/**
 * QA scale seeder (sandbox only). Run inside a company:
 *
 *   SEED_SUBS=10000 SEED_PAYS=10 SEED_CYCLES=12 php artisan tinker --execute \
 *     'tenancy()->initialize("big"); require "docs/qa/ops/seed.php";'
 *
 * Bulk-inserts fake Arabic-named subscribers (059xxxxxxx numbers that are not real), meter boxes, reading
 * cycles, readings, their invoice lines and payments (cash 70% / bank transfer 30%) straight into the
 * company's tables, with a consistent running balance per subscriber. Refuses to run on a company with data.
 */

use App\Models\Branch;
use App\Models\Tariff;
use App\Models\User;
use Illuminate\Support\Facades\DB;

$subs = (int) (getenv('SEED_SUBS') ?: 150);
$paysPer = (int) (getenv('SEED_PAYS') ?: 10);
$cycles = (int) (getenv('SEED_CYCLES') ?: 12);
$branchCount = (int) (getenv('SEED_BRANCHES') ?: 3);
$tag = (string) tenant('id');

if (DB::table('subscriptions')->exists()) {
    throw new RuntimeException('Company already has subscribers.');
}

$admin = User::query()->orderBy('id')->firstOrFail();
$now = now();
$stamp = $now->toDateTimeString();
$tariffId = Tariff::query()->value('id') ?? Tariff::factory()->residential()->create()->id;

$branchIds = [];
for ($b = 1; $b <= $branchCount; $b++) {
    $branchIds[] = Branch::factory()->create(['name' => "فرع {$b} - {$tag}", 'phone' => '0590000000'])->id;
}

$first = ['محمد', 'أحمد', 'محمود', 'خالد', 'يوسف', 'إبراهيم', 'عمر', 'سامي', 'ناصر', 'علي', 'حسن', 'ياسر'];
$last = ['العجل', 'الكفارنة', 'أبو زيد', 'النجار', 'الشوا', 'حمدان', 'البرغوثي', 'عيسى', 'سلامة', 'درويش', 'المصري', 'أبو شمالة'];

// Cycles: weekly, ending this week, one per branch.
$cycleRows = [];
for ($b = 0; $b < $branchCount; $b++) {
    for ($c = 0; $c < $cycles; $c++) {
        $start = $now->copy()->startOfDay()->subDays(7 * ($cycles - $c))->toDateString();
        $cycleRows[] = [
            'branch_id' => $branchIds[$b], 'week_start' => $start, 'week_end' => date('Y-m-d', strtotime($start.' +6 days')),
            'reading_date' => date('Y-m-d', strtotime($start.' +6 days')), 'created_by' => $admin->id,
            'closed_at' => $c < $cycles - 1 ? $stamp : null, 'closed_by' => $c < $cycles - 1 ? $admin->id : null,
            'created_at' => $stamp, 'updated_at' => $stamp,
        ];
    }
}
DB::table('reading_cycles')->insert($cycleRows);
$weeks = [];
for ($c = 0; $c < $cycles; $c++) {
    $start = $now->copy()->startOfDay()->subDays(7 * ($cycles - $c))->toDateString();
    $weeks[] = [$start, date('Y-m-d', strtotime($start.' +6 days'))];
}

$boxes = (int) ceil($subs / 5);
$boxRows = [];
for ($i = 1; $i <= $boxes; $i++) {
    $boxRows[] = ['name' => "علبة {$i}", 'box_number' => "B{$tag}-{$i}", 'branch_id' => $branchIds[$i % $branchCount], 'created_at' => $stamp, 'updated_at' => $stamp];
}
foreach (array_chunk($boxRows, 1000) as $chunk) {
    DB::table('meter_boxes')->insert($chunk);
}
$boxBase = (int) DB::table('meter_boxes')->min('id') - 1;

$voucher = 1;
$txCount = 0;
$readCount = 0;
$payCount = 0;
for ($offset = 0; $offset < $subs; $offset += 500) {
    $n = min(500, $subs - $offset);
    $profiles = $subscriptions = [];
    for ($k = 1; $k <= $n; $k++) {
        $i = $offset + $k;
        $name = $first[$i % 12].' '.$first[($i * 7) % 12].' '.$last[($i * 5) % 12];
        $nid = str_pad((string) (100000000 + $i), 9, '0', STR_PAD_LEFT);
        $profiles[] = ['subscriber_number' => $i, 'full_name' => $name, 'national_id' => $nid, 'phone' => '059'.str_pad((string) (1000000 + $i), 7, '0', STR_PAD_LEFT), 'address' => "حي {$last[$i % 12]} - شارع {$i}", 'created_at' => $stamp, 'updated_at' => $stamp];
    }
    DB::table('subscriber_profiles')->insert($profiles);
    $profileBase = (int) DB::table('subscriber_profiles')->where('subscriber_number', $offset + 1)->value('id') - 1;
    for ($k = 1; $k <= $n; $k++) {
        $i = $offset + $k;
        $p = $profiles[$k - 1];
        $subscriptions[] = [
            'account_number' => (string) (10000 + $i), 'subscriber_profile_id' => $profileBase + $k, 'full_name' => $p['full_name'], 'national_id' => $p['national_id'],
            'phone' => $p['phone'], 'address' => $p['address'], 'branch_id' => $branchIds[(int) ceil($i / 5) % $branchCount], 'meter_box_id' => $boxBase + (int) ceil($i / 5),
            'tariff_id' => $tariffId, 'minimum_charge' => '5.00', 'kilowatt_price' => '2.50', 'initial_reading' => 100, 'subscription_fee' => '50.00',
            'subscription_date' => '2026-01-01', 'activated_at' => $stamp, 'status' => 'active', 'accounting_type' => 'weekly', 'registered_by' => $admin->id,
            'created_at' => $stamp, 'updated_at' => $stamp,
        ];
    }
    DB::table('subscriptions')->insert($subscriptions);
    $subBase = (int) DB::table('subscriptions')->where('account_number', (string) (10000 + $offset + 1))->value('id') - 1;

    $readings = [];
    $txs = [];
    $metaForTx = [];
    for ($k = 1; $k <= $n; $k++) {
        $i = $offset + $k;
        $sid = $subBase + $k;
        $bid = $subscriptions[$k - 1]['branch_id'];
        $prev = 100;
        for ($c = 0; $c < $cycles; $c++) {
            $cons = 20 + (($i * 13 + $c * 7) % 90);
            $amount = number_format($cons * 2.5, 2, '.', '');
            $readings[] = [
                'subscription_id' => $sid, 'branch_id' => $bid, 'week_start' => $weeks[$c][0], 'week_end' => $weeks[$c][1], 'previous_reading' => $prev,
                'current_reading' => $prev + $cons, 'consumption' => $cons, 'unit_price' => '2.50', 'reading_fee' => '0.00', 'minimum_payment' => '5.00',
                'amount_due' => $amount, 'status' => 'approved', 'recorded_by' => $admin->id, 'approved_by' => $admin->id, 'approved_at' => $stamp,
                'created_at' => $weeks[$c][1].' 10:00:00', 'updated_at' => $stamp,
            ];
            $prev += $cons;
            $metaForTx[] = [$sid, $bid, $c, $amount, $i];
        }
    }
    foreach (array_chunk($readings, 1000) as $chunk) {
        DB::table('meter_readings')->insert($chunk);
    }
    $readCount += count($readings);
    $readingIds = DB::table('meter_readings')->whereBetween('subscription_id', [$subBase + 1, $subBase + $n])->orderBy('subscription_id')->orderBy('week_start')->pluck('id')->all();

    $balance = array_fill($subBase + 1, $n, 0.0);
    foreach ($metaForTx as $idx => [$sid, $bid, $c, $amount, $i]) {
        $balance[$sid] += (float) $amount;
        $at = $weeks[$c][1].' 10:00:01';
        $txs[] = ['subscription_id' => $sid, 'branch_id' => $bid, 'recorded_by' => $admin->id, 'meter_reading_id' => $readingIds[$idx], 'type' => 'meter_reading', 'status' => 'active',
            'source_key' => "meter-reading:{$readingIds[$idx]}", 'amount' => $amount, 'balance_after' => number_format($balance[$sid], 2, '.', ''), 'currency' => 'ILS',
            'currency_amount' => $amount, 'exchange_rate' => '1.0000', 'billed_consumption' => null, 'paid_on' => null, 'created_at' => $at, 'updated_at' => $at];
        // A payment after (roughly) every cycle but the last ones, settling the cycle's amount.
        if ($c < $paysPer && $c < $cycles) {
            $bank = ($i + $c) % 10 >= 7;
            $pay = number_format((float) $amount, 2, '.', '');
            $balance[$sid] -= (float) $pay;
            $paidAt = $weeks[$c][1].' 14:'.str_pad((string) ($i % 60), 2, '0', STR_PAD_LEFT).':00';
            $txs[] = ['subscription_id' => $sid, 'branch_id' => $bid, 'recorded_by' => $admin->id, 'type' => 'payment', 'status' => 'active', 'source_key' => "seed-pay:{$sid}:{$c}",
                'amount' => $pay, 'balance_after' => number_format($balance[$sid], 2, '.', ''), 'currency' => 'ILS', 'currency_amount' => $pay, 'exchange_rate' => '1.0000',
                'payment_method' => $bank ? 'bank_transfer' : 'cash', 'bank_name' => $bank ? 'بنك فلسطين' : null, 'sender_name' => $bank ? 'مرسل تجريبي' : null,
                'reference_number' => $bank ? 'REF'.$sid.'-'.$c : null, 'active_reference' => $bank ? 'REF'.$sid.'-'.$c : null, 'voucher_number' => $voucher++,
                'paid_on' => $weeks[$c][1], 'bank_received_on' => $bank ? $weeks[$c][1] : null, 'created_at' => $paidAt, 'updated_at' => $paidAt];
            $payCount++;
        }
    }
    $cols = array_keys(array_merge(...$txs));
    $txs = array_map(fn (array $row): array => array_merge(array_fill_keys($cols, null), $row), $txs);
    foreach (array_chunk($txs, 1000) as $chunk) {
        DB::table('subscription_transactions')->insert($chunk);
    }
    $txCount += count($txs);
    echo "seeded {$tag}: ".($offset + $n)."/{$subs} subs, {$readCount} readings, {$payCount} payments\n";
}
DB::statement('ANALYZE TABLE subscriptions, meter_readings, subscription_transactions, meter_boxes, subscriber_profiles');
echo "done {$tag}: subs={$subs} readings={$readCount} payments={$payCount} tx={$txCount}\n";
