<?php

namespace Tests\Feature\ApiV2;

use App\Models\Subscription;
use App\Models\User;
use App\Support\Branding\MobileBrand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * What every API v2 answer shares: the one Arabic error shape with a stable
 * code (no model names), the build check, the brand and the version.
 */
class ApiV2FoundationTest extends TestCase
{
    use CallsApiV2;
    use RefreshDatabase;

    public function test_the_version_check_has_its_own_generous_limit_apart_from_the_brand(): void
    {
        foreach (range(1, 70) as $ignored) {
            $this->getJson('/api/v2/app/version')->assertOk();
        }

        $this->getJson('/api/v2/brand')->assertOk();
    }

    public function test_a_missing_or_unknown_token_is_unauthenticated_in_arabic(): void
    {
        $this->asApp()->getJson('/api/v2/me')
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'انتهت الجلسة. سجّل الدخول مرة أخرى.', 'code' => 'unauthenticated']);

        $this->withToken('not-a-token')->getJson('/api/v2/me')->assertUnauthorized()->assertJsonPath('code', 'unauthenticated');
    }

    public function test_a_record_outside_the_branch_is_not_found_without_naming_the_model(): void
    {
        $collector = User::factory()->collector()->create();
        $other = Subscription::factory()->create();

        $response = $this->asApp($collector)->withHeader('X-Request-Id', 'req-42')->getJson("/api/v2/subscriptions/{$other->id}")
            ->assertNotFound()
            ->assertExactJson(['message' => 'غير موجود، أو خارج فرعك.', 'code' => 'not_found', 'request_id' => 'req-42']);

        $this->assertStringNotContainsString('App\\Models', $response->getContent());
    }

    public function test_a_refusal_and_a_wrong_method_carry_their_codes(): void
    {
        $reader = User::factory()->dataEntry()->create();

        $this->asApp($reader)->getJson('/api/v2/collections/today')
            ->assertForbidden()->assertExactJson(['message' => 'لا تملك صلاحية تنفيذ هذا الإجراء.', 'code' => 'forbidden']);
        $this->deleteJson('/api/v2/me')->assertMethodNotAllowed()->assertJsonPath('code', 'method_not_allowed');
    }

    public function test_a_validation_failure_lists_the_field_errors_in_arabic(): void
    {
        $this->asApp()->postJson('/api/v2/auth/login', [])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'validation_failed')
            ->assertJsonPath('message', 'اكتب اسم المستخدم.')
            ->assertJsonPath('errors.username.0', 'اكتب اسم المستخدم.')
            ->assertJsonPath('errors.password.0', 'اكتب كلمة المرور.');
    }

    public function test_a_server_error_says_only_that_something_went_wrong(): void
    {
        $this->mock(MobileBrand::class)->shouldReceive('payload')->andThrow(new \RuntimeException('SQLSTATE secret detail'));

        $response = $this->asApp()->getJson('/api/v2/brand')->assertStatus(500)->assertJsonPath('code', 'server_error');

        $this->assertStringNotContainsString('SQLSTATE', $response->getContent());
    }

    public function test_an_app_below_the_minimum_build_is_told_to_update_except_to_read_the_version(): void
    {
        config(['powercollect.mobile_app_min_build' => 200, 'powercollect.mobile_app_url' => 'https://store.example/app']);

        $this->asApp()->getJson('/api/v2/brand')
            ->assertStatus(426)
            ->assertJsonPath('code', 'upgrade_required')
            ->assertJsonPath('update.min_build', 200)
            ->assertJsonPath('update.store_url', 'https://store.example/app');
        $this->getJson('/api/v2/app/version')->assertOk()->assertJsonPath('min_build', 200)->assertJsonPath('latest_build', 200);
        $this->withHeader('X-App-Build', '200')->getJson('/api/v2/brand')->assertOk();
    }

    public function test_the_brand_is_public_and_answers_304_while_unchanged(): void
    {
        $fingerprint = $this->asApp()->getJson('/api/v2/brand')
            ->assertOk()->assertJsonStructure(['fingerprint', 'company' => ['name'], 'logos', 'fonts', 'colors' => ['light', 'dark']])
            ->assertHeader('ETag', '"'.app(MobileBrand::class)->payload()['fingerprint'].'"')
            ->json('fingerprint');

        $this->withHeader('If-None-Match', '"'.$fingerprint.'"')->get('/api/v2/brand')->assertStatus(304);
        $this->withHeader('If-None-Match', '"stale"')->getJson('/api/v2/brand')->assertOk();
    }

    public function test_reads_are_rate_limited_per_token_with_retry_after(): void
    {
        $user = User::factory()->collector()->create();
        $this->asApp($user);
        for ($request = 0; $request < 240; $request++) {
            $this->getJson('/api/v2/me')->assertOk();
        }

        $this->getJson('/api/v2/me')->assertTooManyRequests()->assertJsonPath('code', 'rate_limited')->assertHeader('Retry-After')->assertJsonStructure(['retry_after']);
    }
}
