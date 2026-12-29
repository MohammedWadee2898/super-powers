<?php

namespace Tests\Feature\Platform;

use App\Enums\PlatformRole;
use App\Enums\ProvisioningStatus;
use App\Enums\SignupRequestStatus;
use App\Enums\TenantStatus;
use App\Enums\UserRole;
use App\Jobs\ProvisionCompany;
use App\Models\CompanyProvisioning;
use App\Models\Plan;
use App\Models\PlatformAuditLog;
use App\Models\SignupRequest;
use App\Models\Tenant;
use App\Models\TenantPlan;
use App\Models\User;
use App\Support\Tenancy\TenantProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use RuntimeException;
use Tests\Feature\Tenancy\MakesCompanies;
use Tests\TestCase;

/**
 * The owner makes a company from the panel (prepared by ProvisionCompany,
 * here at once on the sync queue), sees its first sign-in once, and
 * suspends, resumes or moves it to another plan, each audited.
 */
class CompanyManagementTest extends TestCase
{
    use MakesCompanies;
    use RefreshDatabase;
    use WorksOnThePlatform;

    public function test_the_owner_creates_a_company_from_a_request_and_sees_its_sign_in_once(): void
    {
        config(['tenancy.subdomain_base' => 'superpowers.test']);
        $this->companyDatabasesGoToAScratchPlace();
        $plan = Plan::factory()->create(['name' => 'الذهبية']);
        $request = SignupRequest::query()->create(['company_name' => 'كهرباء الشمال', 'contact_name' => 'سامي', 'phone' => '0599000000']);
        $owner = $this->signInToThePanel();

        $this->get($this->panel("/companies/create?request={$request->id}"))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Platform/Companies/Create')
            ->where('fromRequest.company_name', 'كهرباء الشمال')
            ->where('subdomainBase', 'superpowers.test'));

        $response = $this->post($this->panel('/companies'), [
            'name' => 'كهرباء الشمال', 'code' => 'north', 'admin_username' => 'owner', 'admin_name' => 'سامي',
            'plan_id' => $plan->id, 'status' => 'trial', 'trial_days' => 14, 'months' => 12, 'signup_request_id' => $request->id,
        ])->assertSessionHasNoErrors();

        $provisioning = CompanyProvisioning::query()->sole();
        $response->assertRedirect($this->panel("/provisionings/{$provisioning->id}"));
        $tenant = $this->dropAfterwards(Tenant::query()->findOrFail('north'));
        $this->assertSame(ProvisioningStatus::Ready, $provisioning->status);
        $this->assertSame(TenantStatus::Trial, $tenant->status);
        $this->assertTrue($tenant->isActive());
        $this->assertSame(['north.superpowers.test'], $tenant->domains->pluck('domain')->all());
        $this->assertSame([$plan->id, today()->addMonthsNoOverflow(12)->toDateString(), today()->addDays(14)->toDateString()], [$tenant->tenantPlan->plan_id, $tenant->tenantPlan->ends_at->toDateString(), $tenant->tenantPlan->trial_ends_at->toDateString()]);
        $this->assertSame([SignupRequestStatus::Converted, 'north'], [$request->fresh()->status, $request->fresh()->tenant_id]);
        $this->assertDatabaseHas('platform_audit_log', ['action' => 'company.created', 'tenant_id' => 'north', 'platform_admin_id' => $owner->id]);

        // Preparing the company entered and left it, which forgets who was signed in, as a fresh request would not.
        $this->actingAs($owner, 'platform');
        $password = null;
        $this->get($this->panel("/provisionings/{$provisioning->id}"))->assertInertia(function (AssertableInertia $page) use (&$password): void {
            $page->where('provisioning.status', 'ready')->where('provisioning.loginUrl', 'http://north.superpowers.test/login')->where('credentials.username', 'owner');
            $password = $page->toArray()['props']['credentials']['password'];
        });
        // Shown again (another poll, another tab) until the owner says it is copied, then never.
        $this->get($this->panel("/provisionings/{$provisioning->id}"))->assertInertia(fn (AssertableInertia $page) => $page->where('credentials.password', $password));
        $this->post($this->panel("/provisionings/{$provisioning->id}/copied"))->assertRedirect($this->panel("/provisionings/{$provisioning->id}"));
        $this->get($this->panel("/provisionings/{$provisioning->id}"))->assertInertia(fn (AssertableInertia $page) => $page->where('credentials', null)->where('provisioning.credentialsShown', true));
        $this->assertNull($provisioning->fresh()->admin_password);
        $this->assertDatabaseHas('platform_audit_log', ['action' => 'credentials.viewed', 'tenant_id' => 'north', 'platform_admin_id' => $owner->id]);

        // The password shown is the Super Admin's.
        $admin = $tenant->run(fn (): User => User::query()->where('username', 'owner')->sole());
        $this->assertSame(UserRole::SuperAdmin, $admin->role);
        $this->assertTrue(password_verify($password, $admin->getAuthPassword()));
    }

    public function test_a_request_becomes_a_working_company_in_one_press_with_a_whatsapp_welcome(): void
    {
        config(['tenancy.subdomain_base' => 'superpowers.test', 'platform.trial_days' => 10]);
        $this->companyDatabasesGoToAScratchPlace();
        Plan::factory()->create(['sort_order' => 1]);
        $asked = Plan::factory()->create(['sort_order' => 2]);
        $request = SignupRequest::query()->create(['company_name' => 'Nour Power', 'contact_name' => 'سامي', 'phone' => '0599 111 222', 'plan_id' => $asked->id]);
        $this->signInToThePanel();

        // Everything filled in from the request: a free code from its name, the plan it asked for, the configured trial, its phone.
        $form = null;
        $this->get($this->panel("/companies/create?request={$request->id}"))->assertInertia(function (AssertableInertia $page) use (&$form): void {
            $page->where('defaults', ['code' => 'nour-power', 'planId' => $page->toArray()['props']['defaults']['planId'], 'trialDays' => 10])->where('fromRequest.phone', '0599 111 222');
            $form = $page->toArray()['props'];
        });
        $this->assertSame($asked->id, $form['defaults']['planId']);

        $this->post($this->panel('/companies'), [
            'name' => 'Nour Power', 'code' => $form['defaults']['code'], 'admin_username' => 'admin', 'admin_name' => 'سامي', 'plan_id' => $asked->id,
            'status' => 'trial', 'trial_days' => 10, 'contact_phone' => $form['fromRequest']['phone'], 'signup_request_id' => $request->id,
        ])->assertSessionHasNoErrors();

        $tenant = $this->dropAfterwards(Tenant::query()->findOrFail('nour-power'));
        $this->assertSame(['0599 111 222', today()->addDays(10)->toDateString()], [$tenant->contactPhone(), $tenant->tenantPlan->trial_ends_at->toDateString()]);
        $this->assertTrue($tenant->run(fn (): bool => User::query()->where('username', 'admin')->sole()->must_change_password));

        $provisioning = CompanyProvisioning::query()->sole();
        $this->actingAs($this->admin(), 'platform');
        $this->get($this->panel("/provisionings/{$provisioning->id}"))->assertInertia(fn (AssertableInertia $page) => $page->where('provisioning.whatsapp', function (string $link) use ($page): bool {
            $text = rawurldecode(substr($link, strpos($link, '?text=') + 6));

            return str_starts_with($link, 'https://wa.me/970599111222?text=')
                && str_contains($text, 'رابط الدخول: http://nour-power.superpowers.test/login')
                && str_contains($text, 'اسم المستخدم: admin')
                && str_contains($text, 'كلمة المرور المؤقتة: '.$page->toArray()['props']['credentials']['password'])
                && str_contains($text, 'غيّر كلمة المرور عند أول دخول');
        }));
        $this->post($this->panel("/provisionings/{$provisioning->id}/copied"));
        $this->get($this->panel("/provisionings/{$provisioning->id}"))->assertInertia(fn (AssertableInertia $page) => $page->where('provisioning.whatsapp', fn (string $link): bool => ! str_contains(rawurldecode($link), 'كلمة المرور المؤقتة')));

        // Pressed again (another tab): the request is a company already, no second one is made.
        $this->post($this->panel('/companies'), [
            'name' => 'Nour Power', 'code' => 'nour-power-2', 'admin_username' => 'admin', 'admin_name' => 'سامي', 'plan_id' => $asked->id, 'status' => 'trial', 'trial_days' => 10, 'signup_request_id' => $request->id,
        ])->assertSessionHasErrors('signup_request_id');
        $this->assertSame(['nour-power', self::TENANT], Tenant::query()->orderBy('id')->pluck('id')->all());
    }

    public function test_a_request_being_prepared_is_not_made_twice_and_a_suggested_code_skips_taken_ones(): void
    {
        config(['tenancy.subdomain_base' => 'superpowers.test']);
        Queue::fake();
        $request = SignupRequest::query()->create(['company_name' => 'كهرباء', 'contact_name' => 'سامي', 'phone' => '0599000000']);
        $this->signInToThePanel();
        $valid = ['name' => 'كهرباء', 'admin_username' => 'admin', 'admin_name' => 'مدير', 'status' => 'active', 'signup_request_id' => $request->id];

        $this->post($this->panel('/companies'), [...$valid, 'code' => 'first'])->assertSessionHasNoErrors();
        $this->post($this->panel('/companies'), [...$valid, 'code' => 'second'])->assertSessionHasErrors(['signup_request_id' => 'هذا الطلب أصبح شركة أو قيد التجهيز.']);
        $this->assertSame(1, CompanyProvisioning::query()->count());

        // A trial needs a plan, or it would never end.
        $this->post($this->panel('/companies'), [...$valid, 'signup_request_id' => null, 'code' => 'third', 'status' => 'trial', 'trial_days' => 14])->assertSessionHasErrors('plan_id');

        Tenant::query()->create(['id' => 'khrbaaa', 'name' => 'أخرى', 'status' => TenantStatus::Active]);
        $this->get($this->panel("/companies/create?request={$request->id}"))->assertInertia(fn (AssertableInertia $page) => $page->where('defaults.code', 'khrbaaa-2'));
    }

    public function test_a_press_that_loses_the_race_for_a_code_or_a_request_is_told_so_not_given_an_error_page(): void
    {
        config(['tenancy.subdomain_base' => 'superpowers.test']);
        Queue::fake();
        $request = SignupRequest::query()->create(['company_name' => 'كهرباء', 'contact_name' => 'سامي', 'phone' => '0599000000']);
        $this->signInToThePanel();
        $valid = ['name' => 'كهرباء', 'admin_username' => 'admin', 'admin_name' => 'مدير', 'status' => 'active'];
        // The other press gets there between this one's checks and its save.
        $raceWith = fn (array $other) => CompanyProvisioning::creating(function () use ($other): void {
            CompanyProvisioning::flushEventListeners();
            CompanyProvisioning::query()->create(['name' => 'كهرباء', 'admin_username' => 'admin', 'admin_name' => 'مدير', 'company_status' => TenantStatus::Active, ...$other]);
        });

        $raceWith(['tenant_id' => 'same', 'domain' => 'same.superpowers.test']);
        $this->post($this->panel('/companies'), [...$valid, 'code' => 'same'])->assertSessionHasErrors(['code' => 'هذه الشركة قيد التجهيز بالفعل. افتح قائمة الشركات لمتابعتها.']);

        $raceWith(['tenant_id' => 'other', 'domain' => 'other.superpowers.test', 'signup_request_id' => $request->id]);
        $this->post($this->panel('/companies'), [...$valid, 'code' => 'mine', 'signup_request_id' => $request->id])->assertSessionHasErrors('code');

        // The losing press saved nothing and queued nothing (here the other press ran inside its transaction, so it went too).
        $this->assertSame(0, CompanyProvisioning::query()->count());
        Queue::assertNothingPushed();
    }

    public function test_a_request_whose_company_failed_can_be_made_again_under_another_code(): void
    {
        config(['tenancy.subdomain_base' => 'superpowers.test']);
        Queue::fake();
        $request = SignupRequest::query()->create(['company_name' => 'كهرباء', 'contact_name' => 'سامي', 'phone' => '0599000000']);
        CompanyProvisioning::query()->create(['tenant_id' => 'first', 'name' => 'كهرباء', 'domain' => 'first.superpowers.test', 'admin_username' => 'admin', 'admin_name' => 'مدير', 'company_status' => TenantStatus::Active, 'signup_request_id' => $request->id])
            ->forceFill(['status' => ProvisioningStatus::Failed])->save();
        $this->signInToThePanel();

        $this->post($this->panel('/companies'), ['name' => 'كهرباء', 'code' => 'second', 'admin_username' => 'admin', 'admin_name' => 'مدير', 'status' => 'active', 'signup_request_id' => $request->id])
            ->assertSessionHasNoErrors();

        $this->assertSame(['second'], CompanyProvisioning::query()->pluck('tenant_id')->all());
    }

    public function test_a_run_stopped_half_way_undoes_the_company_it_made_and_never_another(): void
    {
        $stopped = $this->provisioning('north');
        $stopped->forceFill(['status' => ProvisioningStatus::Running])->save();
        // Left half made by the run (its record and address; no database is needed here).
        Tenant::query()->create(['id' => 'north', 'name' => 'شركة north', 'status' => TenantStatus::Active, 'provisioning_id' => $stopped->id])->createDomain('north.superpowers.test');
        // A company of the same code that this provisioning did not make (tenants:adopt between).
        $other = $this->provisioning('south');
        $other->forceFill(['status' => ProvisioningStatus::Running])->save();
        Tenant::query()->create(['id' => 'south', 'name' => 'شركة south', 'status' => TenantStatus::Active, 'tenancy_create_database' => false]);

        (new ProvisionCompany($stopped))->failed(new RuntimeException('worker died'));
        (new ProvisionCompany($other))->failed(new RuntimeException('worker died'));

        $this->assertNull(Tenant::query()->find('north'));
        $this->assertDatabaseMissing('domains', ['domain' => 'north.superpowers.test'], config('tenancy.database.central_connection'));
        $this->assertNotNull(Tenant::query()->find('south'));
        $this->assertSame([ProvisioningStatus::Failed, ProvisioningStatus::Failed], [$stopped->fresh()->status, $other->fresh()->status]);
    }

    public function test_the_owner_keeps_a_company_s_phone_and_email(): void
    {
        Tenant::query()->create(['id' => 'north', 'name' => 'شركة north', 'status' => TenantStatus::Active]);
        $this->signInToThePanel();

        $this->put($this->panel('/companies/north/contact'), ['contact_phone' => 'not a phone', 'contact_email' => 'nope'])->assertSessionHasErrors(['contact_phone', 'contact_email']);
        $this->put($this->panel('/companies/north/contact'), ['contact_phone' => '+970 599 000 111', 'contact_email' => 'billing@north.test'])->assertSessionHasNoErrors();

        $this->assertSame(['+970 599 000 111', 'billing@north.test'], [Tenant::query()->find('north')->contactPhone(), Tenant::query()->find('north')->contactEmail()]);
        $this->assertDatabaseHas('platform_audit_log', ['action' => 'company.contact', 'tenant_id' => 'north']);
        $this->get($this->panel('/companies/north'))->assertInertia(fn (AssertableInertia $page) => $page->where('company.contactEmail', 'billing@north.test'));
    }

    public function test_a_company_that_cannot_be_prepared_is_shown_as_failed_and_leaves_nothing_behind(): void
    {
        config(['tenancy.subdomain_base' => 'superpowers.test']);
        $this->signInToThePanel();

        // A database said to be made beforehand that is not there.
        $this->post($this->panel('/companies'), ['name' => 'الشرق', 'code' => 'east', 'database_name' => 'missing_db_'.Str::lower(Str::random(6)), 'admin_username' => 'admin', 'admin_name' => 'مدير', 'status' => 'active'])
            ->assertSessionHasNoErrors();

        $provisioning = CompanyProvisioning::query()->sole();
        $this->assertSame(ProvisioningStatus::Failed, $provisioning->status);
        $this->assertStringContainsString('does not exist', $provisioning->error);
        $this->assertNull(Tenant::query()->find('east'));
        $this->assertDatabaseHas('platform_audit_log', ['action' => 'company.failed', 'tenant_id' => 'east']);
        $this->get($this->panel())->assertInertia(fn (AssertableInertia $page) => $page->where('provisionings.0.status', 'failed'));

        // Asked again, the new try takes the code's place.
        $this->post($this->panel('/companies'), ['name' => 'الشرق', 'code' => 'east', 'database_name' => 'missing_db_'.Str::lower(Str::random(6)), 'admin_username' => 'admin', 'admin_name' => 'مدير', 'status' => 'active'])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, CompanyProvisioning::query()->count());
    }

    public function test_a_second_run_of_the_preparation_neither_makes_a_second_database_nor_overwrites_the_first(): void
    {
        config(['tenancy.subdomain_base' => 'superpowers.test']);
        $this->companyDatabasesGoToAScratchPlace();
        $provisioning = $this->provisioning('north');

        (new ProvisionCompany($provisioning))->handle(app(TenantProvisioner::class));
        $tenant = $this->dropAfterwards(Tenant::query()->findOrFail('north'));
        $password = $provisioning->fresh()->admin_password;
        $this->assertNotNull($password);

        // Run again (a retry, a second worker): nothing is made or changed.
        (new ProvisionCompany($provisioning))->handle(app(TenantProvisioner::class));

        $this->assertSame(['north', self::TENANT], Tenant::query()->orderBy('id')->pluck('id')->all());
        $this->assertSame([ProvisioningStatus::Ready, $password], [$provisioning->fresh()->status, $provisioning->fresh()->admin_password]);
        $this->assertSame(1, PlatformAuditLog::query()->where('action', 'company.created')->count());
        $this->assertSame(['north.superpowers.test'], $tenant->domains->pluck('domain')->all());
    }

    public function test_a_company_whose_plan_or_status_cannot_be_saved_is_undone_not_left_open(): void
    {
        config(['tenancy.subdomain_base' => 'superpowers.test']);
        $this->companyDatabasesGoToAScratchPlace();
        $provisioning = $this->provisioning('north');
        $provisioning->forceFill(['plan_id' => Plan::factory()->create()->id, 'company_status' => TenantStatus::Trial])->save();
        TenantPlan::creating(fn () => throw new RuntimeException('The plan could not be saved.'));

        (new ProvisionCompany($provisioning))->handle(app(TenantProvisioner::class));

        $this->assertNull(Tenant::query()->find('north'));
        $this->assertDatabaseMissing('domains', ['domain' => 'north.superpowers.test'], config('tenancy.database.central_connection'));
        $this->assertFalse((new Tenant)->forceFill(['id' => 'north'])->database()->manager()->databaseExists(config('tenancy.database.prefix').'north'));
        $this->assertSame([ProvisioningStatus::Failed, 'The plan could not be saved.', null], [$provisioning->fresh()->status, $provisioning->fresh()->error, $provisioning->fresh()->admin_password]);
        $this->assertTrue(PlatformAuditLog::query()->where('action', 'company.failed')->where('tenant_id', 'north')->exists());
    }

    public function test_a_run_already_under_way_is_left_to_itself(): void
    {
        $provisioning = $this->provisioning('north');
        $provisioning->forceFill(['status' => ProvisioningStatus::Running])->save();

        (new ProvisionCompany($provisioning))->handle(app(TenantProvisioner::class));

        $this->assertNull(Tenant::query()->find('north'));
        $this->assertSame(ProvisioningStatus::Running, $provisioning->fresh()->status);
    }

    public function test_a_company_is_queued_for_preparation_only_once(): void
    {
        Queue::fake();
        $provisioning = $this->provisioning('north');

        ProvisionCompany::dispatch($provisioning);
        ProvisionCompany::dispatch($provisioning);

        Queue::assertPushed(ProvisionCompany::class, 1);
    }

    public function test_a_company_made_at_a_month_s_end_ends_on_the_last_day_of_a_shorter_month(): void
    {
        $this->travelTo(Carbon::parse('2027-01-31 12:00:00'));
        config(['tenancy.subdomain_base' => 'superpowers.test']);
        Queue::fake();
        $plan = Plan::factory()->create();
        $this->signInToThePanel();

        $this->post($this->panel('/companies'), ['name' => 'شركة', 'code' => 'north', 'admin_username' => 'owner', 'admin_name' => 'سامي', 'plan_id' => $plan->id, 'status' => 'active', 'months' => 1])->assertSessionHasNoErrors();

        // February 28, not March 3.
        $this->assertSame('2027-02-28', CompanyProvisioning::query()->sole()->ends_at->toDateString());
    }

    public function test_a_run_stopped_by_its_timeout_is_shown_as_failed_but_a_finished_one_stays_ready(): void
    {
        $stopped = $this->provisioning('north');
        $stopped->forceFill(['status' => ProvisioningStatus::Running])->save();
        $finished = $this->provisioning('south');
        $finished->forceFill(['status' => ProvisioningStatus::Ready])->save();

        (new ProvisionCompany($stopped))->failed(new RuntimeException('timed out'));
        (new ProvisionCompany($finished))->failed(new RuntimeException('timed out'));

        $this->assertSame([ProvisioningStatus::Failed, 'timed out'], [$stopped->fresh()->status, $stopped->fresh()->error]);
        $this->assertSame(ProvisioningStatus::Ready, $finished->fresh()->status);
    }

    public function test_a_new_company_needs_a_free_code_and_address(): void
    {
        config(['tenancy.subdomain_base' => 'superpowers.test']);
        $this->signInToThePanel();
        $valid = ['name' => 'شركة', 'admin_username' => 'admin', 'admin_name' => 'مدير', 'status' => 'active'];

        $this->post($this->panel('/companies'), [])->assertSessionHasErrors(['name' => 'حقل اسم الشركة مطلوب.', 'code', 'admin_username', 'admin_name', 'status']);
        $this->post($this->panel('/companies'), [...$valid, 'code' => self::TENANT])->assertSessionHasErrors(['code' => 'قيمة حقل رمز الشركة مُستخدمة من قبل.']);
        $this->post($this->panel('/companies'), [...$valid, 'code' => 'North Power'])->assertSessionHasErrors('code');
        $this->post($this->panel('/companies'), [...$valid, 'code' => 'fresh', 'domain' => 'company.test'])->assertSessionHasErrors(['domain' => 'العنوان company.test مستخدم.']);
        $this->post($this->panel('/companies'), [...$valid, 'code' => 'fresh', 'domain' => 'superpowers.test'])->assertSessionHasErrors('domain');
        $this->post($this->panel('/companies'), [...$valid, 'code' => 'fresh', 'status' => 'trial'])->assertSessionHasErrors('trial_days');

        $this->assertSame(0, CompanyProvisioning::query()->count());
    }

    public function test_the_owner_suspends_and_resumes_a_company_and_both_are_audited(): void
    {
        $this->makeCompany('alpha');
        $this->signInToThePanel();

        $this->put($this->panel('/companies/alpha/status'), ['status' => 'suspended'])->assertSessionHasNoErrors();
        $this->assertSame(TenantStatus::Suspended, Tenant::query()->findOrFail('alpha')->status);
        $this->get('http://alpha.test/login')->assertForbidden();

        $this->put($this->panel('/companies/alpha/status'), ['status' => 'active'])->assertSessionHasNoErrors();
        $this->get('http://alpha.test/login')->assertOk();

        $this->assertSameJson([['from' => 'active', 'to' => 'suspended'], ['from' => 'suspended', 'to' => 'active']], PlatformAuditLog::query()->where('action', 'company.status')->orderBy('id')->pluck('details')->all());
    }

    public function test_a_cancelled_company_is_closed_and_a_trial_one_is_open(): void
    {
        $this->makeCompany('alpha', ['status' => TenantStatus::Cancelled]);
        $this->makeCompany('beta', ['status' => TenantStatus::Trial]);
        $this->leaveTheCompany();

        $this->get('http://alpha.test/login')->assertForbidden();
        $this->get('http://beta.test/login')->assertOk();
        $this->assertSame(['beta', self::TENANT], Tenant::query()->active()->orderBy('id')->pluck('id')->all());
    }

    public function test_finance_moves_a_company_to_another_plan_but_cannot_suspend_it(): void
    {
        $from = Plan::factory()->create(['name' => 'الأساسية الجديدة']);
        $to = Plan::factory()->create(['name' => 'المتقدمة الجديدة']);
        TenantPlan::query()->create(['tenant_id' => self::TENANT, 'plan_id' => $from->id, 'starts_at' => today()]);
        $this->signInToThePanel(PlatformRole::Finance);

        $this->put($this->panel('/companies/'.self::TENANT.'/plan'), ['plan_id' => $to->id, 'starts_at' => '2027-01-01', 'ends_at' => '2027-12-31'])->assertSessionHasNoErrors();
        $this->put($this->panel('/companies/'.self::TENANT.'/status'), ['status' => 'suspended'])->assertForbidden();

        $this->assertSame([$to->id, '2027-12-31'], [TenantPlan::query()->sole()->plan_id, TenantPlan::query()->sole()->ends_at->toDateString()]);
        $this->assertSameJson(['from' => 'الأساسية الجديدة', 'to' => 'المتقدمة الجديدة', 'ends_at' => '2027-12-31'], PlatformAuditLog::query()->where('action', 'company.plan')->sole()->details);
        $this->assertSame(TenantStatus::Active, Tenant::query()->findOrFail(self::TENANT)->status);
    }

    public function test_taking_a_company_off_its_plan_removes_its_limits(): void
    {
        TenantPlan::query()->create(['tenant_id' => self::TENANT, 'plan_id' => Plan::factory()->create()->id, 'starts_at' => today()]);
        $this->signInToThePanel();

        $this->put($this->panel('/companies/'.self::TENANT.'/plan'), ['plan_id' => null])->assertSessionHasNoErrors();

        $this->assertSame(0, TenantPlan::query()->count());
    }

    public function test_the_companies_list_and_a_company_page(): void
    {
        $this->signInToThePanel(PlatformRole::Support);

        $this->get($this->panel())->assertInertia(fn (AssertableInertia $page) => $page->component('Platform/Companies/Index')->where('companies.0.id', self::TENANT)->where('companies.0.domain', 'localhost'));
        // Support reads no audit lines (they carry addresses); the owner does.
        $this->get($this->panel('/companies/'.self::TENANT))->assertInertia(fn (AssertableInertia $page) => $page->component('Platform/Companies/Show')->where('company.installDefaults', true)->where('audit', null));
        $this->get($this->panel('/companies/nobody'))->assertNotFound();
    }

    private function provisioning(string $code): CompanyProvisioning
    {
        return CompanyProvisioning::query()->create([
            'tenant_id' => $code, 'name' => "شركة {$code}", 'domain' => "{$code}.superpowers.test", 'admin_username' => 'admin', 'admin_name' => 'مدير', 'company_status' => TenantStatus::Active,
        ]);
    }

    public function test_the_owner_reads_a_companys_audit_lines_on_its_page(): void
    {
        $owner = $this->signInToThePanel();
        PlatformAuditLog::record('company.status', self::TENANT, ['from' => 'active', 'to' => 'suspended'], $owner);

        $this->get($this->panel('/companies/'.self::TENANT))->assertInertia(fn (AssertableInertia $page) => $page->where('audit.0.action', 'company.status'));
    }

    /**
     * A new company's database is made under a name no other run uses, and removed afterwards.
     */
    private function companyDatabasesGoToAScratchPlace(): void
    {
        $prefix = $this->companiesUseSqlite()
            ? sys_get_temp_dir().'/sp-panel-'.Str::lower(Str::random(6)).'-'
            : DB::connection(config('tenancy.database.central_connection'))->getDatabaseName().'_'.Str::lower(Str::random(6)).'_';
        config(['tenancy.database.prefix' => $prefix]);
        $this->beforeApplicationDestroyed(fn () => File::delete(File::glob($prefix.'*')));
    }

    private function dropAfterwards(Tenant $tenant): Tenant
    {
        $copy = clone $tenant;
        $this->beforeApplicationDestroyed(fn () => rescue(fn () => $copy->database()->manager()->deleteDatabase($copy)));

        return $tenant;
    }
}
