<?php

namespace Tests\Feature\Tenancy;

use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

        $this->get('http://superpowers.test/login')->assertNotFound();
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
        $this->put($url, ['domain' => 'north.test.superpowers.test', 'domain_enabled' => true])->assertSessionHasNoErrors();
        $this->assertSame('north.test.superpowers.test', $branch->fresh()->domain);
    }
}
