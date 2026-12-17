<?php
$qa = require __DIR__.'/boot.php';
$admin = App\Models\User::where('username', 'admin')->first()->loadMissing(['userType', 'branch', 'permissions']);
$sub = App\Models\Subscription::find(1);
$snap = function () use ($qa, $admin) {
    $r = [];
    foreach ([1, 2] as $b) {
        $p = $qa->page("/reports?branch={$b}&from=2026-11-29&to=2026-12-05", $admin)['props'];
        $bx = $qa->page("/reports?section=boxes&branch={$b}&from=2026-11-29&to=2026-12-05&per_page=100", $admin)['props'];
        $r[$b] = ['closing' => $p['flow']['closing'], 'collections' => $p['collections']['total'], 'boxes' => collect($bx['detailTable']['rows'])->sum(fn ($row) => (float) $row['amount'])];
    }
    return $r;
};
$before = $snap();
$sub->update(['branch_id' => 2]);
$after = $snap();
$sub->update(['branch_id' => 1]);
echo json_encode(['before' => $before, 'after_move_of_sub_1_to_branch_2' => $after], JSON_PRETTY_PRINT), "\n";
