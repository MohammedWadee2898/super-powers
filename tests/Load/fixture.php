<?php

use App\Enums\PermissionKey;
use App\Models\Branch;
use App\Models\MeterBox;
use App\Models\Permission;
use App\Models\ReadingCycle;
use App\Models\ReadingEntrySetting;
use App\Models\Subscription;
use App\Models\SubscriptionTransaction;
use App\Models\User;

/**
 * The load test's company data (tests/Load/run.mjs), made inside its own
 * company on the harness's temporary database: readers with fifty
 * subscribers each to read on the cycle's reading day, and collectors with
 * a subscriber owing enough for every payment of the run. Only on the
 * databases the harness made for the run (their names say so).
 */
$connection = config('database.connections.'.config('database.default'));

if (! str_contains((string) ($connection['database'] ?? ''), 'powercollect-load-') && ! str_starts_with((string) ($connection['database'] ?? ''), 'powercollect_load_')) {
    throw new RuntimeException('The load fixture runs only on the harness\'s temporary database.');
}

$password = getenv('LOAD_PASSWORD');
$branch = Branch::factory()->create(['name' => 'فرع اختبار الحمل']);
ReadingEntrySetting::factory()->forBranch($branch)->create(['open_days' => [4], 'reading_day' => 4, 'assignment_lead_days' => 1]);
$manager = User::factory()->branchAdmin()->create(['branch_id' => $branch->id, 'username' => 'load-manager', 'password' => $password]);
$cycle = ReadingCycle::factory()->create([
    'branch_id' => $branch->id, 'week_start' => '2026-10-16', 'week_end' => '2026-10-22', 'reading_date' => '2026-10-22', 'created_by' => $manager->id,
]);
$payments = Permission::idsFor([PermissionKey::RecordCollections, PermissionKey::RecordCashPayments, PermissionKey::RecordTransferPayments]);

$readers = collect(range(1, (int) getenv('LOAD_USERS')))->map(function (int $index) use ($branch, $password): array {
    $reader = User::factory()->dataEntry()->create(['branch_id' => $branch->id, 'username' => "load-reader-{$index}", 'password' => $password]);
    $boxes = MeterBox::factory()->count(5)->create(['branch_id' => $branch->id]);
    foreach ($boxes as $box) {
        Subscription::factory()->count(10)->create(['branch_id' => $branch->id, 'meter_box_id' => $box->id, 'circuit_breaker_id' => null, 'initial_reading' => 100]);
    }

    return ['id' => $reader->id, 'username' => $reader->username, 'boxIds' => $boxes->modelKeys()];
});

$collectors = collect(range(1, (int) getenv('LOAD_USERS')))->map(function (int $index) use ($branch, $password, $payments): array {
    $collector = User::factory()->create(['branch_id' => $branch->id, 'username' => "load-collector-{$index}", 'password' => $password]);
    $collector->permissions()->sync($payments);
    $subscription = Subscription::factory()->create(['branch_id' => $branch->id]);
    SubscriptionTransaction::factory()->for($subscription)->create(['amount' => '1000000.00']);

    return ['username' => $collector->username, 'subscriptionId' => $subscription->id];
});

file_put_contents(getenv('LOAD_FIXTURE'), json_encode(['cycleId' => $cycle->id, 'manager' => $manager->username, 'readers' => $readers, 'collectors' => $collectors], JSON_THROW_ON_ERROR));
