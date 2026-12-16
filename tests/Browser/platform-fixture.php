<?php

/*
 * Companies in each state of their lifecycle, for the panel's pages and
 * screenshots (records only: their pages never enter their databases), and
 * yesterday's digest. Run outside any company by run.mjs --platform.
 */

use App\Enums\TenantStatus;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\TenantPlan;
use Illuminate\Support\Facades\DB;

$plan = Plan::query()->create(['name' => 'الأساسية', 'price' => 25, 'currency' => 'USD', 'billing_period' => 'monthly', 'features' => ['mobile_app'], 'sort_order' => 0]);

$companies = [
    ['amal', 'كهرباء الأمل', TenantStatus::Trial, ['trial_ends_at' => today()->addDays(3)], '0599000101'],
    ['salam', 'مولدات السلام', TenantStatus::Active, ['ends_at' => today()->subDays(2)], '0599000102'],
    ['fajr', 'طاقة الفجر', TenantStatus::Active, ['ends_at' => today()->addMonths(5)], null],
    ['rawda', 'مولدات الروضة', TenantStatus::Suspended, ['ends_at' => today()->subMonth()], null],
    ['wadi', 'كهرباء الوادي', TenantStatus::Archived, ['ends_at' => today()->subMonths(4)], null],
];

foreach ($companies as [$id, $name, $status, $dates, $phone]) {
    $tenant = Tenant::query()->create(['id' => $id, 'name' => $name, 'status' => $status, 'contact_phone' => $phone, 'tenancy_create_database' => false]);
    $tenant->createDomain("{$id}.localhost");
    TenantPlan::query()->create(['tenant_id' => $id, 'plan_id' => $plan->id, 'starts_at' => today()->subYear(), ...$dates]);
}

DB::table('platform_digests')->insert([
    'day' => today()->toDateString(),
    'summary' => json_encode([
        'new_requests' => [],
        'ending' => [['id' => 'amal', 'name' => 'كهرباء الأمل', 'ends_on' => today()->addDays(3)->toDateString(), 'days_left' => 3]],
        'suspended' => ['rawda'],
        'archived' => [],
        'failed_jobs' => 0,
        'backup' => ['at' => now()->subHours(5)->toIso8601String(), 'ok' => true],
    ], JSON_UNESCAPED_UNICODE),
    'emailed' => 1,
    'created_at' => now(),
    'updated_at' => now(),
]);
