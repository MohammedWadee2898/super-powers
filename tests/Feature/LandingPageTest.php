<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\SignupRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Platform\WorksOnThePlatform;
use Tests\TestCase;

/**
 * The landing page, on the platform's own domain, with the plans the owner
 * shows from the panel, and the request to join kept for the panel's inbox.
 */
class LandingPageTest extends TestCase
{
    use RefreshDatabase;
    use WorksOnThePlatform;

    /** @var array<string, string|int> */
    private const VALID_REQUEST = [
        'company_name' => 'مولدات النور',
        'contact_name' => 'أحمد',
        'phone' => '+970 599 123456',
        'subscriber_count' => 350,
        'note' => 'نريد عرضاً تجريبياً.',
    ];

    public function test_a_guest_sees_the_landing_page_in_the_platform_identity_with_the_plans_shown_on_it(): void
    {
        config(['landing.whatsapp_number' => '']);
        Plan::factory()->create(['name' => 'مخفية', 'show_on_landing' => false]);
        Plan::factory()->create(['name' => 'الأولى', 'show_on_landing' => true, 'sort_order' => 0, 'max_users' => 2, 'price' => '20.00', 'currency' => 'USD', 'features' => ['messages']]);
        $this->leaveTheCompany();

        $this->get(self::PLATFORM)
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Landing/Index')
                ->where('platform.nameEnglish', 'Super Powers')
                ->where('platform.logos.main', '/images/platform/logo.svg')
                ->has('plans', 4)
                ->where('plans.0.name', 'الأولى')
                ->where('plans.0.price', '20')
                ->where('plans.0.limits.2', ['label' => 'المستخدمون', 'value' => '2'])
                ->where('plans.0.features', ['الرسائل SMS وواتساب'])
                ->where('plans.2.featured', true)
                ->where('plans.3.limits.0.value', 'غير محدود')
                ->where('whatsappNumber', null));
    }

    public function test_the_whatsapp_number_comes_from_the_configuration(): void
    {
        config(['landing.whatsapp_number' => '970599000000']);
        $this->leaveTheCompany();

        $this->get(self::PLATFORM)->assertInertia(fn (AssertableInertia $page) => $page->where('whatsappNumber', '970599000000'));
    }

    public function test_the_app_download_is_offered_only_with_a_release_on_the_landing_and_sign_in_pages(): void
    {
        $directory = sys_get_temp_dir().'/sp-landing-release-'.getmypid();
        File::ensureDirectoryExists($directory);
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($directory));
        config(['powercollect.mobile_app.directory' => $directory, 'powercollect.mobile_app.github_token' => null]);
        $this->leaveTheCompany();

        $this->get(self::PLATFORM)->assertInertia(fn (AssertableInertia $page) => $page->where('appDownloadUrl', null));
        $this->get(self::PLATFORM.'/login')->assertInertia(fn (AssertableInertia $page) => $page->where('appDownloadUrl', null));

        $url = 'https://github.com/MohammedWadee2898/super-powers/releases/download/mobile-v1.2.3/powercollect.apk';
        File::put("{$directory}/release.json", json_encode(['type' => 'release', 'version' => '1.2.3', 'size' => 1024, 'sha256' => str_repeat('a', 64), 'download_url' => $url]));

        $this->get(self::PLATFORM)->assertInertia(fn (AssertableInertia $page) => $page->where('appDownloadUrl', self::PLATFORM.'/app/download'));
        $this->get(self::PLATFORM.'/login')->assertInertia(fn (AssertableInertia $page) => $page->where('appDownloadUrl', self::PLATFORM.'/app/download'));
        $this->get(self::PLATFORM.'/app/download')->assertRedirect($url);
    }

    public function test_the_landing_page_is_not_on_a_company_address_and_the_company_root_still_signs_in(): void
    {
        $this->leaveTheCompany();

        $this->get('http://localhost/landing')->assertNotFound();
        $this->get('http://localhost/')->assertRedirect('/login');
    }

    public function test_a_valid_request_is_kept_for_the_panel_and_acknowledged(): void
    {
        $plan = Plan::query()->where('show_on_landing', true)->firstOrFail();
        $this->leaveTheCompany();

        $this->post(self::PLATFORM.'/requests', [...self::VALID_REQUEST, 'plan' => (string) $plan->id])
            ->assertRedirect(self::PLATFORM)
            ->assertInertiaFlash('signupRequestSent', true);

        $request = SignupRequest::query()->sole();
        $this->assertSame(['مولدات النور', 'أحمد', '+970 599 123456', 350, $plan->id, 'new'], [$request->company_name, $request->contact_name, $request->phone, $request->subscriber_count, $request->plan_id, $request->status->value]);
    }

    public function test_a_request_needs_the_company_the_contact_and_the_phone(): void
    {
        $this->leaveTheCompany();

        $this->from(self::PLATFORM)->post(self::PLATFORM.'/requests', [])
            ->assertRedirect(self::PLATFORM)
            ->assertSessionHasErrors([
                'company_name' => 'حقل اسم الشركة مطلوب.',
                'contact_name' => 'حقل اسم المسؤول مطلوب.',
                'phone' => 'حقل رقم الهاتف مطلوب.',
            ]);
        $this->assertSame(0, SignupRequest::query()->count());
    }

    public function test_a_request_refuses_a_phone_that_is_not_a_number_and_a_plan_not_on_offer(): void
    {
        $hidden = Plan::factory()->create(['show_on_landing' => false]);
        $this->leaveTheCompany();

        $this->from(self::PLATFORM)->post(self::PLATFORM.'/requests', [...self::VALID_REQUEST, 'phone' => 'call me', 'plan' => (string) $hidden->id])
            ->assertSessionHasErrors([
                'phone' => 'صيغة حقل رقم الهاتف غير صالحة.',
                'plan' => 'القيمة المحددة لحقل الخطة غير صالحة.',
            ]);
    }

    public function test_requests_from_one_visitor_are_limited_and_the_visitor_stays_on_the_page(): void
    {
        $this->leaveTheCompany();

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->post(self::PLATFORM.'/requests', self::VALID_REQUEST)->assertSessionHasNoErrors();
        }

        $this->from(self::PLATFORM)->post(self::PLATFORM.'/requests', self::VALID_REQUEST)
            ->assertRedirect(self::PLATFORM)
            ->assertSessionHasErrors(['form' => 'أُرسلت طلبات كثيرة من هذا الجهاز. حاول بعد 10 دقيقة، أو تواصل عبر واتساب.']);

        $this->assertSame(10, SignupRequest::query()->count());
    }
}
