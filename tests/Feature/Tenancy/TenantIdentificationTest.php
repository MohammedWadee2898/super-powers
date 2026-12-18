<?php

namespace Tests\Feature\Tenancy;

use App\Models\Branch;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\TenantPlan;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Stancl\Tenancy\Database\Models\Domain;
use Stancl\Tenancy\Exceptions\DomainOccupiedByOtherTenantException;
use Tests\TestCase;

/**
 * The company is found by the address the request came to, before
 * anything else; the platform's own domains and unknown addresses open
 * no company.
 */
class TenantIdentificationTest extends TestCase
{
    use MakesCompanies;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->makeCompany('alpha')->createDomain('kahraba-alpha.com');
        // As on a fresh request: no company is entered before the address is looked up.
        tenancy()->end();
    }

    public function test_an_unknown_address_opens_no_company(): void
    {
        $this->get('http://nobody.test/login')->assertNotFound();
        $this->getJson('http://nobody.test/api/mobile/v1/brand')->assertNotFound();

        $this->assertFalse(tenancy()->initialized);
    }

    public function test_the_platform_domains_serve_no_company_page(): void
    {
        config(['tenancy.central_domains' => ['superpowers.test']]);

        // Its /login is the platform's step that sends a visitor on to their company (CompanySignInTest).
        $this->get('http://superpowers.test/login')->assertOk()->assertInertia(fn ($page) => $page->component('Landing/CompanySignIn'));
        $this->get('http://superpowers.test/dashboard')->assertNotFound();
        $this->getJson('http://superpowers.test/api/mobile/v1/brand')->assertNotFound();
        $this->get('http://superpowers.test/up')->assertOk();
        $this->assertFalse(tenancy()->initialized);
    }

    public function test_a_company_answers_on_its_subdomain_and_on_a_full_custom_domain(): void
    {
        $this->get('http://alpha.test/login')->assertOk();
        $this->assertSame('alpha', tenant('id'));

        tenancy()->end();
        $this->get('https://kahraba-alpha.com/login')->assertOk();
        $this->assertSame('alpha', tenant('id'));
        $this->getJson('https://kahraba-alpha.com/api/mobile/v1/brand')->assertOk();
    }

    public function test_a_suspended_company_is_closed_with_a_message_but_keeps_its_data(): void
    {
        Tenant::query()->whereKey('alpha')->update(['status' => 'suspended']);

        $this->get('http://alpha.test/login')->assertForbidden()->assertSee('حساب الشركة موقوف');
        $this->getJson('http://alpha.test/api/mobile/v1/brand')->assertForbidden();
        $this->assertFalse(tenancy()->initialized);
        $this->assertSame(1, Tenant::query()->findOrFail('alpha')->run(fn (): int => User::query()->count()));
    }

    public function test_the_suspended_page_names_the_company_the_reason_and_how_to_renew(): void
    {
        config(['platform.contact' => ['phone' => '0590000000', 'whatsapp' => '970590000001', 'email' => 'billing@example.test']]);
        Tenant::query()->whereKey('alpha')->update(['status' => 'suspended']);

        $this->get('http://alpha.test/login')->assertForbidden()
            ->assertSee(Tenant::query()->findOrFail('alpha')->name)
            ->assertSee('أوقفت إدارة المنصة حساب الشركة')
            ->assertSee('كيف تجدّد اشتراكك')
            ->assertSee('https://wa.me/970590000001', false)
            ->assertSee('billing@example.test');
        // The app's web build lives on the company's address: it gets the same page.
        $this->get('http://alpha.test/app')->assertForbidden()->assertSee('كيف تجدّد اشتراكك');
    }

    public function test_the_suspended_page_says_the_subscription_ended_and_shows_no_contact_when_none_is_set(): void
    {
        config(['platform.contact' => ['phone' => null, 'whatsapp' => null, 'email' => null]]);
        Tenant::query()->whereKey('alpha')->update(['status' => 'suspended']);
        TenantPlan::query()->create(['tenant_id' => 'alpha', 'plan_id' => Plan::factory()->create()->id, 'starts_at' => today()->subYear(), 'ends_at' => today()->subDays(30)]);

        $this->get('http://alpha.test/login')->assertForbidden()
            ->assertSee('انتهى اشتراك الشركة بتاريخ '.today()->subDays(30)->toDateString())
            ->assertDontSee('تواصل مع إدارة المنصة</h2>', false);
    }

    public function test_the_apis_answer_a_suspended_company_with_a_clear_message_and_code(): void
    {
        Tenant::query()->whereKey('alpha')->update(['status' => 'suspended']);

        $this->getJson('http://alpha.test/api/mobile/v1/brand')->assertForbidden()
            ->assertJsonPath('code', 'tenant_suspended')->assertJsonPath('message', 'حساب الشركة موقوف. تواصل مع إدارة المنصة.')
            ->assertJsonStructure(['reason', 'contact' => ['phone', 'whatsapp', 'email']]);
        $this->getJson('http://alpha.test/api/v2/me')->assertStatus(423)
            ->assertJsonPath('code', 'tenant_suspended')->assertJsonPath('company', Tenant::query()->findOrFail('alpha')->name);
    }

    public function test_the_health_check_answers_on_any_address(): void
    {
        $this->get('http://nobody.test/up')->assertOk();
    }

    public function test_a_branch_link_becomes_an_address_of_its_company_and_cannot_be_taken_by_another(): void
    {
        config(['powercollect.branch_domains_enabled' => true]);
        $alpha = Tenant::query()->findOrFail('alpha');
        $alpha->run(fn () => Branch::factory()->create(['domain' => 'north.kahraba-alpha.com', 'domain_enabled' => true]));

        $this->get('https://north.kahraba-alpha.com/login')->assertOk()->assertInertia(fn ($page) => $page->whereNot('branchContext.current', null));
        $this->assertSame('alpha', tenant('id'));

        // Another company cannot claim the address.
        tenancy()->initialize(Tenant::query()->findOrFail(self::TENANT));
        $owner = User::factory()->superAdmin()->create();
        $branch = Branch::factory()->create();
        $this->actingAs($owner)->from('http://localhost/branches')->put('http://localhost/branch-domains/'.$branch->id, ['domain' => 'north.kahraba-alpha.com', 'domain_enabled' => true])
            ->assertSessionHasErrors('domain');
        $this->assertNull($branch->fresh()->domain);

        // Changing or clearing the link frees the old address.
        $alpha->run(fn () => Branch::query()->sole()->forceFill(['domain' => null])->save());
        $this->assertNull($alpha->domains()->where('domain', 'north.kahraba-alpha.com')->first());
    }

    public function test_under_the_platform_domain_a_branch_link_must_be_under_its_company_subdomain(): void
    {
        config(['powercollect.branch_domains_enabled' => true, 'tenancy.subdomain_base' => 'superpowers.test']);
        tenancy()->initialize(Tenant::query()->findOrFail(self::TENANT));
        $owner = User::factory()->superAdmin()->create();
        $branch = Branch::factory()->create();
        $url = 'http://localhost/branch-domains/'.$branch->id;

        $this->actingAs($owner)->from('http://localhost/branches')->put($url, ['domain' => 'admin.superpowers.test', 'domain_enabled' => true])->assertSessionHasErrors('domain');
        $this->put($url, ['domain' => 'superpowers.test', 'domain_enabled' => true])->assertSessionHasErrors('domain');
        $this->put($url, ['domain' => 'north.test.superpowers.test', 'domain_enabled' => true])->assertSessionHasNoErrors();
        $this->assertSame('north.test.superpowers.test', $branch->fresh()->domain);
    }

    public function test_a_branch_link_cannot_be_under_or_above_another_companys_address(): void
    {
        config(['powercollect.branch_domains_enabled' => true]);
        Tenant::query()->findOrFail('alpha')->createDomain('ops.kahraba-beta.com');
        tenancy()->initialize(Tenant::query()->findOrFail(self::TENANT));
        $owner = User::factory()->superAdmin()->create();
        $branch = Branch::factory()->create();
        $url = 'http://localhost/branch-domains/'.$branch->id;

        $this->actingAs($owner)->from('http://localhost/branches')->put($url, ['domain' => 'shop.kahraba-alpha.com', 'domain_enabled' => true])->assertSessionHasErrors('domain');
        $this->put($url, ['domain' => 'kahraba-beta.com', 'domain_enabled' => true])->assertSessionHasErrors('domain');
        $this->put($url, ['domain' => 'north.kahraba-test.com', 'domain_enabled' => true])->assertSessionHasNoErrors();
        $this->assertSame('north.kahraba-test.com', $branch->fresh()->domain);
    }

    public function test_an_address_another_company_took_first_leaves_the_branch_and_its_old_address_as_they_were(): void
    {
        tenancy()->initialize(Tenant::query()->findOrFail(self::TENANT));
        $branch = Branch::factory()->create(['domain' => 'old.kahraba-test.com']);
        // Taken by another company between the form's check and the save.
        Tenant::query()->findOrFail('alpha')->createDomain('new.kahraba-test.com');

        $this->assertThrows(fn () => $branch->forceFill(['domain' => 'new.kahraba-test.com'])->save(), DomainOccupiedByOtherTenantException::class);

        $this->assertSame('old.kahraba-test.com', Branch::query()->findOrFail($branch->id)->domain);
        $this->assertSame(['new.kahraba-test.com' => 'alpha', 'old.kahraba-test.com' => self::TENANT], $this->owners(['old.kahraba-test.com', 'new.kahraba-test.com']));
    }

    public function test_a_branch_that_is_not_saved_lets_its_new_address_go_and_keeps_the_old_one(): void
    {
        tenancy()->initialize(Tenant::query()->findOrFail(self::TENANT));
        $branch = Branch::factory()->create(['domain' => 'old.kahraba-test.com']);

        $this->assertThrows(fn () => $branch->forceFill(['domain' => 'new.kahraba-test.com', 'name' => null])->save(), QueryException::class);

        $this->assertSame(['old.kahraba-test.com' => self::TENANT], $this->owners(['old.kahraba-test.com', 'new.kahraba-test.com']));
    }

    public function test_a_branch_link_whose_address_is_another_companys_cannot_be_sent_again(): void
    {
        config(['powercollect.branch_domains_enabled' => true]);
        Tenant::query()->findOrFail('alpha')->createDomain('north.kahraba-test.com');
        tenancy()->initialize(Tenant::query()->findOrFail(self::TENANT));
        $owner = User::factory()->superAdmin()->create();
        $branch = Branch::factory()->create();
        // As a save from before claims came first left it: the branch holds an address that is another company's.
        Branch::query()->whereKey($branch->id)->update(['domain' => 'north.kahraba-test.com']);

        $this->actingAs($owner)->from('http://localhost/branches')->put('http://localhost/branch-domains/'.$branch->id, ['domain' => 'north.kahraba-test.com', 'domain_enabled' => true])
            ->assertSessionHasErrors('domain');
    }

    /**
     * The company each of the addresses belongs to, by address.
     *
     * @param  list<string>  $domains
     * @return array<string, string>
     */
    private function owners(array $domains): array
    {
        return Domain::query()->whereIn('domain', $domains)->orderBy('domain')->pluck('tenant_id', 'domain')->all();
    }
}
