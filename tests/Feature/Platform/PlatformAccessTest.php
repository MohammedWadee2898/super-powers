<?php

namespace Tests\Feature\Platform;

use App\Enums\PlatformRole;
use App\Models\PlatformAdmin;
use App\Models\PlatformAuditLog;
use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/**
 * The panel has its own sign-in and guard on the platform's domain only:
 * company accounts cannot use it, and it reaches no company's pages.
 */
class PlatformAccessTest extends TestCase
{
    use RefreshDatabase;
    use WorksOnThePlatform;

    public function test_a_guest_is_sent_to_the_panel_sign_in(): void
    {
        $this->leaveTheCompany();

        $this->get($this->panel())->assertRedirect($this->panel('/login'));
        $this->get($this->panel('/login'))->assertOk()->assertInertia(fn ($page) => $page->component('Platform/Login')->where('platform.nameEnglish', 'Super Powers'));
    }

    public function test_an_account_signs_in_and_the_sign_in_is_audited(): void
    {
        $admin = PlatformAdmin::factory()->create(['email' => 'owner@superpowers.test', 'password' => 'Secret-Pass-2026']);
        $this->leaveTheCompany();

        $this->post($this->panel('/login'), ['email' => 'owner@superpowers.test', 'password' => 'Secret-Pass-2026'])->assertRedirect($this->panel());

        $this->assertAuthenticatedAs($admin, 'platform');
        $this->assertNotNull($admin->fresh()->last_login_at);
        $this->assertDatabaseHas('platform_audit_log', ['action' => 'admin.login', 'platform_admin_id' => $admin->id]);

        $this->post($this->panel('/logout'))->assertRedirect($this->panel('/login'));
        $this->assertGuest('platform');
    }

    public function test_a_company_remember_me_cookie_is_ignored_on_the_platform(): void
    {
        $this->leaveTheCompany();
        config(['session.driver' => 'database']);
        $cookie = 'remember_web_'.sha1(SessionGuard::class);

        $this->withCookie($cookie, '1|company-token|hash')->get(self::PLATFORM.'/')->assertOk();
        $this->withCookie($cookie, '1|company-token|hash')->get($this->panel())->assertRedirect($this->panel('/login'));
        $this->assertGuest('platform');
    }

    public function test_wrong_details_are_refused_and_tries_are_limited(): void
    {
        PlatformAdmin::factory()->create(['email' => 'owner@superpowers.test', 'password' => 'Secret-Pass-2026']);
        $this->leaveTheCompany();

        for ($try = 0; $try < 5; $try++) {
            $this->from($this->panel('/login'))->post($this->panel('/login'), ['email' => 'owner@superpowers.test', 'password' => 'wrong'])
                ->assertSessionHasErrors(['email' => trans('auth.failed')]);
        }

        // The right password no longer helps until the wait is over.
        $this->post($this->panel('/login'), ['email' => 'owner@superpowers.test', 'password' => 'Secret-Pass-2026'])->assertSessionHasErrors('email');
        $this->assertGuest('platform');
        $this->assertSame(0, PlatformAuditLog::query()->count());
    }

    public function test_a_company_account_cannot_use_the_panel(): void
    {
        $user = User::factory()->superAdmin()->create(['username' => 'boss', 'password' => 'Secret-Pass-2026']);
        $this->leaveTheCompany();

        $this->post($this->panel('/login'), ['email' => 'boss', 'password' => 'Secret-Pass-2026'])->assertSessionHasErrors('email');
        $this->actingAs($user, 'web')->get($this->panel())->assertRedirect($this->panel('/login'));
        $this->assertGuest('platform');
    }

    public function test_a_platform_account_opens_no_company_page(): void
    {
        $admin = $this->admin();
        $this->leaveTheCompany();

        $this->actingAs($admin, 'platform')->get('http://localhost/dashboard')->assertRedirect('http://localhost/login');
    }

    public function test_the_panel_is_not_on_a_company_address(): void
    {
        $this->signInToThePanel();

        $this->get('http://localhost/panel')->assertNotFound();
        $this->get('http://localhost/panel/login')->assertNotFound();
        $this->get('http://localhost/panel/plans')->assertNotFound();
    }

    #[TestWith(['support', '/plans/create', 403])]
    #[TestWith(['support', '/companies/create', 403])]
    #[TestWith(['support', '/audit', 403])]
    #[TestWith(['support', '/requests', 200])]
    #[TestWith(['finance', '/companies/create', 403])]
    #[TestWith(['finance', '/requests', 403])]
    #[TestWith(['finance', '/identity', 403])]
    #[TestWith(['finance', '/plans', 200])]
    #[TestWith(['owner', '/audit', 200])]
    public function test_each_role_reaches_only_its_areas(string $role, string $path, int $status): void
    {
        $admin = $this->admin(PlatformRole::from($role));
        $this->leaveTheCompany();

        $this->actingAs($admin, 'platform')->get($this->panel($path))->assertStatus($status);
    }

    public function test_the_owner_reads_the_audit_log_newest_first(): void
    {
        $admin = $this->signInToThePanel();
        PlatformAuditLog::record('company.status', self::TENANT, ['from' => 'active', 'to' => 'suspended'], $admin);
        PlatformAuditLog::record('plan.created', details: ['plan' => 'الذهبية'], admin: $admin);

        $this->get($this->panel('/audit'))->assertInertia(fn ($page) => $page
            ->component('Platform/Audit/Index')
            ->where('lines.data.0.action', 'plan.created')
            ->where('lines.data.1.tenantId', self::TENANT)
            ->where('lines.data.1.admin', $admin->name));
    }

    public function test_the_audit_log_shows_its_times_in_the_business_timezone(): void
    {
        config(['app.business_timezone' => 'Asia/Gaza']);
        $this->travelTo(Carbon::parse('2026-12-17 12:17:00', 'UTC'));
        $admin = $this->signInToThePanel();
        PlatformAuditLog::record('plan.created', details: ['plan' => 'الذهبية'], admin: $admin);

        $this->get($this->panel('/audit'))->assertInertia(fn ($page) => $page->where('lines.data.0.at', '2026-12-17 14:17:00'));
    }
}
