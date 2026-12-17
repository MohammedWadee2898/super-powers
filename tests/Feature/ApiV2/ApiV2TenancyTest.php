<?php

namespace Tests\Feature\ApiV2;

use App\Enums\PermissionKey;
use App\Models\MobileAccessToken;
use App\Models\Permission;
use App\Models\Subscription;
use App\Models\SubscriptionTransaction;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Tenancy\MakesCompanies;
use Tests\TestCase;

/**
 * API v2 across companies: the company code is turned into an address on
 * the platform's domain, the host alone picks the company, a token works
 * only in its own company and no data crosses.
 */
class ApiV2TenancyTest extends TestCase
{
    use CallsApiV2;
    use MakesCompanies;
    use RefreshDatabase;

    private Tenant $alpha;

    private Tenant $beta;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alpha = $this->makeCompany('alpha');
        $this->beta = $this->makeCompany('beta');
    }

    public function test_a_token_from_one_company_is_useless_on_another_and_data_never_crosses(): void
    {
        [$token, $alphaSubscription] = $this->alpha->run(function (): array {
            $collector = User::factory()->create(['name' => 'جامع ألفا']);
            $collector->permissions()->sync(Permission::idsFor([PermissionKey::RecordCollections, PermissionKey::RecordCashPayments, PermissionKey::ViewSubscriptions]));
            $subscription = Subscription::factory()->create(['branch_id' => $collector->branch_id]);
            SubscriptionTransaction::factory()->for($subscription)->create(['amount' => '50.00']);

            return [MobileAccessToken::issue($collector), $subscription->id];
        });
        $this->beta->run(fn () => User::factory()->count(3)->create());

        $this->asApp()->withToken($token)->getJson('http://alpha.test/api/v2/me')->assertOk()->assertJsonPath('user.name', 'جامع ألفا');
        $this->getJson("http://alpha.test/api/v2/subscriptions/{$alphaSubscription}")->assertOk();

        $this->getJson('http://beta.test/api/v2/me')->assertUnauthorized()->assertJsonPath('code', 'unauthenticated');
        $this->getJson("http://beta.test/api/v2/subscriptions/{$alphaSubscription}")->assertUnauthorized();
        $this->postJson("http://beta.test/api/v2/subscriptions/{$alphaSubscription}/payments", [
            'operation_id' => $this->operationId(), 'collector_confirmed' => true, 'amount' => '5', 'currency' => 'ILS', 'payment_method' => 'cash',
        ])->assertUnauthorized();

        $this->assertSame(0, $this->beta->run(fn (): int => SubscriptionTransaction::query()->count() + MobileAccessToken::query()->count()));
    }

    public function test_the_daily_administration_reads_its_own_company_only(): void
    {
        $manager = fn (): User => tap(User::factory()->create(), fn (User $user) => $user->permissions()->sync(Permission::idsFor([
            PermissionKey::ViewSubscriptions, PermissionKey::ViewCollections, PermissionKey::ViewDebtAging, PermissionKey::ViewDisconnections,
        ])));
        [$token, $subscriptionId] = $this->alpha->run(function () use ($manager): array {
            $user = $manager();
            $subscription = Subscription::factory()->create(['branch_id' => $user->branch_id]);
            SubscriptionTransaction::factory()->for($subscription)->create(['amount' => '50.00']);

            return [MobileAccessToken::issue($user), $subscription->id];
        });
        $this->beta->run(function () use ($manager): void {
            $user = $manager();
            foreach (range(1, 3) as $ignored) {
                SubscriptionTransaction::factory()->for(Subscription::factory()->create(['branch_id' => $user->branch_id]))->create(['amount' => '999.00']);
            }
        });

        $this->asApp()->withToken($token)->getJson('http://alpha.test/api/v2/ledger?period=all')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('totals.charged', '50.00');
        $this->getJson('http://alpha.test/api/v2/receivables')->assertOk()->assertJsonPath('summary.total', '50.00');
        $this->getJson("http://alpha.test/api/v2/subscriptions/{$subscriptionId}/statement")->assertOk()->assertJsonPath('summary.balance', '50.00');
        foreach (['/dashboard', '/ledger', '/receivables', '/disconnection-lists', "/subscriptions/{$subscriptionId}/statement", '/notifications'] as $path) {
            $this->getJson("http://beta.test/api/v2{$path}")->assertUnauthorized();
        }
        $this->patchJson("http://beta.test/api/v2/subscriptions/{$subscriptionId}/phone", ['operation_id' => $this->operationId(), 'phone' => '0599000111'])->assertUnauthorized();
    }

    public function test_signing_in_happens_in_the_company_the_address_names(): void
    {
        $this->alpha->run(fn () => User::factory()->create(['username' => 'sara', 'password' => 'alpha-pass']));
        $this->beta->run(fn () => User::factory()->create(['username' => 'sara', 'password' => 'beta-pass']));

        $this->asApp()->postJson('http://beta.test/api/v2/auth/login', ['username' => 'sara', 'password' => 'alpha-pass'])->assertUnprocessable()->assertJsonPath('code', 'invalid_credentials');
        $token = $this->postJson('http://alpha.test/api/v2/auth/login', ['username' => 'sara', 'password' => 'alpha-pass'])->assertOk()->json('token');

        $this->withToken($token)->getJson('http://beta.test/api/v2/me')->assertUnauthorized();
        $this->assertSame(1, $this->alpha->run(fn (): int => MobileAccessToken::query()->count()));
    }

    public function test_a_suspended_company_answers_tenant_suspended(): void
    {
        $token = $this->beta->run(fn (): string => MobileAccessToken::issue(User::factory()->create()));
        $this->beta->update(['status' => 'suspended']);

        $this->asApp()->withToken($token)->getJson('http://beta.test/api/v2/me')->assertStatus(423)
            ->assertJsonPath('code', 'tenant_suspended')->assertJsonPath('message', 'حساب الشركة موقوف. تواصل مع إدارة المنصة.');
        $this->getJson('http://beta.test/api/v2/subscriptions')->assertStatus(423)->assertJsonPath('code', 'tenant_suspended');
        $this->getJson('http://beta.test/api/mobile/v1/brand')->assertForbidden();
    }

    public function test_a_suspended_company_still_answers_what_the_app_needs_to_show_the_suspension(): void
    {
        $token = $this->beta->run(fn (): string => MobileAccessToken::issue(User::factory()->create()));
        $this->beta->update(['status' => 'suspended']);

        $this->asApp()->getJson('http://beta.test/api/v2/brand')->assertOk();
        $this->getJson('http://beta.test/api/v2/app/version')->assertOk();
        $this->withToken($token)->postJson('http://beta.test/api/v2/auth/logout')->assertSuccessful();
    }

    public function test_the_company_code_is_resolved_on_the_platform_domain_only(): void
    {
        config(['tenancy.central_domains' => ['superpowers.test']]);
        Route::group([], base_path('routes/central.php'));
        $this->beta->update(['status' => 'suspended']);

        $this->asApp()->getJson('http://superpowers.test/api/v2/tenants/resolve?code=alpha')->assertOk()->assertExactJson([
            'code' => 'alpha', 'name' => 'شركة alpha', 'status' => 'active',
            'api_base_url' => 'http://alpha.test/api/v2', 'web_url' => 'http://alpha.test', 'brand_url' => 'http://alpha.test/api/v2/brand',
        ]);
        $this->getJson('http://superpowers.test/api/v2/tenants/resolve?code=beta')->assertOk()->assertExactJson(['code' => 'beta', 'status' => 'suspended']);
        // Any closed company says the same, an archived one too: the app then says "contact your company".
        $this->beta->update(['status' => 'archived']);
        $this->getJson('http://superpowers.test/api/v2/tenants/resolve?code=beta')->assertOk()->assertExactJson(['code' => 'beta', 'status' => 'suspended']);
        $this->getJson('http://superpowers.test/api/v2/tenants/resolve?code=nobody')->assertNotFound()->assertJsonPath('code', 'not_found');
        $this->getJson('http://superpowers.test/api/v2/tenants/resolve?code=Bad%20Code')->assertUnprocessable()->assertJsonPath('errors.code.0', 'رمز الشركة غير صحيح.');
        $this->getJson('http://alpha.test/api/v2/tenants/resolve?code=beta')->assertNotFound();
    }

    public function test_the_resolved_address_comes_from_configuration_not_the_request(): void
    {
        config(['tenancy.central_domains' => ['superpowers.test'], 'app.url' => 'https://superpowers.test']);
        Route::group([], base_path('routes/central.php'));

        // As a TLS-terminating proxy forwards it: plain http, on an inner port.
        $this->asApp()->getJson('http://superpowers.test:8080/api/v2/tenants/resolve?code=alpha')
            ->assertOk()->assertJsonPath('api_base_url', 'https://alpha.test/api/v2')->assertJsonPath('web_url', 'https://alpha.test');

        config(['app.url' => 'http://superpowers.test']);
        $this->app['env'] = 'production';
        $this->getJson('http://superpowers.test/api/v2/tenants/resolve?code=alpha')->assertOk()->assertJsonPath('api_base_url', 'https://alpha.test/api/v2');
    }
}
