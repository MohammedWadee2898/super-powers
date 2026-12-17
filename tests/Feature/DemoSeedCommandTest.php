<?php

namespace Tests\Feature;

use App\Enums\MeterReadingStatus;
use App\Models\Branch;
use App\Models\MeterReading;
use App\Models\Subscription;
use App\Models\SubscriptionTransaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DemoSeedCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_builds_a_demo_company_whose_numbers_add_up(): void
    {
        $this->artisan('demo:seed', ['company' => tenant()->getTenantKey(), '--password' => 'Demo-Pass-123'])->assertSuccessful();

        $this->assertSame(2, Branch::query()->count());
        $this->assertSame(60, Subscription::query()->count());
        $this->assertSame(30, Subscription::query()->where('branch_id', Branch::query()->orderBy('id')->value('id'))->count());
        $this->assertSame(56, MeterReading::query()->where('status', MeterReadingStatus::Approved)->count());
        $this->assertTrue(User::query()->where('username', 'manager.north')->sole()->permissions()->where('key', 'meter_readings.approve')->exists());

        $charged = SubscriptionTransaction::query()->where('type', SubscriptionTransaction::TYPE_METER_READING)->sum('amount');
        $paid = -1 * SubscriptionTransaction::query()->where('type', SubscriptionTransaction::TYPE_PAYMENT)->sum('amount');
        $opening = SubscriptionTransaction::query()->where('type', SubscriptionTransaction::TYPE_INVOICE)->sum('amount');
        $this->assertGreaterThan(0, $paid);
        $this->assertEqualsWithDelta($charged + $opening - $paid, (float) SubscriptionTransaction::query()->sum('amount'), 0.001);
    }

    public function test_it_signs_every_demo_user_in_with_the_given_password(): void
    {
        $this->artisan('demo:seed', ['company' => tenant()->getTenantKey(), '--password' => 'Demo-Pass-123'])->assertSuccessful();

        $this->assertSame(8, User::query()->where('username', '!=', 'admin')->count());
        $this->assertTrue(Hash::check('Demo-Pass-123', User::query()->where('username', 'reader.south')->value('password')));
    }

    public function test_it_refuses_a_company_that_already_has_subscribers(): void
    {
        $this->artisan('demo:seed', ['company' => tenant()->getTenantKey()])->assertSuccessful();

        $this->artisan('demo:seed', ['company' => tenant()->getTenantKey()])->assertFailed();
        $this->assertSame(60, Subscription::query()->count());
    }

    public function test_it_refuses_an_unknown_company(): void
    {
        $this->artisan('demo:seed', ['company' => 'no-such-company'])->assertFailed();
    }
}
