<?php

namespace Tests\Feature\Auth;

use App\Models\MobileAccessToken;
use App\Models\User;
use App\Support\Api\WebAppSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\ApiV2\CallsApiV2;
use Tests\TestCase;

/**
 * A user signing in with a temporary password (a new company's first Super
 * Admin, whose password the platform sent) changes it before anything else:
 * on the website every page leads to the profile; in the app the sign-in
 * gives a short-lived ticket that only replaces the password (then signs in);
 * the old field app (API v1) refuses the sign-in.
 */
class TemporaryPasswordTest extends TestCase
{
    use CallsApiV2;
    use RefreshDatabase;

    private const NEW_PASSWORD = 'new-password-2026';

    public function test_every_page_leads_to_the_profile_until_the_password_is_changed(): void
    {
        $user = $this->temporary();

        $this->actingAs($user)->get('/dashboard')->assertRedirect('/profile')->assertSessionHas('status', 'password-change-required');
        $this->actingAs($user)->post('/print-selections', [])->assertRedirect('/profile');
        $this->actingAs($user)->get('/profile')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('user.mustChangePassword', true));

        $this->actingAs($user)->from('/profile')->put('/password', ['current_password' => 'password', 'password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD])
            ->assertSessionHasNoErrors();

        $this->assertFalse($user->refresh()->must_change_password);
        $this->actingAs($user)->get('/dashboard')->assertOk();
    }

    public function test_the_app_replaces_a_temporary_password_with_the_sign_in_s_ticket_then_signs_in(): void
    {
        $user = $this->temporary();

        $ticket = $this->asApp()->postJson('/api/v2/auth/login', ['username' => 'first-admin', 'password' => 'password'])
            ->assertForbidden()
            ->assertJsonPath('code', 'password_change_required')
            ->assertJsonPath('message', 'اختر كلمة مرور جديدة بدل المؤقتة لتكمل الدخول.')
            ->assertJsonMissingPath('token')
            ->json('change_ticket');
        $this->assertSame(0, MobileAccessToken::query()->count());

        $response = $this->asApp()->postJson('/api/v2/password', [...$this->change($ticket), 'device_name' => 'Galaxy A54'])
            ->assertOk()->assertJsonPath('me.user.username', 'first-admin');

        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $user->refresh()->password));
        $this->assertFalse($user->must_change_password);
        $this->assertSame('Galaxy A54', MobileAccessToken::findByPlainText($response->json('token'))->device_name);
        $this->withToken($response->json('token'))->getJson('/api/v2/me')->assertOk();

        // Good once: the password it was made for is gone.
        $this->asApp()->postJson('/api/v2/password', $this->change($ticket, current: self::NEW_PASSWORD, new: 'another-password-2026'))->assertUnauthorized()->assertJsonPath('code', 'unauthenticated');
    }

    public function test_the_ticket_opens_no_other_route(): void
    {
        $this->temporary();
        $ticket = $this->ticket();

        $this->asApp()->withToken($ticket)->getJson('/api/v2/me')->assertUnauthorized();
        $this->asApp()->withToken($ticket)->postJson('/api/v2/auth/logout')->assertUnauthorized();
        $this->asApp()->withHeaders(['Cookie' => WebAppSession::COOKIE.'='.$ticket])->getJson('/api/v2/me')->assertUnauthorized();
    }

    public function test_the_new_password_needs_the_temporary_one_and_the_website_s_rules(): void
    {
        $user = $this->temporary();
        $ticket = $this->ticket();

        $this->asApp()->postJson('/api/v2/password', $this->change($ticket, current: 'wrong'))
            ->assertUnprocessable()->assertJsonPath('errors.current_password.0', 'كلمة المرور غير صحيحة.');
        $this->asApp()->postJson('/api/v2/password', [...$this->change($ticket), 'password_confirmation' => 'other-password-2026'])
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->asApp()->postJson('/api/v2/password', $this->change($ticket, new: 'short'))->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->asApp()->postJson('/api/v2/password', $this->change($ticket, new: 'admin12345'))->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->asApp()->postJson('/api/v2/password', $this->change($ticket, new: 'test-2026-x'))->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->asApp()->postJson('/api/v2/password', $this->change($ticket, new: 'First-Admin-2026'))->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->assertTrue($user->refresh()->must_change_password);
        $this->assertSame(0, MobileAccessToken::query()->count());
    }

    public function test_the_temporary_password_cannot_be_kept_as_the_new_one(): void
    {
        $user = $this->temporary();
        $this->actingAs($user)->from('/profile')->put('/password', ['current_password' => 'password', 'password' => 'password', 'password_confirmation' => 'password'])
            ->assertSessionHasErrorsIn('updatePassword', ['password' => 'اختر كلمة مرور جديدة غير الحالية.']);

        $errors = $this->asApp()->postJson('/api/v2/password', $this->change($this->ticket(), new: 'password'))
            ->assertUnprocessable()->json('errors.password');
        $this->assertContains('اختر كلمة مرور جديدة غير المؤقتة.', $errors);

        $this->assertTrue($user->refresh()->must_change_password);
    }

    public function test_an_expired_or_forged_ticket_is_refused(): void
    {
        $this->temporary();
        $ticket = $this->ticket();

        $this->travel(11)->minutes();
        $this->asApp()->postJson('/api/v2/password', $this->change($ticket))->assertUnauthorized()
            ->assertJsonPath('message', 'انتهت مهلة تغيير كلمة المرور. سجّل الدخول من جديد.');
        $this->travelBack();

        $other = Crypt::encryptString(json_encode(['user' => 1, 'company' => 'another-company', 'password' => '', 'expires' => now()->addHour()->getTimestamp()]));
        $this->asApp()->postJson('/api/v2/password', $this->change($other))->assertUnauthorized();
        $this->asApp()->postJson('/api/v2/password', $this->change('not-a-ticket'))->assertUnauthorized();
    }

    public function test_the_web_app_gets_its_cookie_once_the_password_is_changed(): void
    {
        $this->temporary();
        $page = ['X-App-Build' => '100', 'X-App-Platform' => 'web', 'Accept' => 'application/json', 'Origin' => 'https://localhost', 'X-Requested-With' => 'XMLHttpRequest'];
        $ticket = $this->withHeaders($page)->postJson('https://localhost/api/v2/auth/login', ['username' => 'first-admin', 'password' => 'password', 'client' => 'web'])
            ->assertForbidden()->json('change_ticket');

        $response = $this->withHeaders($page)->postJson('https://localhost/api/v2/password', [...$this->change($ticket), 'client' => 'web'])
            ->assertOk()->assertJsonPath('token', null);

        $this->assertNotNull(MobileAccessToken::findByPlainText($response->getCookie(WebAppSession::COOKIE, false)->getValue()));
        // From another site: refused, as the sign-in is.
        $this->withHeaders([...$page, 'Origin' => 'https://localhost.evil.test'])->postJson('https://localhost/api/v2/password', [...$this->change($ticket), 'client' => 'web'])->assertForbidden();
    }

    public function test_the_old_field_app_still_refuses_a_temporary_password(): void
    {
        $this->temporary();

        $this->withHeaders(['X-App-Build' => '100'])->postJson(route('mobile.login'), ['username' => 'first-admin', 'password' => 'password'])
            ->assertForbidden()->assertJsonPath('message', 'غيّر كلمة المرور المؤقتة من موقع الشركة أولاً، ثم ادخل من التطبيق.');
    }

    private function temporary(): User
    {
        $user = User::factory()->superAdmin()->create(['username' => 'first-admin']);
        $user->forceFill(['must_change_password' => true])->save();

        return $user;
    }

    private function ticket(): string
    {
        return $this->asApp()->postJson('/api/v2/auth/login', ['username' => 'first-admin', 'password' => 'password'])->assertForbidden()->json('change_ticket');
    }

    /**
     * @return array<string, string>
     */
    private function change(string $ticket, string $current = 'password', string $new = self::NEW_PASSWORD): array
    {
        return ['change_ticket' => $ticket, 'current_password' => $current, 'password' => $new, 'password_confirmation' => $new];
    }
}
