<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\ApiV2\CallsApiV2;
use Tests\TestCase;

/**
 * A user signing in with a temporary password (a new company's first Super
 * Admin, whose password the platform sent) changes it before anything else:
 * every page leads to the profile, and the app refuses the sign-in.
 */
class TemporaryPasswordTest extends TestCase
{
    use CallsApiV2;
    use RefreshDatabase;

    public function test_every_page_leads_to_the_profile_until_the_password_is_changed(): void
    {
        $user = User::factory()->superAdmin()->create();
        $user->forceFill(['must_change_password' => true])->save();

        $this->actingAs($user)->get('/dashboard')->assertRedirect('/profile')->assertSessionHas('status', 'password-change-required');
        $this->actingAs($user)->post('/print-selections', [])->assertRedirect('/profile');
        $this->actingAs($user)->get('/profile')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('user.mustChangePassword', true));

        $this->actingAs($user)->from('/profile')->put('/password', ['current_password' => 'password', 'password' => 'new-password-2026', 'password_confirmation' => 'new-password-2026'])
            ->assertSessionHasNoErrors();

        $this->assertFalse($user->refresh()->must_change_password);
        $this->actingAs($user)->get('/dashboard')->assertOk();
    }

    public function test_the_app_refuses_a_temporary_password_and_takes_the_new_one(): void
    {
        $user = User::factory()->superAdmin()->create(['username' => 'first-admin']);
        $user->forceFill(['must_change_password' => true])->save();

        $this->asApp()->postJson('/api/v2/auth/login', ['username' => 'first-admin', 'password' => 'password'])
            ->assertForbidden()
            ->assertJsonPath('code', 'password_change_required')
            ->assertJsonPath('message', 'غيّر كلمة المرور المؤقتة من موقع الشركة أولاً، ثم ادخل من التطبيق.');
        // The older app's sign-in too.
        $this->withHeaders(['X-App-Build' => '100'])->postJson(route('mobile.login'), ['username' => 'first-admin', 'password' => 'password'])
            ->assertForbidden()->assertJsonPath('message', 'غيّر كلمة المرور المؤقتة من موقع الشركة أولاً، ثم ادخل من التطبيق.');

        $user->forceFill(['must_change_password' => false])->save();
        $this->asApp()->postJson('/api/v2/auth/login', ['username' => 'first-admin', 'password' => 'password'])->assertOk();
    }
}
