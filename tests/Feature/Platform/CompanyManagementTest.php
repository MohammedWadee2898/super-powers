<?php

namespace Tests\Feature\Platform;

use App\Enums\PlatformRole;
use App\Enums\ProvisioningStatus;
use App\Enums\SignupRequestStatus;
use App\Enums\TenantStatus;
use App\Enums\UserRole;
use App\Models\CompanyProvisioning;
use App\Models\Plan;
use App\Models\PlatformAuditLog;
use App\Models\SignupRequest;
use App\Models\Tenant;
use App\Models\TenantPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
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
        $this->assertSame([$plan->id, today()->addMonths(12)->toDateString(), today()->addDays(14)->toDateString()], [$tenant->tenantPlan->plan_id, $tenant->tenantPlan->ends_at->toDateString(), $tenant->tenantPlan->trial_ends_at->toDateString()]);
        $this->assertSame([SignupRequestStatus::Converted, 'north'], [$request->fresh()->status, $request->fresh()->tenant_id]);
        $this->assertDatabaseHas('platform_audit_log', ['action' => 'company.created', 'tenant_id' => 'north', 'platform_admin_id' => $owner->id]);

        // Preparing the company entered and left it, which forgets who was signed in, as a fresh request would not.
        $this->actingAs($owner, 'platform');
        $password = null;
        $this->get($this->panel("/provisionings/{$provisioning->id}"))->assertInertia(function (AssertableInertia $page) use (&$password): void {
            $page->where('provisioning.status', 'ready')->where('provisioning.loginUrl', 'http://north.superpowers.test/login')->where('credentials.username', 'owner');
            $password = $page->toArray()['props']['credentials']['password'];
        });
        $this->get($this->panel("/provisionings/{$provisioning->id}"))->assertInertia(fn (AssertableInertia $page) => $page->where('credentials', null)->where('provisioning.credentialsShown', true));
        $this->assertNull($provisioning->fresh()->admin_password);

        // The password shown is the Super Admin's.
        $admin = $tenant->run(fn (): User => User::query()->where('username', 'owner')->sole());
        $this->assertSame(UserRole::SuperAdmin, $admin->role);
        $this->assertTrue(password_verify($password, $admin->getAuthPassword()));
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
        $this->get($this->panel())->assertInertia(fn (AssertableInertia $page) => $page->where('provisionings.0.status', 'failed'));

        // Asked again, the new try takes the code's place.
        $this->post($this->panel('/companies'), ['name' => 'الشرق', 'code' => 'east', 'database_name' => 'missing_db_'.Str::lower(Str::random(6)), 'admin_username' => 'admin', 'admin_name' => 'مدير', 'status' => 'active'])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, CompanyProvisioning::query()->count());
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

        $this->assertSame([['from' => 'active', 'to' => 'suspended'], ['from' => 'suspended', 'to' => 'active']], PlatformAuditLog::query()->where('action', 'company.status')->orderBy('id')->pluck('details')->all());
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
        $this->assertSame(['from' => 'الأساسية الجديدة', 'to' => 'المتقدمة الجديدة', 'ends_at' => '2027-12-31'], PlatformAuditLog::query()->where('action', 'company.plan')->sole()->details);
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
        $this->get($this->panel('/companies/'.self::TENANT))->assertInertia(fn (AssertableInertia $page) => $page->component('Platform/Companies/Show')->where('company.installDefaults', true));
        $this->get($this->panel('/companies/nobody'))->assertNotFound();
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
        $this->beforeApplicationDestroyed(fn () => File::delete(File::glob(sys_get_temp_dir().'/sp-panel-*')));
    }

    private function dropAfterwards(Tenant $tenant): Tenant
    {
        $copy = clone $tenant;
        $this->beforeApplicationDestroyed(fn () => rescue(fn () => $copy->database()->manager()->deleteDatabase($copy)));

        return $tenant;
    }
}
