<?php
$qa = require __DIR__.'/boot.php';
$u = App\Models\User::where('username', 'qa_acc')->first();
$perm = App\Models\Permission::where('key', App\Enums\PermissionKey::ExportFinancialReports->value)->first();
$u->permissions()->detach($perm->id);
$u = App\Models\User::where('username', 'qa_acc')->first()->loadMissing(['userType', 'branch', 'permissions']);
$csv = $qa->actingAs($u)->get($qa->url('/reports/lines.csv?branch=1&from=2026-11-29&to=2026-12-17'))->baseResponse->getStatusCode();
app('auth')->forgetGuards();
$r = $qa->actingAs($u)->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => \Inertia\Inertia::getVersion(), 'X-Inertia-Partial-Component' => 'Reports/Index', 'X-Inertia-Partial-Data' => 'detailExport'])
    ->get($qa->url('/reports?section=debts&branch=1&from=2026-12-17&to=2026-12-17'));
$rows = $r->json('props.detailExport'); $qa->flushHeaders(); $qa->withHeader('Host', 'demo.localhost');
app('auth')->forgetGuards();
$pr = $qa->page('/reports?print=1&print_view=lines&branch=1&from=2026-11-29&to=2026-12-17&per_page=100', $u);
echo "lines.csv without export permission: {$csv}\n";
echo 'detailExport rows: '.count($rows ?? []).' first: '.json_encode(array_slice($rows[0] ?? [], 0, 5), JSON_UNESCAPED_UNICODE)."\n";
echo 'print status '.($pr['__status'] ?? 200).' '.($pr['__body'] ?? '').' canExport: '.json_encode($pr['props']['canExport'] ?? null).' print lines rows: '.count($pr['props']['printData']['rows'] ?? [])."\n";
$u->permissions()->attach($perm->id);
