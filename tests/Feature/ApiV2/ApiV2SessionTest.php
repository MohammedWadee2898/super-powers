<?php

namespace Tests\Feature\ApiV2;

use App\Enums\PermissionKey;
use App\Models\Branch;
use App\Models\MobileAccessToken;
use App\Models\Permission;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Platform\PlanFeatures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Signing in, the device's token, `GET /me` with its screens, and the work
 * branch kept on the token.
 */
class ApiV2SessionTest extends TestCase
{
    use CallsApiV2;
    use RefreshDatabase;

    public function test_signing_in_issues_a_device_token_with_its_details_and_signing_out_revokes_it(): void
    {
        $user = User::factory()->collector()->create(['username' => 'collector1']);

        $response = $this->asApp()->withHeader('X-Device-Id', '4b0b1a8e-2f0e-4e0a-9d3b-2b7c1b0b9e11')
            ->postJson('/api/v2/auth/login', ['username' => 'collector1', 'password' => 'password', 'remember' => true, 'device_name' => 'Galaxy A54'])
            ->assertOk()
            ->assertJsonPath('me.user.id', $user->id)
            ->assertJsonStructure(['token', 'expires_at', 'me' => ['user', 'work_branch', 'permissions', 'plan', 'screens', 'payment', 'server_time', 'business_date']]);

        $token = MobileAccessToken::query()->sole();
        $this->assertSame(hash('sha256', $response->json('token')), $token->token_hash);
        $this->assertSame(['4b0b1a8e-2f0e-4e0a-9d3b-2b7c1b0b9e11', 'Galaxy A54', 'android', 100], [$token->device_id, $token->device_name, $token->platform, $token->app_build]);
        $this->assertTrue($token->expires_at->isAfter(now()->addDays(29)));

        $this->withToken($response->json('token'))->postJson('/api/v2/auth/logout')->assertNoContent();
        $this->assertDatabaseCount('mobile_access_tokens', 0);
        $this->withToken($response->json('token'))->getJson('/api/v2/me')->assertUnauthorized();
    }

    public function test_wrong_credentials_and_an_inactive_account_are_refused_alike(): void
    {
        User::factory()->collector()->create(['username' => 'sami']);
        User::factory()->collector()->create(['username' => 'old', 'is_active' => false]);

        foreach ([['sami', 'wrong'], ['old', 'password'], ['nobody', 'password']] as [$username, $password]) {
            $this->asApp()->postJson('/api/v2/auth/login', ['username' => $username, 'password' => $password])
                ->assertUnprocessable()
                ->assertJsonPath('code', 'invalid_credentials')
                ->assertJsonPath('message', trans('auth.failed'));
        }
        $this->assertDatabaseCount('mobile_access_tokens', 0);
    }

    public function test_an_audit_only_account_is_refused_in_the_app(): void
    {
        User::factory()->financialAuditor()->create(['username' => 'auditor']);

        $this->asApp()->postJson('/api/v2/auth/login', ['username' => 'auditor', 'password' => 'password'])
            ->assertForbidden()->assertJsonPath('code', 'audit_only');
        $this->assertDatabaseCount('mobile_access_tokens', 0);
    }

    public function test_one_address_cannot_try_a_password_on_many_usernames(): void
    {
        for ($attempt = 0; $attempt < 30; $attempt++) {
            $this->asApp()->postJson('/api/v2/auth/login', ['username' => "user{$attempt}", 'password' => 'Summer2026'])->assertUnprocessable();
        }
        $user = User::factory()->collector()->create(['username' => 'real']);

        $this->postJson('/api/v2/auth/login', ['username' => 'real', 'password' => 'password'])
            ->assertTooManyRequests()->assertJsonPath('code', 'rate_limited')->assertHeader('Retry-After');
        $this->assertDatabaseMissing('mobile_access_tokens', ['user_id' => $user->id]);
    }

    public function test_one_username_gets_five_tries_from_an_address(): void
    {
        User::factory()->collector()->create(['username' => 'sami']);
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->asApp()->postJson('/api/v2/auth/login', ['username' => 'sami', 'password' => 'wrong'])->assertUnprocessable();
        }

        $this->postJson('/api/v2/auth/login', ['username' => 'sami', 'password' => 'password'])->assertTooManyRequests()->assertJsonPath('code', 'rate_limited');
        $this->postJson('/api/v2/auth/login', ['username' => 'other', 'password' => 'wrong'])->assertUnprocessable();
    }

    public function test_a_device_pushed_out_by_the_device_limit_is_told_why(): void
    {
        $user = User::factory()->collector()->create(['max_devices' => 1]);
        $older = MobileAccessToken::issue($user);
        $this->travel(1)->minutes();
        $newer = MobileAccessToken::issue($user);

        $this->asApp()->withToken($older)->getJson('/api/v2/me')->assertUnauthorized()->assertJsonPath('code', 'device_limit');
        $this->withToken($newer)->getJson('/api/v2/me')->assertOk();
        $this->assertSame(1, MobileAccessToken::query()->where('user_id', $user->id)->count());
    }

    public function test_me_lists_banks_by_name_with_the_logo_key_kept_empty(): void
    {
        $collector = User::factory()->collector()->create();
        $collector->permissions()->sync(Permission::idsFor([PermissionKey::RecordCollections, PermissionKey::RecordTransferPayments]));

        $banks = $this->asApp($collector)->getJson('/api/v2/me')->assertOk()->json('payment.transfer_banks');

        $this->assertContains(['name' => 'بنك فلسطين', 'kind' => 'bank', 'logo' => null], $banks);
        $this->assertContains(['name' => 'جوال باي', 'kind' => 'wallet', 'logo' => null], $banks);
        $this->assertSame([null], array_values(array_unique(array_column($banks, 'logo'))));
    }

    public function test_me_lists_the_permissions_and_only_the_screens_the_user_may_open(): void
    {
        $collector = User::factory()->collector()->create();
        $collector->permissions()->sync(Permission::idsFor([PermissionKey::RecordCollections, PermissionKey::RecordCashPayments]));

        $me = $this->asApp($collector)->getJson('/api/v2/me')->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('user.role', 'collector')
            ->assertJsonPath('user.is_super_admin', false)
            ->assertJsonPath('work_branch.current.id', $collector->branch_id)
            ->assertJsonPath('work_branch.can_switch', false)
            ->assertJsonPath('payment.methods', ['cash'])
            ->assertJsonPath('plan.features', PlanFeatures::KEYS)
            ->assertSee('"limits":{}', false)
            ->json();

        $this->assertEqualsCanonicalizing([PermissionKey::RecordCollections->value, PermissionKey::RecordCashPayments->value], $me['permissions']);
        $this->assertSame([
            'home', 'collections.search', 'collections.subscriber', 'collections.payment', 'collections.receipt_reader', 'cash_boxes.mine', 'account',
            'dashboard', 'payments.receipt', 'subscriptions.browse', 'cash_boxes.mine_actions', 'collections.summary',
        ], array_column($me['screens'], 'key'));
        $this->assertSame('5b', $me['screens'][7]['phase']);
        $this->assertSame(['key' => 'collections.payment', 'phase' => '5a', 'group' => 'collections', 'title' => 'تسجيل دفعة', 'icon' => 'wallet', 'offline' => false], $me['screens'][3]);
    }

    public function test_a_screen_leaves_me_when_the_plan_drops_its_feature(): void
    {
        $this->app->instance(PlanFeatures::class, new class extends PlanFeatures
        {
            public function enabled(string $feature): bool
            {
                return $feature !== 'field_collections';
            }
        });
        $admin = User::factory()->superAdmin()->create();

        $screens = array_column($this->asApp($admin)->getJson('/api/v2/me')->assertOk()->json('screens'), 'key');

        $this->assertNotContains('collections.payment', $screens);
        $this->assertContains('collections.split', $screens);
        $this->assertNotContains('field_collections', $this->getJson('/api/v2/me')->json('plan.features'));
        $this->getJson('/api/v2/subscriptions')->assertForbidden()->assertJsonPath('code', 'plan_feature_missing');
    }

    public function test_the_super_admin_work_branch_is_kept_on_the_token_only(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $branch = Branch::factory()->create(['name' => 'فرع الشمال']);
        $here = Subscription::factory()->create(['branch_id' => $branch->id]);
        Subscription::factory()->create();
        $token = MobileAccessToken::issue($admin);
        $otherDevice = MobileAccessToken::issue($admin);

        $this->asApp()->withToken($token)->putJson('/api/v2/me/work-branch', ['branch_id' => $branch->id])
            ->assertOk()->assertJsonPath('work_branch.current.id', $branch->id)->assertJsonPath('work_branch.can_switch', true);

        $this->assertSame($branch->id, MobileAccessToken::query()->where('token_hash', hash('sha256', $token))->value('view_branch_id'));
        $this->withToken($token)->getJson('/api/v2/reading-distribution')->assertOk()->assertJsonPath('branch.id', $branch->id);
        $this->withToken($otherDevice)->getJson('/api/v2/me')->assertJsonPath('work_branch.current', null);
        $this->withToken($token)->getJson('/api/v2/subscriptions?search='.$here->account_number)->assertJsonPath('data.0.id', $here->id);

        $this->withToken($token)->putJson('/api/v2/me/work-branch', ['branch_id' => null])->assertOk()->assertJsonPath('work_branch.current', null);
    }

    public function test_only_the_super_admin_switches_branch_and_to_a_real_one(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $manager = User::factory()->branchAdmin()->create();

        $this->asApp($manager)->putJson('/api/v2/me/work-branch', ['branch_id' => Branch::factory()->create()->id])->assertForbidden()->assertJsonPath('code', 'forbidden');
        $this->asApp($admin)->putJson('/api/v2/me/work-branch', ['branch_id' => 999999])
            ->assertUnprocessable()->assertJsonPath('errors.branch_id.0', 'الفرع المختار غير موجود.');
        $this->putJson('/api/v2/me/work-branch', [])->assertUnprocessable()->assertJsonPath('errors.branch_id.0', 'اختر الفرع، أو كل الفروع.');
    }
}
