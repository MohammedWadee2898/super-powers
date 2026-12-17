<?php

namespace Tests\Feature\Platform;

use App\Enums\PlanFeature;
use App\Enums\PlatformRole;
use App\Enums\TenantStatus;
use App\Enums\UserRole;
use App\Mail\PlatformDigest;
use App\Mail\RenewalReminder;
use App\Models\DailyDigest;
use App\Models\Plan;
use App\Models\PlatformAuditLog;
use App\Models\SignupRequest;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\TenantPlan;
use App\Models\TenantReminder;
use App\Models\User;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use RuntimeException;
use Tests\Feature\ApiV2\CallsApiV2;
use Tests\TestCase;

/**
 * Before a company's end: a reminder per threshold (by email when one is
 * kept, never twice), and its Super Admins see a banner on the website and
 * in API v2 `/me`; after its end the same in its grace. The owners get one
 * digest a day.
 */
class CompanyLifecycleTest extends TestCase
{
    use CallsApiV2;
    use RefreshDatabase;
    use WorksOnThePlatform;

    public function test_a_reminder_goes_once_per_threshold_as_the_end_comes_closer(): void
    {
        Mail::fake();
        config(['platform.reminder_days' => [7, 3, 1]]);
        $this->freezeTime();
        $this->company('north', TenantStatus::Active, ['ends_at' => today()->addDays(10)], 'billing@north.test');
        $this->company('quiet', TenantStatus::Active, ['ends_at' => today()->addDays(10)]);
        $sent = [];

        // The run on day 7 is missed (a stopped scheduler): day 6 still sends the 7-day one.
        foreach ([1, 2, 4, 4, 7, 8, 9, 9, 10] as $day) {
            $this->travelTo(today()->addDays($day)->setTime(9, 10), function () use (&$sent): void {
                $this->artisan('platform:send-reminders')->assertSuccessful();
                $sent = Mail::sent(RenewalReminder::class)->map(fn (RenewalReminder $mail): int => $mail->subscription['days_left'])->all();
            });
        }

        $this->assertSame([6, 3, 1], $sent);
        Mail::assertSent(RenewalReminder::class, fn (RenewalReminder $mail): bool => $mail->hasTo('billing@north.test') && $mail->tenant->id === 'north');
        // Without an email nothing is sent, nor claimed.
        $this->assertSame(0, TenantReminder::query()->where('tenant_id', 'quiet')->count());
        $this->assertSame([1, 3, 7], TenantReminder::query()->where('tenant_id', 'north')->orderBy('days_before')->pluck('days_before')->all());
    }

    public function test_an_email_kept_later_still_gets_the_reminder_due_then(): void
    {
        Mail::fake();
        $this->company('north', TenantStatus::Active, ['ends_at' => today()->addDays(6)]);
        $this->artisan('platform:send-reminders')->assertSuccessful();

        Tenant::query()->find('north')->forceFill(['contact_email' => 'billing@north.test'])->save();
        $this->artisan('platform:send-reminders')->assertSuccessful();

        Mail::assertSent(RenewalReminder::class, fn (RenewalReminder $mail): bool => $mail->hasTo('billing@north.test') && $mail->subscription['days_left'] === 6);
    }

    public function test_a_new_end_date_gets_its_own_reminders_and_closed_companies_none(): void
    {
        Mail::fake();
        config(['platform.reminder_days' => [7]]);
        $this->company('north', TenantStatus::Active, ['ends_at' => today()->addDays(5)], 'billing@north.test');
        $this->company('stopped', TenantStatus::Suspended, ['ends_at' => today()->addDays(5)], 'billing@stopped.test');
        $this->artisan('platform:send-reminders')->assertSuccessful();

        TenantPlan::query()->where('tenant_id', 'north')->update(['ends_at' => today()->addDays(6)]);
        $this->artisan('platform:send-reminders')->assertSuccessful();

        Mail::assertSent(RenewalReminder::class, 2);
        Mail::assertNotSent(RenewalReminder::class, fn (RenewalReminder $mail): bool => $mail->tenant->id === 'stopped');
    }

    public function test_a_reminder_that_could_not_be_sent_is_tried_again_on_the_next_run(): void
    {
        Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('mail server down'));
        $this->company('north', TenantStatus::Active, ['ends_at' => today()->addDay()], 'billing@north.test');

        $this->artisan('platform:send-reminders')->assertFailed();

        $this->assertSame(0, TenantReminder::query()->count());
    }

    public function test_the_super_admins_see_the_banner_on_the_website_and_in_me_while_it_ends_soon_and_in_its_grace(): void
    {
        config(['platform.grace_days' => 5, 'platform.reminder_days' => [7, 3, 1]]);
        $this->freezeTime();
        // The test company is the adopted install: it gets an end only once it is a company like the others.
        Tenant::query()->updateOrCreate(['id' => self::TENANT], ['name' => 'شركة الاختبار', 'status' => TenantStatus::Trial, 'install_defaults' => false]);
        tenancy()->tenant->forceFill(['install_defaults' => false, 'status' => TenantStatus::Trial]);
        TenantPlan::query()->create(['tenant_id' => self::TENANT, 'plan_id' => Plan::factory()->create(['features' => [PlanFeature::MobileApp->value]])->id, 'starts_at' => today()->subMonth(), 'trial_ends_at' => today()->addDays(3)]);
        $admin = User::factory()->create(['role' => UserRole::SuperAdmin]);
        $collector = User::factory()->create(['role' => UserRole::Collector]);

        $this->actingAs($admin)->get('/dashboard')->assertInertia(fn (AssertableInertia $page) => $page->where('platformSubscription', [
            'ends_on' => today()->addDays(3)->toDateString(), 'days_left' => 3, 'state' => 'ending_soon', 'on_trial' => true, 'grace_ends_on' => today()->addDays(8)->toDateString(),
        ]));
        $this->actingAs($collector)->get('/dashboard')->assertInertia(fn (AssertableInertia $page) => $page->where('platformSubscription', null));
        $this->assertSame('ending_soon', $this->me($admin)['subscription']['state']);
        $this->assertNull($this->me($collector)['subscription']);

        // Two days after its end: in its grace, still open.
        $this->travel(5)->days();
        $this->actingAs($admin)->get('/dashboard')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('platformSubscription.state', 'grace')->where('platformSubscription.days_left', -2));
        $this->assertSame(['grace', -2], [$this->me($admin)['subscription']['state'], $this->me($admin)['subscription']['days_left']]);

        // Far from its end: no banner.
        TenantPlan::query()->where('tenant_id', self::TENANT)->update(['trial_ends_at' => today()->addMonth()]);
        // A request finds its company afresh; the test's stays entered, its plan read once.
        tenancy()->tenant->unsetRelation('tenantPlan');
        $this->assertSame('active', $this->me($admin)['subscription']['state']);
    }

    public function test_the_banner_data_survives_the_pages_that_pass_their_own_subscription(): void
    {
        $this->freezeTime();
        Tenant::query()->updateOrCreate(['id' => self::TENANT], ['name' => 'شركة الاختبار', 'status' => TenantStatus::Trial, 'install_defaults' => false]);
        tenancy()->tenant->forceFill(['install_defaults' => false, 'status' => TenantStatus::Trial]);
        TenantPlan::query()->create(['tenant_id' => self::TENANT, 'plan_id' => Plan::factory()->create(['features' => [PlanFeature::MobileApp->value]])->id, 'starts_at' => today()->subMonth(), 'trial_ends_at' => today()->addDays(3)]);
        $admin = User::factory()->create(['role' => UserRole::SuperAdmin]);
        $subscriber = Subscription::factory()->create();

        foreach ([route('subscriptions.edit', $subscriber), route('subscriptions.statement', $subscriber), route('subscriptions.statement.print', ['subscription' => $subscriber->id])] as $url) {
            $this->actingAs($admin)->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
                ->where('platformSubscription.state', 'ending_soon')
                ->where('platformSubscription.days_left', 3)
                ->where('subscription.id', $subscriber->id));
        }
    }

    public function test_the_owners_get_one_digest_a_day_and_the_panel_shows_it(): void
    {
        Mail::fake();
        $this->freezeTime();
        $owner = $this->admin();
        $this->admin(PlatformRole::Support);
        SignupRequest::query()->create(['company_name' => 'كهرباء الجنوب', 'contact_name' => 'سامي', 'phone' => '0599000000']);
        $this->company('north', TenantStatus::Active, ['ends_at' => today()->addDays(2)]);
        $this->company('late', TenantStatus::Suspended, ['ends_at' => today()->subMonth()]);
        PlatformAuditLog::record('company.expired', 'late', ['to' => 'suspended'], $owner);
        PlatformAuditLog::record('company.status', 'north', ['from' => 'suspended', 'to' => 'active'], $owner);
        $this->central()->table('failed_jobs')->insert(['uuid' => 'a', 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => 'x', 'failed_at' => now()]);

        $this->artisan('platform:daily-digest')->assertSuccessful();
        $this->artisan('platform:daily-digest')->expectsOutputToContain('already sent')->assertSuccessful();

        Mail::assertSent(PlatformDigest::class, 1);
        Mail::assertSent(PlatformDigest::class, fn (PlatformDigest $mail): bool => $mail->hasTo($owner->email)
            && $mail->summary['new_requests'][0]['company'] === 'كهرباء الجنوب'
            && $mail->summary['ending'][0]['id'] === 'north'
            && $mail->summary['suspended'] === ['late']
            && $mail->summary['failed_jobs'] === 1);
        $this->assertSame(1, DailyDigest::query()->count());

        $this->signInToThePanel();
        $this->get($this->panel())->assertInertia(fn (AssertableInertia $page) => $page->where('overview.digest.day', today()->toDateString())->where('overview.digest.summary.suspended', ['late']));
    }

    public function test_a_digest_no_owner_could_be_emailed_fails_stays_in_the_panel_and_is_sent_on_the_next_run(): void
    {
        $this->admin();
        Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('mail server down'));

        $this->artisan('platform:daily-digest')->assertFailed();
        // Kept for the panel, not counted as sent.
        $this->assertNull(DailyDigest::query()->sole()->emailed_at);

        // The mail works again.
        Mail::clearResolvedInstances();
        $this->app->forgetInstance('mail.manager');
        Mail::fake();
        $this->artisan('platform:daily-digest')->assertSuccessful();
        $this->artisan('platform:daily-digest')->expectsOutputToContain('already sent')->assertSuccessful();
        Mail::assertSent(PlatformDigest::class, 1);
        $this->assertNotNull(DailyDigest::query()->sole()->emailed_at);
    }

    public function test_the_lifecycle_runs_every_day_without_overlapping(): void
    {
        $events = collect($this->app->make(Schedule::class)->events());

        foreach (['platform:send-reminders' => '10 9 * * *', 'platform:archive-companies' => '0 3 * * *', 'platform:daily-digest' => '40 * * * *'] as $command => $expression) {
            $event = $events->first(fn (Event $event): bool => str_contains($event->command, $command));
            $this->assertSame([$expression, true, true], [$event?->expression, $event?->withoutOverlapping, $event?->onOneServer], $command);
        }
    }

    private function central(): Connection
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }

    /**
     * @return array<string, mixed>
     */
    private function me(User $user): array
    {
        return $this->asApp($user)->getJson('/api/v2/me')->assertOk()->json();
    }

    /**
     * A company record (no database is needed here) with a plan's dates.
     *
     * @param  array<string, mixed>  $plan
     */
    private function company(string $id, TenantStatus $status, array $plan, ?string $email = null): void
    {
        Tenant::query()->create(['id' => $id, 'name' => "شركة {$id}", 'status' => $status, 'contact_email' => $email]);
        TenantPlan::query()->create(['tenant_id' => $id, 'plan_id' => Plan::factory()->create()->id, 'starts_at' => today()->subYear(), ...$plan]);
    }
}
