<?php

namespace Tests\Feature\Platform;

use App\Enums\TenantStatus;
use App\Models\Tenant;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * The landing page's «sign in» on the platform's domain: a company code
 * sends the visitor to that company's own sign-in; nothing lists companies.
 */
class CompanySignInTest extends TestCase
{
    use RefreshDatabase;
    use WorksOnThePlatform;

    public function test_a_company_code_leads_to_the_company_sign_in(): void
    {
        $this->leaveTheCompany();

        $this->get(self::PLATFORM.'/login')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('Landing/CompanySignIn')->missing('companies'));
        $this->post(self::PLATFORM.'/login', ['code' => ' TEST '])->assertRedirect('http://localhost/login');
        $this->withHeaders(['X-Inertia' => 'true'])->post(self::PLATFORM.'/login', ['code' => 'test'])
            ->assertStatus(409)->assertHeader('X-Inertia-Location', 'http://localhost/login');
    }

    public function test_in_production_the_company_is_reached_over_https_on_its_main_address(): void
    {
        Tenant::query()->findOrFail(self::TENANT)->createDomain('www.kahraba-test.com');
        $this->app['env'] = 'production';
        // Laravel skips the CSRF check only in the testing environment.
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $this->leaveTheCompany();

        $this->post(self::PLATFORM.'/login', ['code' => 'test'])->assertRedirect('https://localhost/login');
    }

    public function test_an_unknown_or_malformed_code_is_refused_kindly(): void
    {
        $this->leaveTheCompany();

        $this->from(self::PLATFORM.'/login')->post(self::PLATFORM.'/login', ['code' => 'nobody'])
            ->assertRedirect(self::PLATFORM.'/login')
            ->assertSessionHasErrors(['code' => 'لم نجد شركة بهذا الرمز. تأكد منه أو اسأل مدير شركتك.']);
        $this->post(self::PLATFORM.'/login', ['code' => '../admin'])->assertSessionHasErrors(['code' => 'رمز الشركة حروف إنجليزية صغيرة وأرقام وشرطات.']);
        $this->post(self::PLATFORM.'/login', [])->assertSessionHasErrors('code');
    }

    public function test_a_suspended_company_still_leads_to_its_own_page_which_says_so(): void
    {
        Tenant::query()->whereKey(self::TENANT)->update(['status' => TenantStatus::Suspended->value]);
        $this->leaveTheCompany();

        $this->post(self::PLATFORM.'/login', ['code' => 'test'])->assertRedirect('http://localhost/login');
        $this->get('http://localhost/login')->assertForbidden();
    }

    public function test_tries_from_one_address_are_limited(): void
    {
        $this->leaveTheCompany();

        for ($try = 0; $try < 10; $try++) {
            $this->post(self::PLATFORM.'/login', ['code' => "guess{$try}"]);
        }

        $this->post(self::PLATFORM.'/login', ['code' => 'test'])->assertTooManyRequests();
    }
}
