<?php
$qa = require __DIR__.'/boot.php';
$admin = App\Models\User::query()->where('username', 'admin')->first()->loadMissing(['userType', 'branch', 'permissions']);
$log = [];
Illuminate\Support\Facades\DB::listen(function ($q) use (&$log) { $log[] = [$q->time, $q->sql]; });
$res = [];
foreach (['/reports?branch=all&from=2026-09-20&to=2026-12-17'] as $path) {
    $log = [];
    $qa->page($path, $admin);
    usort($log, fn ($a, $b) => $b[0] <=> $a[0]);
    foreach (array_slice($log, 0, 4) as [$t, $sql]) { $res[] = sprintf("%s %.0fms %s", $path, $t, substr($sql, 0, 400)); }
}
echo implode("\n\n", $res), "\n";
