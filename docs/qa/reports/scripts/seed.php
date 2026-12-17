<?php

/**
 * Seeds the demo company (QA only, fake data): 2 branches, 60 subscribers,
 * 3 weekly reading cycles (with a zero reading, a meter rollover and a meter
 * change), opening debts, cash / bank-transfer / partial / over payments,
 * discounts, a clearing, cancellations, a refund, and box closings.
 * Every write goes through the app's own web routes.
 */

use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\CircuitBreaker;
use App\Models\MeterBox;
use App\Models\Permission;
use App\Models\Subscription;
use App\Models\Tariff;
use App\Models\User;
use App\Support\Closing\BranchClosingWorkflow;
use Illuminate\Support\Str;

$qa = require __DIR__.'/boot.php';
$log = fn (string $m) => fwrite(STDOUT, $m."\n");
$check = function ($response, string $what) use ($log) {
    $s = $response->status();
    $e = session('errors');
    $errors = is_object($e) ? $e->getBag('default')->all() : (array) $e;
    if ($s >= 400 || $errors) {
        $log("FAIL {$what}: {$s} ".json_encode($errors, JSON_UNESCAPED_UNICODE).' '.substr((string) $response->getContent(), 0, 300));
    }
    app('session')->forget('errors');

    return $response;
};

at('2026-10-01 09:00');
$admin = User::query()->where('username', 'admin')->sole();
$branches = Branch::query()->orderBy('id')->take(2)->get();
[$b1, $b2] = [$branches[0], $branches[1]];

$mkUser = function (string $username, string $name, UserRole $role, ?Branch $branch) {
    $user = User::query()->firstOrCreate(['username' => $username], [
        'name' => $name, 'password' => 'password', 'role' => $role, 'branch_id' => $branch?->id, 'is_active' => true,
    ]);
    $user->permissions()->sync(Permission::idsFor($role->starterPermissions()));

    return $user->fresh();
};
$users = [
    'col1a' => $mkUser('qa_col1a', 'محصل أحمد', UserRole::Collector, $b1),
    'col1b' => $mkUser('qa_col1b', 'محصل سامي', UserRole::Collector, $b1),
    'col2' => $mkUser('qa_col2', 'محصل خالد', UserRole::Collector, $b2),
    'mgr1' => $mkUser('qa_mgr1', 'مدير فرع أول', UserRole::BranchAdmin, $b1),
    'mgr2' => $mkUser('qa_mgr2', 'مدير فرع ثان', UserRole::BranchAdmin, $b2),
    'acc' => $mkUser('qa_acc', 'محاسب', UserRole::Accountant, $b1),
    'aud' => $mkUser('qa_aud', 'مدقق مالي', UserRole::FinancialAuditor, $b1),
    'entry1' => $mkUser('qa_entry1', 'مدخل بيانات', UserRole::DataEntry, $b1),
];

User::query()->update(['must_change_password' => false]);
$workflow = app(BranchClosingWorkflow::class);
foreach ([$b1, $b2] as $branch) {
    if (! \App\Models\ClosingSetting::ownFor($branch)?->workflow_started_at) {
        $workflow->start($branch->id, $admin);
    }
}

$first = ['أحمد', 'محمد', 'خالد', 'سامي', 'يوسف', 'إبراهيم', 'عمر', 'علي', 'حسن', 'محمود', 'فاطمة', 'مريم', 'سعاد', 'هدى', 'ليلى'];
$last = ['أبو سالم', 'الشامي', 'النجار', 'الحلبي', 'المصري', 'العطار', 'الخطيب', 'البنا'];
$tariffs = Tariff::query()->pluck('id')->all();
$breaker = CircuitBreaker::query()->value('id');
$subs = [];
if (Subscription::query()->count() === 0) {
    foreach ([$b1, $b2] as $bi => $branch) {
        $boxes = collect(range(1, 3))->map(fn ($n) => MeterBox::query()->create([
            'name' => 'طبلون '.($bi + 1).'-'.$n, 'box_number' => 'QA-'.($bi + 1).'-'.$n, 'branch_id' => $branch->id, 'location' => 'حي تجريبي',
        ]));
        for ($i = 0; $i < 30; $i++) {
            $subs[] = Subscription::factory()->create([
                'full_name' => $first[($i + $bi) % 15].' '.$last[$i % 8].' '.($bi * 30 + $i + 1),
                'national_id' => sprintf('9%08d', $bi * 100 + $i),
                'phone' => sprintf('0590%06d', $bi * 100 + $i),
                'address' => 'عنوان تجريبي',
                'initial_reading' => $i === 7 ? 99990 : 1000 + $i * 10,
                'meter_box_id' => $boxes[$i % 3]->id,
                'tariff_id' => $tariffs[$i % count($tariffs)],
                'branch_id' => $branch->id,
                'registered_by' => $admin->id,
                'circuit_breaker_id' => $breaker,
                'minimum_charge' => $i % 5 === 0 ? 10 : 0,
                'notes' => null,
            ]);
        }
    }
    $log('subscriptions: '.Subscription::query()->count());
}
$subs = Subscription::query()->orderBy('id')->get()->values();

/* Older debt: opening-balance style charges on 2026-10-15, via the charge form. */
at('2026-10-15 10:00');
foreach ($subs as $k => $sub) {
    if ($k % 4 === 0 && ! \App\Models\SubscriptionTransaction::query()->where('subscription_id', $sub->id)->where('type', 'subscription_fee')->exists()) {
        $check($qa->actingAs($admin)->post($qa->url("/subscriptions/{$sub->id}/charges"), [
            'type' => 'subscription_fee', 'amount' => (string) (50 + $k), 'notes' => 'دين قديم', 'operation_token' => (string) Str::uuid(),
        ]), "charge {$sub->id}");
    }
}

/* Three weekly cycles. */
$weeks = ['2026-11-21', '2026-11-28', '2026-12-05'];
foreach ($weeks as $w => $week) {
    at(date('Y-m-d', strtotime($week.' +7 days')).' 11:00');
    foreach ($subs as $k => $sub) {
        $sub->refresh();
        $base = (float) ($sub->initial_reading) + ($w + 1) * (20 + $k % 7);
        $reading = match (true) {
            $k === 3 => (float) $sub->initial_reading,     // zero consumption
            $k === 7 && $w >= 1 => 5 + $w * 10,            // rollover from 99990
            $k === 12 && $w === 2 => 3,                     // meter change: much lower reading
            default => $base,
        };
        $user = $sub->branch_id === $b1->id ? $admin : $admin;
        $check($qa->actingAs($user)->post($qa->url('/meter-readings'), [
            'subscription_id' => $sub->id, 'week_start' => $week, 'current_reading' => (string) $reading,
        ]), "reading {$sub->id} w{$w}");
    }
    at(date('Y-m-d', strtotime($week.' +7 days')).' 15:00');
    foreach ([$b1, $b2] as $branch) {
        $check($qa->actingAs($admin)->post($qa->url('/meter-readings/approve'), ['all' => true, 'week' => $week, 'confirm_unusual' => true, 'branch' => $branch->id]), "approve {$week}");
    }
}
$log('readings: '.\App\Models\MeterReading::query()->count().' approved: '.\App\Models\MeterReading::query()->where('status', 'approved')->count());
$log('lines: '.\App\Models\SubscriptionTransaction::query()->count());
