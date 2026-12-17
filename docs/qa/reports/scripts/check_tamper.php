<?php
$qa = require __DIR__.'/boot.php';
$users = collect(['qa_mgr1', 'qa_col1a', 'qa_acc'])->mapWithKeys(fn ($n) => [$n => App\Models\User::where('username', $n)->first()->loadMissing(['userType', 'branch', 'permissions'])]);
$b2sub = App\Models\Subscription::where('branch_id', 2)->value('id');
$paths = [
    "/reports?section=statement&subscription={$b2sub}&from=2026-11-29&to=2026-12-17" => ['reportStatement.closing', 'reportStatement.subscription.branchName'],
    "/reports?section=debts&branch=2&from=2026-12-17&to=2026-12-17" => ['scopeLabel', 'debts.total'],
    "/reports?section=boxes&branch=2&from=2026-11-29&to=2026-12-17" => ['scopeLabel', 'detailTable.total'],
    "/reports?print=1&print_view=lines&branch=2&from=2026-11-29&to=2026-12-17&per_page=1000" => ['scopeLabel', 'printData.total'],
    "/ledger?period=all&filter[branch_id]=2" => ['ledgerTotals.net', 'scopeLabel'],
    "/ledger?period=all&branch_id=2" => ['ledgerTotals.net', 'scopeLabel'],
    "/receivables?filter[branch_id]=2" => ['summary.total', 'scopeLabel'],
    "/receivables?branch_id=2" => ['summary.total'],
    "/subscriptions/{$b2sub}/statement" => ['summary.balance'],
    "/branch-performance/2" => ['branch.name'],
    "/payments/cash-boxes/report?box=7" => ['report.number', 'report.branch'],
    "/payments/cash-boxes/report?box=6" => ['report.number', 'report.collector'],
    "/payments/cash-boxes/7" => ['cashBox.number'],
    "/transaction-audit?filter[branch_id]=2" => ['counts'],
    "/payments/money-flow?branch_id=2" => [],
];
$out = [];
foreach ($paths as $path => $keys) {
    foreach ($users as $name => $u) {
        $p = $qa->page($path, $u);
        $props = $p['props'] ?? $p;
        $vals = array_map(fn ($k) => $k.'='.mb_substr(json_encode(data_get($props, $k), JSON_UNESCAPED_UNICODE), 0, 60), $keys);
        $out[] = sprintf('%-9s %-75s %s %s', $name, $path, $props['__status'] ?? 200, implode(' ', $vals));
    }
}
echo implode("\n", $out), "\n";
