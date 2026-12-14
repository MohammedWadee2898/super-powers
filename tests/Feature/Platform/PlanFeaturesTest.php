<?php

namespace Tests\Feature\Platform;

use App\Enums\PermissionKey;
use App\Models\Branch;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tariff;
use App\Models\Tenant;
use App\Models\TenantPlan;
use App\Models\User;
use App\Support\Platform\PlanFeatures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/**
 * A company's plan is asked before its permissions, and its limits before
 * adding a subscription, branch or user. The adopted install and a company
 * with no plan keep everything.
 */
class PlanFeaturesTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_plan_without_a_feature_closes_its_pages_even_to_a_super_admin(): void
    {
        $this->putTheCompanyOn(['features' => ['mobile_app']]);
        $owner = User::factory()->superAdmin()->create();

        $this->assertFalse($owner->hasPermission(PermissionKey::ViewMessages));
        $this->assertFalse($owner->hasPermission(PermissionKey::ViewDebtAging));
        // Every plan has the company's name and logo.
        $this->assertTrue(Gate::forUser($owner)->allows('manage-brand'));
        $this->assertTrue($owner->hasPermission(PermissionKey::ViewSubscriptions));
        $this->actingAs($owner)->get(route('messages.index'))->assertForbidden();
    }

    public function test_a_plan_with_the_feature_opens_it_to_those_with_the_permission(): void
    {
        $this->putTheCompanyOn(['features' => ['messages']]);
        $collector = User::factory()->collector()->create();

        $this->assertFalse($collector->hasPermission(PermissionKey::ViewMessages));
        $this->actingAs(User::factory()->superAdmin()->create())->get(route('messages.index'))->assertOk();
    }

    public function test_the_field_app_is_refused_when_the_plan_leaves_it_out(): void
    {
        $this->putTheCompanyOn(['features' => []]);
        $user = User::factory()->branchAdmin()->create();

        $this->postJson(route('mobile.v1.login'), ['username' => $user->username, 'password' => 'password'])
            ->assertForbidden()
            ->assertJson(['message' => 'تطبيق الهاتف غير متاح في خطة شركتك. تواصل مع إدارة الشركة.']);
    }

    public function test_a_branch_past_the_limit_is_refused_with_an_upgrade_message_and_the_existing_ones_stay(): void
    {
        $this->putTheCompanyOn(['max_branches' => 1]);
        $existing = Branch::factory()->create();
        $owner = User::factory()->superAdmin()->create();

        $this->actingAs($owner)->from(route('branches.index'))->post(route('branches.store'), ['name' => 'فرع ثانٍ'])
            ->assertSessionHasErrors(['plan_limit' => 'وصلت الشركة إلى حد خطتها (1) من الفروع. لإضافة المزيد رقِّ الخطة بالتواصل مع إدارة المنصة.']);

        $this->assertSame([$existing->id], Branch::query()->pluck('id')->all());
        $this->get(route('branches.index'))->assertOk();
    }

    public function test_a_user_past_the_limit_is_refused(): void
    {
        $owner = User::factory()->superAdmin()->create();
        $this->putTheCompanyOn(['max_users' => 1]);

        $this->actingAs($owner)->post(route('users.store'), ['name' => 'محصّل', 'username' => 'new.collector', 'password' => 'NewPassword2026', 'password_confirmation' => 'NewPassword2026', 'branch_id' => Branch::factory()->create()->id])
            ->assertSessionHasErrors('plan_limit');

        $this->assertSame(1, User::query()->count());
    }

    public function test_subscriptions_are_limited_and_archived_ones_keep_no_place(): void
    {
        $owner = User::factory()->superAdmin()->create();
        $branch = Branch::factory()->create();
        Subscription::factory()->for($branch)->create(['archived_at' => now()]);
        $this->putTheCompanyOn(['max_subscriptions' => 1]);

        $this->actingAs($owner)->post(route('subscriptions.store'), $this->subscription($branch, '012345678'))->assertSessionHasNoErrors();
        $this->post(route('subscriptions.store'), $this->subscription($branch, '087654321'))->assertSessionHasErrors('plan_limit');

        $this->assertSame(2, Subscription::query()->count());
    }

    public function test_restoring_an_archived_subscription_takes_a_place_in_the_limit(): void
    {
        $owner = User::factory()->superAdmin()->create();
        $branch = Branch::factory()->create();
        $archived = Subscription::factory()->for($branch)->create(['archived_at' => now()]);
        Subscription::factory()->for($branch)->create();
        $this->putTheCompanyOn(['max_subscriptions' => 1]);

        $this->actingAs($owner)->delete(route('subscriptions.archive.destroy', $archived), ['reason' => 'عاد للاشتراك', 'confirmed' => true])
            ->assertSessionHasErrors('plan_limit');

        $this->assertNotNull($archived->fresh()->archived_at);
    }

    public function test_an_add_waits_for_another_under_the_same_limit_and_is_refused_if_it_does_not_end(): void
    {
        Sleep::fake(syncWithCarbon: true);
        $owner = User::factory()->superAdmin()->create();
        $this->putTheCompanyOn(['max_branches' => 5]);
        // Another request is adding a branch and holds the company's branch limit.
        $other = Cache::lock('plan-limit:'.self::TENANT.':max_branches', 30);
        $other->get();

        $this->actingAs($owner)->post(route('branches.store'), ['name' => 'فرع ثانٍ'])
            ->assertSessionHasErrors(['plan_limit' => 'تُحفظ إضافة أخرى الآن. حاول مرة أخرى بعد لحظة.']);
        $this->assertSame(0, Branch::query()->count());

        $other->release();
        $this->post(route('branches.store'), ['name' => 'فرع ثانٍ'])->assertSessionHasNoErrors();
        $this->assertSame(1, Branch::query()->count());
    }

    public function test_api_v2_reads_the_same_plan_by_its_own_feature_keys(): void
    {
        $this->putTheCompanyOn(['name' => 'الأساسية', 'features' => ['messages'], 'max_branches' => 1, 'max_users' => 3]);
        $features = app(PlanFeatures::class);

        $this->assertSame([
            'name' => 'الأساسية',
            'features' => ['field_readings', 'reading_distribution', 'field_collections', 'split_payments', 'sms_messaging', 'cash_boxes', 'dashboard', 'disconnections'],
            'limits' => ['subscriptions' => null, 'branches' => 1, 'users' => 3],
            'status' => 'active',
            'ends_at' => null,
        ], $features->plan());
        $this->assertFalse($features->enabled('mobile_app'));
        $this->assertFalse($features->enabled('unknown_feature'));
    }

    public function test_a_company_with_no_plan_has_no_limits(): void
    {
        $this->putTheCompanyOn(null);
        Branch::factory()->count(3)->create();
        $owner = User::factory()->superAdmin()->create();

        $this->assertTrue($owner->hasPermission(PermissionKey::SendMessages));
        $this->assertSame(PlanFeatures::KEYS, app(PlanFeatures::class)->plan()['features']);
        $this->actingAs($owner)->post(route('branches.store'), ['name' => 'فرع رابع'])->assertSessionHasNoErrors();
    }

    public function test_the_adopted_install_keeps_everything_whatever_plan_it_is_given(): void
    {
        $plan = Plan::factory()->create(['max_branches' => 1, 'features' => []]);
        TenantPlan::query()->create(['tenant_id' => self::TENANT, 'plan_id' => $plan->id, 'starts_at' => today()]);
        Branch::factory()->create();
        $owner = User::factory()->superAdmin()->create();

        $this->assertTrue($owner->hasPermission(PermissionKey::ViewMessages));
        $this->actingAs($owner)->post(route('branches.store'), ['name' => 'فرع ثانٍ'])->assertSessionHasNoErrors();
        $this->assertSame(2, Branch::query()->count());
    }

    /**
     * The test company as an ordinary company (not the adopted install) on a
     * plan with these values, or on none.
     *
     * @param  array<string, mixed>|null  $plan
     */
    private function putTheCompanyOn(?array $plan): void
    {
        tenant()->setAttribute('install_defaults', false);
        Tenant::query()->findOrFail(self::TENANT)->forceFill(['install_defaults' => false])->save();

        if ($plan !== null) {
            TenantPlan::query()->create(['tenant_id' => self::TENANT, 'plan_id' => Plan::factory()->create($plan)->id, 'starts_at' => today()]);
        }

        $this->app->forgetScopedInstances();
    }

    /**
     * @return array<string, mixed>
     */
    private function subscription(Branch $branch, string $nationalId): array
    {
        return [
            'full_name' => 'مشترك',
            'national_id' => $nationalId,
            'phone' => '0591234567',
            'tariff_id' => Tariff::query()->value('id') ?? Tariff::factory()->residential()->create()->id,
            'branch_id' => $branch->id,
            'status' => 'active',
            'minimum_charge' => 0,
            'initial_reading' => 0,
        ];
    }
}
