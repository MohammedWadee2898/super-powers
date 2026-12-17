<?php

/** Times each report page on the `big` company (QA_TENANT=big QA_HOST=big.localhost) and counts its queries. */
$qa = require __DIR__.'/boot.php';
$admin = App\Models\User::query()->where('username', 'admin')->first()->loadMissing(['userType', 'branch', 'permissions']);
$collector = App\Models\User::query()->where('username', 'big_col1')->first()->loadMissing(['userType', 'branch', 'permissions']);
$queries = 0;
$queryMs = 0.0;
Illuminate\Support\Facades\DB::listen(function ($q) use (&$queries, &$queryMs) {
    $queries++;
    $queryMs += $q->time;
});
$paths = [
    '/reports?branch=all&from=2026-09-20&to=2026-12-17',
    '/reports?branch=1&from=2026-12-17&to=2026-12-17',
    '/reports?section=debts&branch=all&from=2026-12-17&to=2026-12-17',
    '/reports?section=boxes&branch=all&from=2026-09-20&to=2026-12-17',
    '/reports?print=1&print_view=lines&branch=all&from=2026-09-20&to=2026-12-17&per_page=100',
    '/receivables',
    '/ledger?period=all',
    '/dashboard?days=90',
    '/branch-performance',
    '/transaction-audit',
    '/payments/summary',
];
$out = [];
foreach ($paths as $path) {
    $user = $path === '/payments/summary' ? $collector : $admin;
    [$queries, $queryMs] = [0, 0.0];
    Illuminate\Support\Facades\Cache::flush();
    $t = microtime(true);
    $p = $qa->page($path, $user);
    $ms = (microtime(true) - $t) * 1000;
    $out[] = sprintf('%-85s %3s %7.0f ms %5d queries %7.0f ms in SQL', $path, $p['__status'] ?? 200, $ms, $queries, $queryMs);
}
// CSV export of the 90 days (all lines)
[$queries, $queryMs] = [0, 0.0];
$t = microtime(true);
$r = $qa->actingAs($admin)->get($qa->url('/reports/lines.csv?branch=all&from=2026-09-20&to=2026-12-17'));
$body = $r->baseResponse instanceof Symfony\Component\HttpFoundation\StreamedResponse ? $r->streamedContent() : '';
$out[] = sprintf('%-85s %3s %7.0f ms %5d queries %7.0f ms in SQL (%d lines)', '/reports/lines.csv (90 days, all)', $r->baseResponse->getStatusCode(), (microtime(true) - $t) * 1000, $queries, $queryMs, substr_count($body, "\n") - 4);
echo implode("\n", $out), "\n";
