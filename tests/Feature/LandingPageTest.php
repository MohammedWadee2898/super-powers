<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class LandingPageTest extends TestCase
{
    /** @var array<string, string|int> */
    private const VALID_REQUEST = [
        'company_name' => 'مولدات النور',
        'contact_name' => 'أحمد',
        'phone' => '+970 599 123456',
        'subscriber_count' => 350,
        'plan' => 'advanced',
        'note' => 'نريد عرضاً تجريبياً.',
    ];

    public function test_a_guest_sees_the_landing_page_in_the_platform_identity_with_the_plans(): void
    {
        config(['landing.whatsapp_number' => '']);

        $this->get('/landing')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Landing/Index')
                ->where('platform.nameEnglish', 'Super Powers')
                ->where('platform.logos.main', '/images/platform/logo.svg')
                ->has('plans', 3)
                ->where('plans.1.featured', true)
                ->where('whatsappNumber', null));
    }

    public function test_the_whatsapp_number_comes_from_the_configuration(): void
    {
        config(['landing.whatsapp_number' => '970599000000']);

        $this->get('/landing')->assertInertia(fn (AssertableInertia $page) => $page->where('whatsappNumber', '970599000000'));
    }

    public function test_the_app_root_still_sends_a_guest_to_the_sign_in(): void
    {
        $this->get('/')->assertRedirect('/login');
    }

    public function test_a_valid_request_is_logged_and_acknowledged(): void
    {
        Log::spy();

        $this->post('/landing/requests', self::VALID_REQUEST)
            ->assertRedirect('/landing')
            ->assertInertiaFlash('signupRequestSent', true);

        Log::shouldHaveReceived('info')->once()->withArgs(fn (string $message, array $context): bool => $message === 'Landing subscription request received.'
            && $context['company_name'] === 'مولدات النور'
            && $context['plan'] === 'advanced');
    }

    public function test_a_request_needs_the_company_the_contact_and_the_phone(): void
    {
        $this->from('/landing')->post('/landing/requests', [])
            ->assertRedirect('/landing')
            ->assertSessionHasErrors([
                'company_name' => 'حقل اسم الشركة مطلوب.',
                'contact_name' => 'حقل اسم المسؤول مطلوب.',
                'phone' => 'حقل رقم الهاتف مطلوب.',
            ]);
    }

    public function test_a_request_refuses_a_phone_that_is_not_a_number_and_an_unknown_plan(): void
    {
        $this->from('/landing')->post('/landing/requests', [...self::VALID_REQUEST, 'phone' => 'call me', 'plan' => 'gold'])
            ->assertSessionHasErrors([
                'phone' => 'صيغة حقل رقم الهاتف غير صالحة.',
                'plan' => 'القيمة المحددة لحقل الخطة غير صالحة.',
            ]);
    }

    public function test_requests_from_one_visitor_are_limited_and_the_visitor_stays_on_the_page(): void
    {
        Log::spy();

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->post('/landing/requests', self::VALID_REQUEST)->assertSessionHasNoErrors();
        }

        $this->from('/landing')->post('/landing/requests', self::VALID_REQUEST)
            ->assertRedirect('/landing')
            ->assertSessionHasErrors(['form' => 'أُرسلت طلبات كثيرة من هذا الجهاز. حاول بعد 10 دقيقة، أو تواصل عبر واتساب.']);

        Log::shouldHaveReceived('info')->times(10);
    }
}
