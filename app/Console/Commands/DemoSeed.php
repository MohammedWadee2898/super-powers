<?php

namespace App\Console\Commands;

use App\Enums\AccountingType;
use App\Enums\PaymentMethod;
use App\Enums\SubscriptionStatus;
use App\Enums\TariffCategory;
use App\Enums\UserRole;
use App\Models\Area;
use App\Models\Bank;
use App\Models\Branch;
use App\Models\CircuitBreaker;
use App\Models\Governorate;
use App\Models\MeterBox;
use App\Models\Permission;
use App\Models\SubArea;
use App\Models\Subscription;
use App\Models\SubscriptionTransaction;
use App\Models\Tariff;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserType;
use App\Support\Ledger\RecordPayment;
use App\Support\Readings\ApproveReading;
use App\Support\Readings\ReadingWeeks;
use App\Support\Readings\RecordReading;
use Database\Seeders\PermissionSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Builds a believable demo company inside an existing company: two branches,
 * tariffs, meter boxes, staff of every kind, sixty subscribers with a week of
 * approved readings and a mix of payments. It refuses a company that already
 * has subscribers, so real data is never touched. All names, numbers and
 * addresses are made up.
 */
class DemoSeed extends Command
{
    protected $signature = 'demo:seed
        {company : The company code (as in tenants:list)}
        {--password= : The password of every demo user (random, and printed, when left out)}';

    protected $description = 'Fill a company with realistic fake demo data (branches, staff, 60 subscribers, one week of readings and payments)';

    /** @var list<string> */
    private const FIRST_NAMES = ['أحمد', 'محمد', 'خالد', 'يوسف', 'عمر', 'سامر', 'وائل', 'ماهر', 'إبراهيم', 'نبيل', 'فادي', 'رائد', 'حسن', 'علي', 'باسل', 'طارق', 'زياد', 'جمال', 'ناصر', 'سليم', 'هاني', 'مروان', 'أسامة', 'بلال'];

    /** @var list<string> */
    private const FAMILY_NAMES = ['الريس', 'الشاعر', 'أبو سالم', 'النجار', 'الحداد', 'العلي', 'حمدان', 'الخطيب', 'مصطفى', 'الكفارنة', 'أبو زيد', 'البطش', 'الأغا', 'عيد', 'سلامة', 'شحادة', 'قديح', 'ياسين', 'المصري', 'دغمش'];

    /** What each demo user may do, by the user's name in the company. */
    private const STAFF_PERMISSIONS = [
        'manager' => ['subscriptions.view', 'subscriptions.create', 'subscriptions.update', 'meter_boxes.view', 'meter_readings.view', 'meter_readings.record', 'meter_readings.approve', 'meter_readings.correct', 'meter_readings.browse_weeks', 'reading_assignments.view', 'reading_assignments.manage', 'reading_assignments.approve', 'reading_assignments.review', 'collections.view', 'collections.record', 'collections.record_cash', 'collections.record_transfer', 'collections.close_boxes', 'collections.send_boxes', 'collections.manage_branch_closings', 'collections.charge', 'collections.discount', 'collections.clearing', 'reports.view', 'reports.export', 'messages.view', 'messages.send', 'branches.view', 'tariffs.view', 'circuit_breakers.view', 'users.view'],
        'collector' => ['subscriptions.view', 'collections.view', 'collections.record', 'collections.record_cash', 'collections.record_transfer', 'collections.close_boxes', 'collections.send_boxes'],
        'reader' => ['subscriptions.view', 'meter_readings.view', 'meter_readings.record', 'reading_assignments.view'],
        'accountant' => ['subscriptions.view', 'collections.view', 'collections.record', 'collections.record_cash', 'collections.record_transfer', 'collections.charge', 'collections.discount', 'collections.clearing', 'collections.correct', 'closings.audit', 'reports.view', 'reports.view_all', 'reports.export', 'reports.debt_aging', 'messages.view', 'messages.send'],
        'auditor' => ['subscriptions.view', 'collections.view', 'closings.audit', 'closings.view_all', 'reports.view', 'reports.view_all', 'reports.transaction_audit', 'reports.export'],
    ];

    public function handle(): int
    {
        $tenant = Tenant::query()->find($this->argument('company'));

        if ($tenant === null) {
            $this->components->error('There is no company with this code. See php artisan tenants:list.');

            return self::FAILURE;
        }

        $alreadyInside = tenancy()->initialized && tenant()?->getTenantKey() === $tenant->getTenantKey();

        if (! $alreadyInside) {
            tenancy()->initialize($tenant);
        }

        try {
            return $this->seed();
        } finally {
            if (! $alreadyInside) {
                tenancy()->end();
            }
        }
    }

    private function seed(): int
    {
        if (Subscription::query()->exists()) {
            $this->components->error('This company already has subscribers; demo data is only added to an empty company.');

            return self::FAILURE;
        }

        $password = (string) ($this->option('password') ?: Str::password(12, symbols: false));

        DB::transaction(function () use ($password): void {
            app(PermissionSeeder::class)->run();

            $branches = $this->placesAndBranches();
            $tariffs = [
                Tariff::query()->firstOrCreate(['category' => TariffCategory::Residential], ['rate' => '1.50']),
                Tariff::query()->firstOrCreate(['category' => TariffCategory::Commercial], ['rate' => '2.20']),
            ];
            $breakers = collect([[5, '5.00'], [10, '9.00'], [20, '16.00']])
                ->map(fn (array $row): CircuitBreaker => CircuitBreaker::query()->firstOrCreate(['ampere' => $row[0]], ['minimum_payment' => $row[1]]));
            $boxes = $this->meterBoxes($branches);
            $staff = $this->staff($branches, $password);
            $subscriptions = $this->subscribers($branches, $boxes, $tariffs, $breakers, $staff);
            $this->readings($subscriptions, $staff);
            $this->payments($subscriptions, $staff);
        });

        $this->components->info('Demo data added: 2 branches, 60 subscribers, one approved reading week and a mix of payments.');
        $this->table(['Username', 'Job', 'Password'], User::query()->where('username', '!=', 'admin')->with('userType')->orderBy('id')->get()->map(fn (User $user): array => [$user->username, $user->userType?->name, $password])->all());

        return self::SUCCESS;
    }

    /** @return array<string, Branch> */
    private function placesAndBranches(): array
    {
        $governorate = Governorate::query()->create(['name' => 'محافظة الوسطى']);
        $area = Area::query()->create(['name' => 'منطقة النور', 'governorate_id' => $governorate->id]);

        return [
            'north' => Branch::query()->create(['name' => 'فرع الشمال', 'phone' => '0590000201', 'is_active' => true, 'governorate_id' => $governorate->id, 'area_id' => $area->id]),
            'south' => Branch::query()->create(['name' => 'فرع الجنوب', 'phone' => '0590000202', 'is_active' => true, 'governorate_id' => $governorate->id, 'area_id' => $area->id]),
        ];
    }

    /**
     * @param  array<string, Branch>  $branches
     * @return array<string, list<MeterBox>>
     */
    private function meterBoxes(array $branches): array
    {
        $area = Area::query()->firstOrFail();
        $districts = [SubArea::query()->create(['name' => 'حي الصفا', 'area_id' => $area->id]), SubArea::query()->create(['name' => 'حي الزهراء', 'area_id' => $area->id])];
        $boxes = [];

        foreach (['north' => 100, 'south' => 200] as $key => $base) {
            foreach ($districts as $index => $district) {
                $boxes[$key][] = MeterBox::query()->create(['name' => 'علبة '.$district->name, 'box_number' => 'BOX-'.($base + $index + 1), 'branch_id' => $branches[$key]->id, 'sub_area_id' => $district->id]);
            }
        }

        return $boxes;
    }

    /**
     * @param  array<string, Branch>  $branches
     * @return array<string, User>
     */
    private function staff(array $branches, string $password): array
    {
        $types = collect(['مدير فرع', 'محصّل', 'قارئ عدادات', 'محاسب', 'مدقق مالي'])->map(fn (string $name): UserType => UserType::query()->firstOrCreate(['name' => $name]))->values();
        $definitions = [
            'manager.north' => ['سامي الخطيب', 'manager', 0, 'north'], 'collector.north' => ['ياسر النجار', 'collector', 1, 'north'], 'reader.north' => ['هدى العلي', 'reader', 2, 'north'],
            'manager.south' => ['ريم أبو زيد', 'manager', 0, 'south'], 'collector.south' => ['منى الحداد', 'collector', 1, 'south'], 'reader.south' => ['رامي أبو زيد', 'reader', 2, 'south'],
            'accountant' => ['ليلى حمدان', 'accountant', 3, 'north'], 'auditor' => ['عمر الشاعر', 'auditor', 4, 'north'],
        ];
        $staff = [];

        foreach ($definitions as $username => [$name, $kind, $typeIndex, $branchKey]) {
            $user = new User(['name' => $name, 'username' => $username, 'password' => Hash::make($password), 'role' => UserRole::Collector, 'branch_id' => $branches[$branchKey]->id, 'user_type_id' => $types[$typeIndex]->id, 'is_active' => true, 'max_devices' => 3]);
            $user->save();
            $user->permissions()->sync(Permission::query()->whereIn('key', self::STAFF_PERMISSIONS[$kind])->pluck('id'));
            $staff[$username] = $user;
        }

        return $staff;
    }

    /**
     * @param  array<string, Branch>  $branches
     * @param  array<string, list<MeterBox>>  $boxes
     * @param  list<Tariff>  $tariffs
     * @param  array<string, User>  $staff
     * @return list<Subscription>
     */
    private function subscribers(array $branches, array $boxes, array $tariffs, $breakers, array $staff): array
    {
        $subscriptions = [];

        for ($i = 0; $i < 60; $i++) {
            $key = $i < 30 ? 'north' : 'south';
            $breaker = $breakers[$i % 3];
            $commercial = $i % 6 === 5;
            $subscription = Subscription::query()->create([
                'full_name' => self::FIRST_NAMES[$i % 24].' '.self::FIRST_NAMES[($i * 7 + 3) % 24].' '.self::FAMILY_NAMES[($i * 3) % 20],
                'phone' => '05900'.str_pad((string) (1000 + $i), 5, '0', STR_PAD_LEFT),
                'branch_id' => $branches[$key]->id,
                'meter_box_id' => $boxes[$key][$i % 2]->id,
                'tariff_id' => $tariffs[$commercial ? 1 : 0]->id,
                'circuit_breaker_id' => $breaker->id,
                'minimum_charge' => $breaker->minimum_payment,
                'status' => SubscriptionStatus::Active,
                'accounting_type' => AccountingType::Weekly,
                'initial_reading' => 1000 + $i * 25,
                'subscription_date' => now()->subMonths(6)->toDateString(),
                'registered_by' => $staff['manager.'.$key]->id,
            ]);

            if ($i % 4 === 0) {
                $subscription->transactions()->create(['recorded_by' => $staff['manager.'.$key]->id, 'type' => SubscriptionTransaction::TYPE_INVOICE, 'source_key' => 'demo-opening:'.$subscription->id, 'amount' => number_format(20 + $i * 3.5, 2, '.', ''), 'notes' => 'رصيد افتتاحي تجريبي']);
            }

            $subscriptions[] = $subscription;
        }

        return $subscriptions;
    }

    /**
     * One week of readings for the latest ended week: most are normal, a few are zero and four are never entered.
     *
     * @param  list<Subscription>  $subscriptions
     * @param  array<string, User>  $staff
     */
    private function readings(array $subscriptions, array $staff): void
    {
        foreach ($subscriptions as $i => $subscription) {
            if (in_array($i, [5, 20, 35, 50], true)) {
                continue;
            }

            $key = $i < 30 ? 'north' : 'south';
            $week = ReadingWeeks::latestEndedWeekStart($subscription->branch_id);
            $consumption = $i % 11 === 0 ? 0 : 25 + ($i * 13) % 120;
            $reading = RecordReading::handle($subscription->loadMissing('tariff', 'circuitBreaker', 'standingDiscount'), $week, (float) $subscription->initial_reading + $consumption, $staff['reader.'.$key], null);
            ApproveReading::handle($reading, $staff['manager.'.$key]);
        }
    }

    /**
     * @param  list<Subscription>  $subscriptions
     * @param  array<string, User>  $staff
     */
    private function payments(array $subscriptions, array $staff): void
    {
        $bank = Bank::receiverNames()[0] ?? null;

        foreach ($subscriptions as $i => $subscription) {
            $balance = (float) $subscription->fresh()->balance();
            $collector = $staff['collector.'.($i < 30 ? 'north' : 'south')];

            if ($balance <= 0 || $i % 5 === 4) {
                continue;
            }

            $amount = $i % 7 === 3 ? round($balance / 2, 2) : $balance;
            $byTransfer = $bank !== null && $i % 3 === 1;
            RecordPayment::handle($subscription, $collector, [
                'amount' => number_format($amount, 2, '.', ''),
                'currency' => 'ILS',
                'payment_method' => ($byTransfer ? PaymentMethod::BankTransfer : PaymentMethod::Cash)->value,
                ...($byTransfer ? ['bank_name' => $bank, 'sender_name' => $subscription->full_name, 'reference_number' => 'DEMO-'.(9000 + $i)] : []),
            ]);
        }
    }
}
