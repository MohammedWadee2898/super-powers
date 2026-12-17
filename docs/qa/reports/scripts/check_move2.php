<?php
$qa = require __DIR__.'/boot.php';
$admin = App\Models\User::where('username', 'admin')->first()->loadMissing(['userType', 'branch', 'permissions']);
$sub = App\Models\Subscription::find(1);
$rows = fn () => collect($qa->page('/reports?section=boxes&branch=1&from=2026-11-29&to=2026-12-05&per_page=100', $admin)['props']['detailTable']['rows'])->map(fn ($r) => $r['number'].':'.$r['amount'].'/'.$r['count'])->implode(' ');
$cb = fn () => collect($qa->page('/payments/cash-boxes/report?box=1', $admin)['props']['report']['totals'] ?? [])->toJson();
$a = [$rows(), $cb()];
$sub->update(['branch_id' => 2]);
$b = [$rows(), $cb()];
$sub->update(['branch_id' => 1]);
echo "before: {$a[0]} | box1 report {$a[1]}\nafter:  {$b[0]} | box1 report {$b[1]}\n";
