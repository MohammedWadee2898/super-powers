<?php

namespace Tests\Feature\Platform;

use App\Enums\PlatformRole;
use App\Models\CompanyProvisioning;
use App\Models\Plan;
use App\Models\TenantPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The owner sets up the plans in the panel; nothing about them is in code.
 */
class PlanManagementTest extends TestCase
{
    use RefreshDatabase;
    use WorksOnThePlatform;

    /** @var array<string, mixed> */
    private const PLAN = [
        'name' => 'الذهبية',
        'description' => 'لشبكة كبيرة.',
        'price' => '49.50',
        'currency' => 'USD',
        'billing_period' => 'yearly',
        'max_subscriptions' => 2000,
        'max_branches' => 4,
        'max_users' => '',
        'features' => ['messages', 'mobile_app'],
        'sort_order' => 2,
        'show_on_landing' => false,
        'highlighted' => true,
    ];

    public function test_the_example_plans_are_ready_to_edit(): void
    {
        $this->assertSame(['الأساسية', 'المتقدمة', 'الشركات'], Plan::query()->ordered()->pluck('name')->all());
        $this->assertSame(1, Plan::query()->where('highlighted', true)->count());
    }

    public function test_the_owner_adds_a_plan_and_it_takes_the_most_requested_mark(): void
    {
        $this->signInToThePanel();

        $this->post($this->panel('/plans'), self::PLAN)->assertRedirect($this->panel('/plans'))->assertSessionHasNoErrors();

        $plan = Plan::query()->where('name', 'الذهبية')->sole();
        $this->assertSame(['49.50', 2000, 4, null, ['messages', 'mobile_app']], [$plan->price, $plan->max_subscriptions, $plan->max_branches, $plan->max_users, $plan->features]);
        $this->assertSame([$plan->id], Plan::query()->where('highlighted', true)->pluck('id')->all());
        $this->assertDatabaseHas('platform_audit_log', ['action' => 'plan.created']);
    }

    public function test_a_plan_needs_a_name_a_period_and_an_order_and_known_features(): void
    {
        $this->signInToThePanel();

        $this->post($this->panel('/plans'), ['features' => ['teleport']])->assertSessionHasErrors([
            'name' => 'حقل اسم الخطة مطلوب.',
            'billing_period' => 'حقل مدة الفوترة مطلوب.',
            'sort_order' => 'حقل الترتيب مطلوب.',
            'features.0',
        ]);
    }

    public function test_the_landing_page_shows_four_plans_at_most(): void
    {
        Plan::factory()->create(['show_on_landing' => true]);
        $this->signInToThePanel();

        $this->post($this->panel('/plans'), [...self::PLAN, 'show_on_landing' => true])
            ->assertSessionHasErrors(['show_on_landing' => 'تعرض صفحة الهبوط 4 خطط على الأكثر. أخفِ خطة أخرى أولاً.']);
    }

    public function test_the_owner_edits_a_plan(): void
    {
        $plan = Plan::factory()->create();
        $this->signInToThePanel();

        $this->get($this->panel("/plans/{$plan->id}/edit"))->assertInertia(fn ($page) => $page->component('Platform/Plans/Edit')->where('plan.id', $plan->id));
        $this->put($this->panel("/plans/{$plan->id}"), [...self::PLAN, 'max_users' => 7])->assertSessionHasNoErrors();

        $this->assertSame(7, $plan->fresh()->max_users);
        $this->assertDatabaseHas('platform_audit_log', ['action' => 'plan.updated']);
    }

    public function test_a_plan_a_company_is_on_cannot_be_deleted_and_others_can(): void
    {
        $used = Plan::factory()->create();
        TenantPlan::query()->create(['tenant_id' => self::TENANT, 'plan_id' => $used->id, 'starts_at' => today()]);
        $unused = Plan::factory()->create();
        $this->signInToThePanel();

        $this->delete($this->panel("/plans/{$used->id}"))->assertSessionHasErrors('delete');
        $awaited = Plan::factory()->create();
        CompanyProvisioning::query()->create(['tenant_id' => 'north', 'name' => 'الشمال', 'domain' => 'north.test', 'admin_username' => 'admin', 'admin_name' => 'مدير', 'company_status' => 'active', 'plan_id' => $awaited->id]);
        $this->delete($this->panel("/plans/{$awaited->id}"))->assertSessionHasErrors(['delete' => 'لا يمكن حذف خطة شركةٍ قيد التجهيز. انتظر حتى تجهز ثم انقلها إلى خطة أخرى.']);
        $this->assertModelExists($awaited);
        $this->delete($this->panel("/plans/{$unused->id}"))->assertSessionHasNoErrors();

        $this->assertModelExists($used);
        $this->assertModelMissing($unused);
    }

    public function test_only_the_owner_changes_plans(): void
    {
        $plan = Plan::factory()->create();
        $this->signInToThePanel(PlatformRole::Finance);

        $this->get($this->panel('/plans'))->assertOk();
        $this->post($this->panel('/plans'), self::PLAN)->assertForbidden();
        $this->put($this->panel("/plans/{$plan->id}"), self::PLAN)->assertForbidden();
        $this->delete($this->panel("/plans/{$plan->id}"))->assertForbidden();
    }
}
