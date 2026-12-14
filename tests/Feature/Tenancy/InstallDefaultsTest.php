<?php

namespace Tests\Feature\Tenancy;

use App\Models\SmsSetting;
use App\Support\Branding\Brand;
use App\Support\Messaging\SmsGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The server's own SMS account and default identity (APP_NAME and
 * resources/brand/default.json) are the adopted install's: the test company
 * here. A company created on the platform never sends on that account nor
 * shows that name or logo.
 */
class InstallDefaultsTest extends TestCase
{
    use MakesCompanies;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.sms.driver' => 'http', 'services.sms.http.url' => 'https://sms.example.test/send', 'services.sms.http.success_match' => 'OK']);
        Http::fake(['sms.example.test/*' => Http::response('OK')]);
    }

    public function test_a_created_company_without_its_own_sms_settings_sends_nothing_on_the_server_account(): void
    {
        $alpha = $this->makeCompany('alpha');

        $delivers = $alpha->run(function (): bool {
            app(SmsGateway::class)->send('0599111111', 'رسالة');

            return app(SmsGateway::class)->deliversMessages();
        });

        $this->assertFalse($delivers);
        Http::assertNothingSent();
    }

    public function test_a_created_company_sends_through_its_own_sms_settings(): void
    {
        $alpha = $this->makeCompany('alpha');

        $delivers = $alpha->run(function (): bool {
            SmsSetting::factory()->create(['enabled' => true, 'url' => 'https://sms.alpha.test/send']);

            return app(SmsGateway::class)->deliversMessages();
        });

        $this->assertTrue($delivers);
    }

    public function test_the_adopted_company_and_the_platform_keep_the_server_account(): void
    {
        app(SmsGateway::class)->send('0599111111', 'رسالة');
        $this->assertTrue(app(SmsGateway::class)->deliversMessages());

        tenancy()->end();
        $this->assertTrue(app(SmsGateway::class)->deliversMessages());
        Http::assertSentCount(1);
    }

    public function test_a_created_company_shows_its_own_name_and_a_neutral_mark_until_it_sets_its_identity(): void
    {
        $this->makeCompany('alpha');

        $this->get('http://alpha.test/login')->assertOk()->assertInertia(fn ($page) => $page
            ->where('appName', 'شركة alpha')
            ->where('brand.name', 'شركة alpha')
            ->where('brand.shortName', 'شركة alpha')
            ->where('brand.tagline', null)
            ->where('brand.logos.main', Brand::NEUTRAL_LOGO)
            ->where('brand.logos.print', Brand::NEUTRAL_LOGO)
            ->where('brand.logos.icon', Brand::NEUTRAL_LOGO));

        $mobile = $this->getJson('http://alpha.test/api/mobile/v1/brand')->assertOk();
        $this->assertSame('شركة alpha', $mobile->json('company.name'));
        $this->assertSame('http://alpha.test'.Brand::NEUTRAL_LOGO, $mobile->json('logos.light'));
    }

    public function test_the_adopted_company_looks_as_it_did(): void
    {
        $shipped = json_decode((string) file_get_contents(resource_path('brand/default.json')), true);

        $this->get('http://localhost/login')->assertOk()->assertInertia(fn ($page) => $page
            ->where('appName', config('app.name'))
            ->where('brand.name', $shipped['company']['name'])
            ->where('brand.logos.main', $shipped['logos']['main']));
    }
}
