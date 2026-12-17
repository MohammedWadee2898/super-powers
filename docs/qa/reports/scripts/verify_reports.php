<?php

/**
 * Independent recomputation of the reports page (/reports) figures with
 * plain SQL (PDO, no app code), compared with what the page returns.
 * Usage: php docs/qa/reports/scripts/verify_reports.php <branch|all> <from> <to>
 * Rules recomputed (as documented on the page): business day = Asia/Gaza
 * calendar day (cut-off 00:00); a line is a correction when it reverses
 * another or was cancelled before its own day ended; collections = standing
 * payments; closing = opening + every line in the period.
 */
$qa = require __DIR__.'/boot.php';
[$branchArg, $from, $to] = [$argv[1] ?? 'all', $argv[2] ?? date('Y-m-d'), $argv[3] ?? date('Y-m-d')];
$admin = App\Models\User::query()->where('username', 'admin')->sole();
$shown = $qa->page("/reports?branch={$branchArg}&from={$from}&to={$to}", $admin)['props'] ?? [];

$pdo = new PDO('mysql:host=127.0.0.1;dbname=tenantdemo;charset=utf8mb4', 'sp', 'sp', [PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$gz = new DateTimeZone('Asia/Gaza');
$utc = fn (string $local) => (new DateTimeImmutable($local, $gz))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
$start = $utc("{$from} 00:00:00");
$end = $utc(date('Y-m-d', strtotime("{$to} +1 day")).' 00:00:00');
$branchSql = $branchArg === 'all' ? '' : ' AND s.branch_id = '.(int) $branchArg;
$cents = fn ($v) => (int) round(((float) $v) * 100);
$money = fn (int $c) => number_format($c / 100, 2, '.', '');

$opening = $cents($pdo->query("SELECT COALESCE(SUM(t.amount),0) v FROM subscription_transactions t JOIN subscriptions s ON s.id=t.subscription_id WHERE t.created_at < '{$start}'{$branchSql}")->fetch()['v']);
$rows = $pdo->query("SELECT t.*, s.branch_id FROM subscription_transactions t JOIN subscriptions s ON s.id=t.subscription_id WHERE t.created_at >= '{$start}' AND t.created_at < '{$end}'{$branchSql}")->fetchAll();
$dayEnd = function (string $createdUtc) use ($gz) {
    $local = (new DateTimeImmutable($createdUtc, new DateTimeZone('UTC')))->setTimezone($gz);

    return (new DateTimeImmutable($local->format('Y-m-d').' 00:00:00', $gz))->modify('+1 day')->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
};
$isCorrection = fn (array $r) => $r['reverses_id'] !== null || ($r['cancelled_at'] !== null && $r['cancelled_at'] < $dayEnd($r['created_at']));
$e = ['charges' => 0, 'credits' => 0, 'corr' => 0, 'corrCount' => 0, 'payCount' => 0, 'pay' => 0, 'cash' => 0, 'byCollector' => [], 'consumption' => 0];
$sumAll = 0;
foreach ($rows as $r) {
    $c = $cents($r['amount']);
    $sumAll += $c;
    if ($isCorrection($r)) {
        $e['corr'] += $c;
        $e['corrCount'] += $r['reverses_id'] !== null ? 1 : 0;

        continue;
    }
    if ($c < 0) {
        $e['credits'] -= $c;
    } else {
        $e['charges'] += $c;
    }
    if ($r['type'] === 'payment') {
        $e['payCount']++;
        $e['pay'] -= $c;
        $e['cash'] -= $r['payment_method'] === 'cash' ? $c : 0;
        $e['byCollector'][$r['recorded_by']] = ($e['byCollector'][$r['recorded_by']] ?? 0) - $c;
    }
}
$readBranch = $branchArg === 'all' ? '' : ' AND branch_id = '.(int) $branchArg;
$rd = $pdo->query("SELECT COUNT(*) n, COALESCE(SUM(consumption),0) kwh FROM meter_readings WHERE created_at >= '{$start}' AND created_at < '{$end}'{$readBranch}")->fetch();
$ap = $pdo->query("SELECT COUNT(*) n, COALESCE(SUM(amount_due),0) due FROM meter_readings WHERE approved_at >= '{$start}' AND approved_at < '{$end}'{$readBranch}")->fetch();
$names = $pdo->query('SELECT id, name FROM users')->fetchAll(PDO::FETCH_KEY_PAIR);
$expected = [
    'flow.opening' => $money($opening),
    'flow.chargesTotal' => $money($e['charges']),
    'flow.creditsTotal' => $money($e['credits']),
    'flow.corrections.total' => $money($e['corr']),
    'flow.corrections.count' => $e['corrCount'],
    'flow.closing' => $money($opening + $sumAll),
    'collections.count' => $e['payCount'],
    'collections.total' => $money($e['pay']),
    'collections.cash' => $money($e['cash']),
    'collections.nonCash' => $money($e['pay'] - $e['cash']),
    'readings.entered' => (int) $rd['n'],
    'readings.consumption' => round((float) $rd['kwh'], 2),
    'readings.approved' => (int) $ap['n'],
    'readings.billed' => $money($cents($ap['due'])),
];
$bad = 0;
printf("%-26s %16s %16s\n", "/reports {$branchArg} {$from}..{$to}", 'expected', 'shown');
foreach ($expected as $key => $value) {
    $got = data_get($shown, $key);
    $ok = (string) $got === (string) $value;
    $bad += $ok ? 0 : 1;
    printf("%-26s %16s %16s %s\n", $key, $value, json_encode($got), $ok ? '' : '<-- MISMATCH');
}
foreach (data_get($shown, 'collections.collectors', []) as $collector) {
    $id = array_search($collector['name'], $names, true);
    $want = $money($e['byCollector'][$id] ?? 0);
    $bad += $want === $collector['total'] ? 0 : 1;
    printf("%-26s %16s %16s %s\n", 'collector '.$collector['name'], $want, $collector['total'], $want === $collector['total'] ? '' : '<-- MISMATCH');
}
// Day series must add up to the closing balance and to the flow's totals.
$days = data_get($shown, 'days', []);
$lastBalance = end($days)['balance'] ?? null;
printf("%-26s %16s %16s %s\n", 'days[last].balance', $money($opening + $sumAll), $lastBalance, $lastBalance === $money($opening + $sumAll) ? '' : '<-- MISMATCH');
$dayPayments = $money(array_sum(array_map(fn ($d) => $cents($d['payments']), $days)));
printf("%-26s %16s %16s %s\n", 'sum(days.payments)', data_get($shown, 'collections.total'), $dayPayments, $dayPayments === data_get($shown, 'collections.total') ? '' : '<-- differs from collections.total');
echo $bad ? "{$bad} mismatch(es)\n" : "all match\n";
