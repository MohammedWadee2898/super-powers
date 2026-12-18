<?php

namespace Tests\Feature\Settings;

use App\Enums\MessageStatus;
use App\Jobs\SendSubscriptionMessage;
use App\Models\SmsSetting;
use App\Models\SubscriptionMessage;
use App\Models\User;
use App\Support\Messaging\HttpSmsGateway;
use App\Support\Messaging\ProviderUrlGuard;
use App\Support\Messaging\SmsDeliveryFailed;
use App\Support\Messaging\SmsGateway;
use App\Support\Messaging\SmsGatewayFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Vite;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The SMS provider set up from the dashboard: only the Super Admin sees and
 * changes it, its secrets stay encrypted and never reach the page, and once
 * on it is the gateway every message goes out through.
 */
class SmsSettingTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = User::factory()->superAdmin()->create();
        config(['services.sms.driver' => 'log']);
        Http::preventStrayRequests();
    }

    public function test_only_the_super_admin_sets_up_the_provider(): void
    {
        $branchAdmin = User::factory()->branchAdmin()->create();

        $this->actingAs($branchAdmin)->get(route('settings.sms.edit'))->assertForbidden();
        $this->actingAs($branchAdmin)->put(route('settings.sms.update'), $this->form())->assertForbidden();
        $this->actingAs($branchAdmin)->post(route('settings.sms.test'), $this->form(['test_phone' => '0599123456', 'test_message' => 'x']))->assertForbidden();

        $this->actingAs($this->superAdmin)->get(route('settings.sms.edit'))
            ->assertInertia(fn ($page) => $page
                ->component('Settings/Sms')
                ->where('setting.isSaved', false)
                ->where('setting.to_param', 'to')
                ->where('delivery.delivers', false)
                ->where('delivery.source', 'none'));
    }

    public function test_a_local_vite_preview_does_not_send_ssr_requests_during_provider_tests(): void
    {
        $hotFile = tempnam(sys_get_temp_dir(), 'sms-ssr-');
        file_put_contents($hotFile, 'http://127.0.0.1:5176');
        Vite::useHotFile($hotFile);

        try {
            $this->actingAs($this->superAdmin)->get(route('settings.sms.edit'))
                ->assertInertia(fn ($page) => $page->component('Settings/Sms'));
            Http::assertNothingSent();
        } finally {
            unlink($hotFile);
        }
    }

    public function test_the_password_is_kept_encrypted_and_never_sent_back_to_the_page(): void
    {
        $this->actingAs($this->superAdmin)->put(route('settings.sms.update'), $this->form(['password' => 'top-secret']))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'sms-settings-updated');

        $this->assertSame('top-secret', SmsSetting::query()->sole()->password);
        $this->assertStringNotContainsString('top-secret', (string) DB::table('sms_settings')->value('password'));

        // Left blank, the saved password stays; the page only learns that one is saved.
        $this->put(route('settings.sms.update'), $this->form(['sender' => 'AF-New']))->assertSessionHasNoErrors();
        $this->assertSame(['top-secret', 'AF-New'], [SmsSetting::query()->sole()->password, SmsSetting::query()->sole()->sender]);

        $response = $this->get(route('settings.sms.edit'))
            ->assertInertia(fn ($page) => $page->where('setting.hasPassword', true)->where('setting.updatedByName', $this->superAdmin->name)->missing('setting.password'));
        $this->assertStringNotContainsString('top-secret', $response->getContent());

        $this->put(route('settings.sms.update'), $this->form(['clear_password' => true]))->assertSessionHasNoErrors();
        $this->assertNull(SmsSetting::query()->sole()->password);
    }

    public function test_the_provider_is_turned_on_only_with_its_address_and_valid_field_names(): void
    {
        $this->actingAs($this->superAdmin)
            ->put(route('settings.sms.update'), $this->form(['url' => '', 'sender_param' => 'from name', 'message_param' => 'to']))
            ->assertSessionHasErrors(['url', 'sender_param', 'message_param']);

        $this->put(route('settings.sms.update'), $this->form(['enabled' => false, 'url' => '']))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'sms-settings-updated-off');
    }

    public function test_messages_go_out_through_the_dashboards_provider_while_it_is_on(): void
    {
        SmsSetting::factory()->create(['success_match' => 'OK', 'extra_params' => 'type=unicode']);
        Http::fake(['https://sms.example.ps/api/send' => Http::response('OK:1')]);
        $message = SubscriptionMessage::factory()->create(['phone' => '0599123456', 'body' => 'مرحبا']);

        $this->assertTrue(app(SmsGateway::class)->deliversMessages());
        SendSubscriptionMessage::dispatchSync($message);

        $this->assertSame(MessageStatus::Sent, $message->fresh()->status);
        Http::assertSent(fn ($request) => $request['to'] === '970599123456'
            && $request['message'] === 'مرحبا'
            && $request['sender'] === 'AF-Power'
            && $request['user'] === 'af-power'
            && $request['pass'] === 'secret-password'
            && $request['type'] === 'unicode');

        SmsSetting::query()->update(['enabled' => false]);
        $this->assertFalse(app(SmsGateway::class)->deliversMessages());
    }

    public function test_a_test_message_uses_the_page_settings_with_the_saved_password_and_records_the_answer(): void
    {
        $setting = SmsSetting::factory()->disabled()->create(['updated_at' => now()->subDay()]);
        $updatedAt = $setting->updated_at->toDateTimeString();
        Http::fake([
            'https://sms.new.ps/send*' => Http::sequence()->push('accepted')->push('Insufficient balance', 402),
        ]);
        $form = $this->form(['url' => 'https://sms.new.ps/send', 'method' => 'get', 'phone_format' => 'local', 'test_phone' => '0599 123 456', 'test_message' => 'تجربة']);

        $this->actingAs($this->superAdmin)->post(route('settings.sms.test'), $form)
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'sms-test-sent')
            ->assertSessionHas('inertia.flash_data.smsTestResult', fn (array $result): bool => $result['ok'] === true && $result['error'] === null);
        Http::assertSent(fn ($request) => $request->method() === 'GET' && $request['to'] === '0599123456' && $request['pass'] === 'secret-password' && $request['message'] === 'تجربة');

        $this->post(route('settings.sms.test'), $form)
            ->assertSessionMissing('status')
            ->assertSessionHas('inertia.flash_data.smsTestResult', fn (array $result): bool => $result['ok'] === false && str_contains($result['error'], '402') && ! str_contains($result['error'], 'Insufficient balance'));

        $setting->refresh();
        $this->assertFalse($setting->last_test_ok);
        $this->assertStringContainsString('402', $setting->last_test_error);
        // The test leaves the settings as they were saved: still off, at the old address, not marked as edited.
        $this->assertSame([false, 'https://sms.example.ps/api/send', $updatedAt], [$setting->enabled, $setting->url, $setting->updated_at->toDateTimeString()]);
    }

    public function test_a_test_message_goes_through_the_gateway_factory_in_the_container(): void
    {
        $gateway = new class implements SmsGateway
        {
            /** @var array<int, array{string, string}> */
            public array $sent = [];

            public function send(string $phone, string $body): void
            {
                $this->sent[] = [$phone, $body];
            }

            public function deliversMessages(): bool
            {
                return true;
            }
        };
        $factory = new class($gateway) extends SmsGatewayFactory
        {
            /** @var array<int, array{array<string, mixed>, string}> */
            public array $made = [];

            public function __construct(private SmsGateway $gateway) {}

            public function make(array $config, string $countryCode): SmsGateway
            {
                $this->made[] = [$config, $countryCode];

                return $this->gateway;
            }
        };
        $this->app->instance(SmsGatewayFactory::class, $factory);

        $this->actingAs($this->superAdmin)->post(route('settings.sms.test'), $this->form(['url' => 'https://sms.new.ps/send', 'country_code' => '972', 'test_phone' => '0599123456', 'test_message' => 'تجربة']))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'sms-test-sent');

        $this->assertSame('https://sms.new.ps/send', $factory->made[0][0]['url']);
        $this->assertSame('972', $factory->made[0][1]);
        $this->assertSame([['0599123456', 'تجربة']], $gateway->sent);
        Http::assertNothingSent();
    }

    /**
     * Addresses on the server itself, a private network or the cloud's
     * metadata service, written directly or behind a host name.
     *
     * @return array<string, array{string, list<string>}>
     */
    public static function internalAddresses(): array
    {
        return [
            'loopback' => ['http://127.0.0.1:9911/secret.txt', []],
            'all interfaces' => ['http://0.0.0.0/', []],
            'private 10/8' => ['https://10.1.2.3/send', []],
            'private 172.16/12' => ['https://172.20.0.1/send', []],
            'private 192.168/16' => ['https://192.168.1.1/send', []],
            'shared 100.64/10 (Alibaba metadata)' => ['http://100.100.100.200/latest/meta-data', []],
            'cloud metadata' => ['http://169.254.169.254/latest/meta-data/', []],
            'reserved 240/4' => ['https://240.0.0.1/', []],
            'IPv6 loopback' => ['http://[::1]/', []],
            'IPv6 unique local (AWS metadata)' => ['http://[fd00:ec2::254]/', []],
            'IPv6 link-local' => ['http://[fe80::1]/', []],
            'IPv4-mapped IPv6' => ['http://[::ffff:127.0.0.1]/', []],
            'NAT64 of metadata' => ['http://[64:ff9b::a9fe:a9fe]/', []],
            'name for loopback' => ['https://sms.internal.test/send', ['127.0.0.1']],
            'decimal loopback' => ['http://2130706433/', ['127.0.0.1']],
            'name for a private address' => ['https://sms.internal.test/send', ['10.0.0.5']],
            'name with one private address among public ones' => ['https://sms.internal.test/send', ['93.184.216.34', '192.168.0.10']],
            'name for an IPv6 private address' => ['https://sms.internal.test/send', ['fd12:3456::1']],
            'name that does not resolve' => ['https://sms.nowhere.test/send', []],
        ];
    }

    /**
     * @param  list<string>  $resolvesTo
     */
    #[DataProvider('internalAddresses')]
    public function test_an_internal_address_is_refused_when_saved_and_never_called_when_tested(string $url, array $resolvesTo): void
    {
        ProviderUrlGuard::resolveUsing(fn (string $host): array => $resolvesTo);
        Http::fake();

        $this->actingAs($this->superAdmin)->put(route('settings.sms.update'), $this->form(['url' => $url]))
            ->assertSessionHasErrors('url');
        $this->post(route('settings.sms.test'), $this->form(['url' => $url, 'test_phone' => '0599123456', 'test_message' => 'تجربة']))
            ->assertSessionHasErrors('url');

        $this->assertDatabaseCount('sms_settings', 0);
        Http::assertNothingSent();
    }

    public function test_a_public_address_is_saved_and_called_without_following_redirects(): void
    {
        Http::fake(['https://sms.example.ps/*' => Http::response('', 302, ['Location' => 'http://169.254.169.254/'])]);

        $this->actingAs($this->superAdmin)->put(route('settings.sms.update'), $this->form())
            ->assertSessionHasNoErrors();
        $this->post(route('settings.sms.test'), $this->form(['test_phone' => '0599123456', 'test_message' => 'تجربة']))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('inertia.flash_data.smsTestResult', fn (array $result): bool => $result['ok'] === false && str_contains($result['error'], '302'));

        Http::assertSentCount(1);
    }

    public function test_a_saved_address_that_now_resolves_inside_is_refused_at_send_time(): void
    {
        SmsSetting::factory()->create();
        ProviderUrlGuard::resolveUsing(fn (string $host): array => ['127.0.0.1']);
        Http::fake();
        $message = SubscriptionMessage::factory()->create(['phone' => '0599123456', 'body' => 'مرحبا']);

        SendSubscriptionMessage::dispatchSync($message);

        $this->assertSame(MessageStatus::Failed, $message->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_the_request_is_pinned_to_the_checked_address_with_no_redirects_and_short_timeouts(): void
    {
        $options = $this->gateway('https://sms.example.ps/api/send')->request()->getOptions();

        $this->assertFalse($options['allow_redirects']);
        $this->assertSame([5, 15], [$options['connect_timeout'], $options['timeout']]);
        $this->assertSame(['sms.example.ps:443:93.184.216.34'], $options['curl'][CURLOPT_RESOLVE]);

        ProviderUrlGuard::resolveUsing(fn (string $host): array => ['2606:4700::1111']);
        $this->assertSame(['sms.example.ps:8443:[2606:4700::1111]'], $this->gateway('https://sms.example.ps:8443/send')->request()->getOptions()['curl'][CURLOPT_RESOLVE]);
    }

    public function test_an_ip_address_is_not_pinned(): void
    {
        $this->assertArrayNotHasKey('curl', $this->gateway('https://[2606:4700::1111]/send')->request()->getOptions());
        $this->assertArrayNotHasKey('curl', $this->gateway('https://93.184.216.34/send')->request()->getOptions());
    }

    public function test_a_name_that_does_not_resolve_at_send_time_is_a_temporary_refusal(): void
    {
        ProviderUrlGuard::resolveUsing(fn (string $host): array => []);
        Http::fake();

        try {
            $this->gateway('https://sms.example.ps/api/send')->send('0599123456', 'مرحبا');
            $this->fail('The send should have been refused.');
        } catch (SmsDeliveryFailed $exception) {
            $this->assertTrue($exception->isTemporary);
        }

        Http::assertNothingSent();
    }

    public function test_the_page_warns_about_a_saved_http_address_in_production(): void
    {
        SmsSetting::factory()->create(['url' => 'http://sms.example.ps/api/send']);

        $this->actingAs($this->superAdmin)->get(route('settings.sms.edit'))
            ->assertInertia(fn ($page) => $page->where('setting.insecureUrl', false));

        $this->app['env'] = 'production';
        $this->get(route('settings.sms.edit'))
            ->assertInertia(fn ($page) => $page->where('setting.insecureUrl', true));
    }

    public function test_production_accepts_only_https(): void
    {
        $this->app['env'] = 'production';

        $this->assertNotNull(ProviderUrlGuard::problem('http://sms.example.ps/api/send'));
        $this->assertNull(ProviderUrlGuard::problem('https://sms.example.ps/api/send'));
    }

    private function gateway(string $url): HttpSmsGateway
    {
        return new HttpSmsGateway(SmsSetting::factory()->make(['url' => $url])->gatewayConfig(), '970');
    }

    /**
     * The page's form: the factory's provider, as the page sends it.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function form(array $overrides = []): array
    {
        return [
            'enabled' => true,
            'provider_name' => 'جوال',
            'url' => 'https://sms.example.ps/api/send',
            'method' => 'post',
            'username_param' => 'user',
            'username' => 'af-power',
            'password_param' => 'pass',
            'password' => '',
            'token' => '',
            'to_param' => 'to',
            'message_param' => 'message',
            'sender_param' => 'sender',
            'sender' => 'AF-Power',
            'phone_format' => 'international',
            'country_code' => '970',
            'extra_params' => '',
            'success_match' => '',
            ...$overrides,
        ];
    }
}
