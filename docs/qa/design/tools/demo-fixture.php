<?php

/*
 * QA demo company: three branches, ~50 fake subscribers (Arabic names, fake 059xxxxxxx numbers),
 * meter boxes, readings approved over several weeks, cash and bank payments, closings and a few users.
 * Run inside the company: tenancy()->initialize("browser"); require this file.
 */

use App\Enums\ChargeType;
use App\Models\Branch;
use App\Models\CircuitBreaker;
use App\Models\MeterBox;
use App\Models\MeterReading;
use App\Models\Subscription;
use App\Models\Tariff;
use App\Models\User;
use App\Support\Ledger\RecordCharge;
use App\Support\Ledger\RecordPayment;
use App\Support\Readings\ApproveReading;
use Illuminate\Support\Carbon;

$owner = User::query()->where('username', 'owner')->firstOrFail();
$names = ['أحمد الكفارنة', 'مصعب العجل', 'خالد أبو شمالة', 'سمير النجار', 'محمود الشوا', 'ياسر الحلو', 'ناصر البطش', 'علاء الأغا', 'رامي الدحدوح', 'سامي المصري', 'وليد حمدان', 'ماجد قنديل', 'هاني الجعبري', 'إبراهيم أبو عودة', 'يوسف الفرا', 'عمر الشاعر', 'بسام الهبيل', 'تامر القدوة', 'جمال عاشور', 'زياد مطر', 'فادي البرعي', 'نبيل صيام', 'حسن أبو ريدة', 'رشاد اللوح', 'عادل سكيك', 'صلاح الدين شحادة', 'محمد الغول', 'أنور حجازي', 'كمال أبو سعدة', 'رائد النحال', 'بلال زقوت', 'إياد الصفدي', 'شادي العطار', 'لؤي مهنا', 'منذر القيشاوي', 'طارق الزعانين', 'أسامة ياغي', 'عبد الله الخطيب', 'موسى أبو جبر', 'فؤاد الريس', 'سليم عوض', 'حاتم أبو مصطفى', 'غسان الحايك', 'مؤمن الأسطل', 'جهاد القرا', 'ثائر شعث', 'معاذ بدوي', 'عصام الكرد', 'بدر المدهون', 'ليث أبو هاشم'];
$branches = collect(['فرع غزة المركز', 'فرع خانيونس', 'فرع رفح'])->map(fn ($name) => Branch::factory()->create(['name' => $name, 'location' => 'قطاع غزة', 'phone' => '0599000'.random_int(100, 999)]));
$tariff = Tariff::factory()->residential()->create(['rate' => '1.20']);
$tariffCommercial = Tariff::factory()->commercial()->create(['rate' => '1.80']);
$collectors = $branches->map(fn ($branch) => User::factory()->collector()->for($branch)->create(['name' => 'محصّل '.$branch->name, 'username' => 'collector'.$branch->id]));
$branches->each(fn ($branch, $i) => User::factory()->branchAdmin()->for($branch)->create(['name' => 'مدير '.$branch->name, 'username' => 'manager'.$branch->id]));

$breakers = collect([6, 10, 16, 20])->map(fn ($a) => CircuitBreaker::factory()->create(['ampere' => $a]));
$streets = ['شارع الجلاء', 'شارع الوحدة', 'شارع صلاح الدين', 'حي الرمال', 'حي الشجاعية', 'حي النصر'];
$subs = collect();
foreach ($names as $i => $name) {
    $branch = $branches[$i % 3];
    $box = MeterBox::factory()->for($branch)->create();
    $subs->push(Subscription::factory()->for($branch)->create([
        'full_name' => $name, 'meter_box_id' => $box->id, 'tariff_id' => ($i % 7 === 0 ? $tariffCommercial : $tariff)->id,
        'phone' => '0599'.str_pad((string) (100000 + $i * 37), 6, '0', STR_PAD_LEFT),
        'circuit_breaker_id' => $breakers[$i % 4]->id, 'address' => $streets[$i % 6].'، بجوار المسجد', 'notes' => 'بيانات تجريبية', 'minimum_charge' => 10, 'initial_reading' => 1000 + $i * 20, 'registered_by' => $collectors[$i % 3]->id, 'subscription_date' => '2026-06-01',
    ]));
}

foreach ([5, 4, 3, 2, 1] as $weeksAgo) {
    Carbon::setTestNow(now()->subWeeks($weeksAgo));
    foreach ($subs as $i => $sub) {
        $previous = (int) ($sub->meterReadings()->latest('id')->value('current_reading') ?? $sub->initial_reading);
        $use = 20 + (($i * 7 + $weeksAgo * 13) % 90);
        $reading = MeterReading::factory()->create([
            'subscription_id' => $sub->id, 'branch_id' => $sub->branch_id, 'previous_reading' => $previous,
            'current_reading' => $previous + $use, 'consumption' => $use, 'recorded_by' => $collectors[$i % 3]->id,
            'week_start' => now()->startOfWeek()->toDateString(), 'week_end' => now()->endOfWeek()->toDateString(),
        ]);
        try { ApproveReading::handle($reading, $owner, true); } catch (Throwable $e) { }
        if ($i % 3 !== 0 && $weeksAgo > 1) {
            RecordPayment::handle($sub, $collectors[$i % 3], ['amount' => (string) (30 + $i), 'currency' => 'ILS', 'payment_method' => $i % 4 === 0 ? 'bank_transfer' : 'cash']);
        }
    }
    Carbon::setTestNow(null);
}
RecordCharge::handle($subs[1], $collectors[1], ChargeType::Penalty, '25', 'غرامة تأخير');
// A pending reading for this week.
$subs->take(8)->each(fn ($sub) => MeterReading::factory()->create(['subscription_id' => $sub->id, 'branch_id' => $sub->branch_id, 'recorded_by' => $collectors[0]->id,
    'previous_reading' => (int) $sub->meterReadings()->latest('id')->value('current_reading'), 'current_reading' => (int) $sub->meterReadings()->latest('id')->value('current_reading') + 40, 'consumption' => 40]));
echo 'demo subs: '.Subscription::count().' tx: '.App\Models\SubscriptionTransaction::count().PHP_EOL;
