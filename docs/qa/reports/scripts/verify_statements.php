<?php

/** Each subscriber's statement summary vs SUM(amount) of their lines, and charged − paid − discounted − cleared = balance. */
$qa = require __DIR__.'/boot.php';
$admin = App\Models\User::query()->where('username', 'admin')->sole();
$pdo = new PDO('mysql:host=127.0.0.1;dbname=tenantdemo;charset=utf8mb4', 'sp', 'sp', [PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$sums = $pdo->query('SELECT subscription_id, SUM(amount) b FROM subscription_transactions GROUP BY subscription_id')->fetchAll(PDO::FETCH_KEY_PAIR);
$bad = 0;
foreach ($pdo->query('SELECT id FROM subscriptions ORDER BY id')->fetchAll(PDO::FETCH_COLUMN) as $id) {
    $s = data_get($qa->page("/subscriptions/{$id}/statement", $admin), 'props.summary');
    $want = number_format((float) ($sums[$id] ?? 0), 2, '.', '');
    $identity = number_format((float) $s['charged'] - (float) $s['paid'] - (float) $s['discounted'] - (float) $s['cleared'], 2, '.', '');
    if ($s['balance'] !== $want || $identity !== $s['balance']) {
        $bad++;
        echo "sub {$id}: sql {$want} shown {$s['balance']} charged-paid-disc-clear {$identity}\n";
    }
}
echo $bad ? "{$bad} mismatches\n" : "all 60 statements match\n";
