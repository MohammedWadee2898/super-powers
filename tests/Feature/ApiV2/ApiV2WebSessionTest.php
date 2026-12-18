<?php

namespace Tests\Feature\ApiV2;

use App\Enums\PermissionKey;
use App\Models\MobileAccessToken;
use App\Models\User;
use App\Support\Api\WebAppSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The web app's session (/app, same origin): the device token lives in an
 * HttpOnly, Secure, SameSite=Strict cookie the page cannot read, a write it
 * carries must come from this site's own page, and signing out revokes it.
 * The APK's bearer token works as before.
 */
class ApiV2WebSessionTest extends TestCase
{
    use CallsApiV2;
    use RefreshDatabase;

    private const ORIGIN = 'https://localhost';

    /** @return array<string, string> */
    private function ownPage(): array
    {
        return ['X-App-Build' => '100', 'X-App-Platform' => 'web', 'Accept' => 'application/json', 'Origin' => self::ORIGIN, 'X-Requested-With' => 'XMLHttpRequest'];
    }

    private function signIn(bool $remember = true): string
    {
        $user = $this->userWith([PermissionKey::RecordCollections], ['username' => 'web-user']);
        $response = $this->withHeaders($this->ownPage())->postJson(self::ORIGIN.'/api/v2/auth/login', ['username' => $user->username, 'password' => 'password', 'client' => 'web', 'remember' => $remember])
            ->assertOk()->assertJsonPath('token', null)->assertJsonPath('me.user.username', 'web-user');

        $cookie = $response->getCookie(WebAppSession::COOKIE, false);
        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertTrue($cookie->isSecure());
        $this->assertSame('strict', $cookie->getSameSite());
        $this->assertSame('/api/v2', $cookie->getPath());
        $token = MobileAccessToken::findByPlainText($cookie->getValue());
        // Never a browser-session cookie: it lasts as long as its token, so a closed browser leaves no orphan token behind.
        $this->assertSame($token->expires_at->getTimestamp(), $cookie->getExpiresTime());
        // Host-only: no Domain attribute, so one company's cookie never reaches another company's subdomain.
        $this->assertNull($cookie->getDomain());
        $this->assertStringNotContainsStringIgnoringCase('domain=', implode("\n", $response->headers->all('set-cookie')));
        // The APK's lifetime: 30 days remembered, else 12 hours.
        $this->assertEqualsWithDelta(($remember ? now()->addDays(30) : now()->addHours(12))->getTimestamp(), $token->expires_at->getTimestamp(), 60);

        return $cookie->getValue();
    }

    public function test_the_web_app_signs_in_with_a_cookie_it_cannot_read(): void
    {
        $token = $this->signIn();

        $this->assertNotNull(MobileAccessToken::findByPlainText($token));
        $this->withCredentials()->withUnencryptedCookie(WebAppSession::COOKIE, $token)->withHeaders($this->ownPage())
            ->getJson(self::ORIGIN.'/api/v2/me')->assertOk()->assertJsonPath('user.username', 'web-user');
        $this->assertSame('web', MobileAccessToken::findByPlainText($token)->platform);
    }

    public function test_without_remember_me_the_cookie_still_lasts_its_tokens_twelve_hours(): void
    {
        $this->signIn(remember: false);
    }

    public function test_behind_a_tls_proxy_that_is_not_trusted_the_page_is_still_its_own(): void
    {
        $user = $this->userWith([PermissionKey::RecordCollections], ['username' => 'proxied']);
        $login = ['username' => $user->username, 'password' => 'password', 'client' => 'web'];

        // The proxy hands the request on as plain http; the page itself is https on the same host.
        $this->withHeaders($this->ownPage())->postJson('http://localhost/api/v2/auth/login', $login)->assertOk();
        $this->flushHeaders();
        $this->withHeaders([...$this->ownPage(), 'Origin' => 'https://localhost.evil.test'])->postJson('http://localhost/api/v2/auth/login', $login)->assertForbidden();
        $this->flushHeaders();
        $this->withHeaders([...$this->ownPage(), 'Origin' => 'https://localhost:8443'])->postJson('http://localhost/api/v2/auth/login', $login)->assertForbidden();
        $this->flushHeaders();
        $this->withHeaders([...$this->ownPage(), 'Origin' => 'null'])->postJson('http://localhost/api/v2/auth/login', $login)->assertForbidden();
    }

    public function test_in_production_the_page_must_be_https(): void
    {
        $user = $this->userWith([PermissionKey::RecordCollections], ['username' => 'plain']);
        $this->app['env'] = 'production';

        $this->withHeaders([...$this->ownPage(), 'Origin' => 'http://localhost'])
            ->postJson('http://localhost/api/v2/auth/login', ['username' => $user->username, 'password' => 'password', 'client' => 'web'])->assertForbidden();
    }

    public function test_two_web_users_on_one_network_do_not_share_a_request_limit(): void
    {
        $first = $this->signIn();
        $this->flushHeaders();
        $second = $this->withHeaders($this->ownPage())->postJson(self::ORIGIN.'/api/v2/auth/login', ['username' => $this->userWith([PermissionKey::RecordCollections], ['username' => 'neighbour'])->username, 'password' => 'password', 'client' => 'web'])
            ->getCookie(WebAppSession::COOKIE, false)->getValue();
        $diagnostics = fn (string $token) => $this->withCredentials()->withUnencryptedCookie(WebAppSession::COOKIE, $token)->withHeaders($this->ownPage())
            ->postJson(self::ORIGIN.'/api/v2/diagnostics', ['entries' => []]);

        // Six a minute per device (v2-diagnostics), from the same address.
        foreach (range(1, 6) as $attempt) {
            $this->assertNotSame(429, $diagnostics($first)->getStatusCode());
        }
        $diagnostics($first)->assertStatus(429);
        $this->assertNotSame(429, $diagnostics($second)->getStatusCode());
    }

    public function test_a_browser_that_lost_its_cookie_makes_room_from_its_own_web_tokens_not_the_apk(): void
    {
        $user = $this->userWith([PermissionKey::RecordCollections], ['username' => 'two-devices', 'max_devices' => 2]);
        $apk = $this->asApp()->withHeaders(['X-App-Platform' => 'android'])->postJson('/api/v2/auth/login', ['username' => $user->username, 'password' => 'password'])->assertOk()->json('token');
        $this->flushHeaders();
        $this->travel(1)->minutes();
        $lost = $this->withHeaders($this->ownPage())->postJson(self::ORIGIN.'/api/v2/auth/login', ['username' => $user->username, 'password' => 'password', 'client' => 'web'])
            ->getCookie(WebAppSession::COOKIE, false)->getValue();
        $this->flushHeaders();
        $this->travel(1)->minutes();

        // The browser forgot its cookie and signs in again: the APK keeps its place.
        $this->withHeaders($this->ownPage())->postJson(self::ORIGIN.'/api/v2/auth/login', ['username' => $user->username, 'password' => 'password', 'client' => 'web'])->assertOk();

        $this->assertNotNull(MobileAccessToken::findByPlainText($apk));
        $this->assertNull(MobileAccessToken::findByPlainText($lost));
    }

    public function test_a_write_the_cookie_carries_from_another_site_is_refused(): void
    {
        $token = $this->signIn();
        $read = ['operation_id' => $this->operationId()];

        $this->withCredentials()->withUnencryptedCookie(WebAppSession::COOKIE, $token)->withHeaders([...$this->ownPage(), 'Origin' => 'https://evil.test'])
            ->postJson(self::ORIGIN.'/api/v2/notifications/read', $read)->assertForbidden()->assertJsonPath('code', 'forbidden');
        $this->flushHeaders();
        $this->withCredentials()->withUnencryptedCookie(WebAppSession::COOKIE, $token)->withHeaders(['X-App-Build' => '100', 'Accept' => 'application/json', 'Origin' => self::ORIGIN])
            ->postJson(self::ORIGIN.'/api/v2/notifications/read', $read)->assertForbidden();
        $this->flushHeaders();
        $this->withCredentials()->withUnencryptedCookie(WebAppSession::COOKIE, $token)->withHeaders($this->ownPage())
            ->postJson(self::ORIGIN.'/api/v2/notifications/read', $read)->assertNoContent();
    }

    public function test_signing_in_again_rotates_the_token(): void
    {
        $first = $this->signIn();
        $this->flushHeaders();
        $response = $this->withCredentials()->withUnencryptedCookie(WebAppSession::COOKIE, $first)->withHeaders($this->ownPage())
            ->postJson(self::ORIGIN.'/api/v2/auth/login', ['username' => 'web-user', 'password' => 'password', 'client' => 'web', 'remember' => true])
            ->assertOk()->assertJsonPath('token', null);
        $second = $response->getCookie(WebAppSession::COOKIE, false)->getValue();

        $this->assertNotSame($first, $second);
        $this->assertNull(MobileAccessToken::findByPlainText($first));
        $this->assertNotNull(MobileAccessToken::findByPlainText($second));
        $this->withCredentials()->withUnencryptedCookie(WebAppSession::COOKIE, $first)->withHeaders($this->ownPage())
            ->getJson(self::ORIGIN.'/api/v2/me')->assertUnauthorized();
    }

    public function test_another_site_gets_no_cors_permission_and_the_native_app_needs_none(): void
    {
        $user = User::factory()->collector()->create();
        $preflight = ['HTTP_ORIGIN' => 'https://evil.test', 'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST'];

        $this->call('OPTIONS', '/api/v2/auth/login', server: $preflight)->assertHeaderMissing('Access-Control-Allow-Origin');
        $this->withHeaders(['Origin' => 'https://evil.test'])->postJson('/api/v2/auth/login', ['username' => 'nobody', 'password' => 'wrong'])
            ->assertHeaderMissing('Access-Control-Allow-Origin');
        $this->asApp()->postJson('/api/v2/auth/login', ['username' => $user->username, 'password' => 'password'])->assertOk();

        config(['cors.allowed_origins' => ['http://localhost:8081']]);
        $this->call('OPTIONS', '/api/v2/auth/login', server: [...$preflight, 'HTTP_ORIGIN' => 'http://localhost:8081'])
            ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:8081');
    }

    public function test_another_site_cannot_sign_a_visitor_in(): void
    {
        $user = $this->userWith([PermissionKey::RecordCollections]);

        $this->withHeaders([...$this->ownPage(), 'Origin' => 'https://evil.test'])
            ->postJson(self::ORIGIN.'/api/v2/auth/login', ['username' => $user->username, 'password' => 'password', 'client' => 'web'])
            ->assertForbidden()->assertCookieMissing(WebAppSession::COOKIE);
    }

    public function test_signing_out_revokes_the_token_and_removes_the_cookie(): void
    {
        $token = $this->signIn();

        $response = $this->withCredentials()->withUnencryptedCookie(WebAppSession::COOKIE, $token)->withHeaders($this->ownPage())->postJson(self::ORIGIN.'/api/v2/auth/logout')->assertNoContent();

        $this->assertTrue($response->getCookie(WebAppSession::COOKIE, false)->isCleared());
        $this->assertNull(MobileAccessToken::findByPlainText($token));
        $this->withCredentials()->withUnencryptedCookie(WebAppSession::COOKIE, $token)->withHeaders($this->ownPage())->getJson(self::ORIGIN.'/api/v2/me')->assertUnauthorized();
    }

    public function test_the_apks_bearer_token_works_as_before(): void
    {
        $user = $this->userWith([PermissionKey::RecordCollections]);
        $login = $this->asApp()->postJson('/api/v2/auth/login', ['username' => $user->username, 'password' => 'password'])->assertOk()->assertCookieMissing(WebAppSession::COOKIE);
        $token = $login->json('token');

        $this->assertIsString($token);
        // A bearer write needs no Origin: the APK is not a browser.
        $this->withToken($token)->postJson('/api/v2/notifications/read', ['operation_id' => $this->operationId()])->assertNoContent();
    }
}
