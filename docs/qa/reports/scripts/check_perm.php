<?php
$qa = require __DIR__.'/boot.php';
use App\Support\Reports\FinancialReportAccess as A;
$path = $argv[1] ?? '/reports?branch=2&from=2026-11-29&to=2026-12-17';
$keys = array_slice($argv, 2) ?: ['scopeLabel', 'collections.total', 'canExport'];
$out = [];
$all = App\Models\User::orderBy('id')->pluck('id')->map(fn ($id) => App\Models\User::find($id)); foreach ($all as $u) { $u->loadMissing(['userType', 'branch', 'permissions']);
    $p = $qa->page($path, $u);
    $props = $p['props'] ?? $p;
    $vals = array_map(fn ($k) => $k.'='.json_encode(data_get($props, $k), JSON_UNESCAPED_UNICODE), $keys);
    $out[] = sprintf("%-10s %-17s wb=%s v=%d all=%d exp=%d -> %s %s", $u->username, $u->role->value, $u->workBranchId() ?? '-', A::view($u), A::viewAllBranches($u), A::export($u), $props['__status'] ?? 200, implode(' ', $vals));
}
echo implode("\n", $out), "\n";
