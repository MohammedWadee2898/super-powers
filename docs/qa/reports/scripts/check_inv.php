<?php
$qa = require __DIR__.'/boot.php';
$u = App\Models\User::where('username', 'admin')->first()->loadMissing(['userType', 'branch', 'permissions']);
$out = [];
foreach (['from=2026-12-10&to=2026-12-01', 'from=2026-08-01&to=2026-12-17', 'from=2026-12-15&to=2027-01-05', 'from=2027-01-01&to=2027-01-02', 'from=2026-02-30&to=2026-03-01', 'branch=999&from=2026-12-01&to=2026-12-01', 'branch=abc', 'kind=evil', 'section=nope'] as $q) {
    $p = $qa->page("/reports?{$q}", $u);
    $out[] = sprintf('%-45s %s %s', $q, $p['__status'] ?? 200, json_encode(['errors' => $p['props']['errors'] ?? null, 'filters' => $p['props']['filters'] ?? null, 'scope' => $p['props']['scopeLabel'] ?? null], JSON_UNESCAPED_UNICODE));
}
echo implode("\n", $out), "\n";
