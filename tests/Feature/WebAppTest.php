<?php

namespace Tests\Feature;

use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * The field app on the web at /app: its page on a company's address knows
 * the company, hashed files are cached for good, every other path is the
 * page, and nothing outside the build is ever served.
 */
class WebAppTest extends TestCase
{
    use RefreshDatabase;

    private string $build;

    protected function setUp(): void
    {
        parent::setUp();
        $this->build = storage_path('framework/testing/web-app-'.uniqid());
        File::ensureDirectoryExists($this->build.'/_expo/static/js/web');
        File::put($this->build.'/index.html', '<!doctype html><html><head><title>Super Powers</title></head><body><div id="root"></div></body></html>');
        File::put($this->build.'/_expo/static/js/web/entry-abc123.js', 'console.log(1)');
        File::put($this->build.'/sw.js', 'self.addEventListener("fetch", () => {})');
        File::put(storage_path('framework/testing/secret.txt'), 'not for you');
        config(['powercollect.web_app.directory' => $this->build]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->build);
        File::delete(storage_path('framework/testing/secret.txt'));
        parent::tearDown();
    }

    /**
     * A GET of exactly this address: the test client drops a trailing slash
     * (/app/ would arrive as /app), a real server keeps it.
     */
    private function visit(string $uri): TestResponse
    {
        $request = Request::create(str_starts_with($uri, 'http') ? $uri : 'http://localhost'.$uri);

        return TestResponse::fromBaseResponse($this->app->make(HttpKernel::class)->handle($request), $request);
    }

    public function test_the_page_on_a_company_address_knows_its_company_and_is_isolated(): void
    {
        $page = $this->visit('/app/')->assertOk()
            ->assertHeader('Content-Type', 'text/html; charset=utf-8')
            ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin')
            ->assertHeader('Cross-Origin-Embedder-Policy', 'require-corp')
            ->assertHeader('Cache-Control', 'no-cache, private');

        $this->assertStringContainsString('<meta name="sp-company" content="', $page->getContent());
        $this->assertStringContainsString('&quot;code&quot;:&quot;test&quot;', $page->getContent());
        $policy = $page->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("script-src 'self' 'wasm-unsafe-eval'", $policy);
        $this->assertStringNotContainsString('unsafe-eval\'', str_replace("'wasm-unsafe-eval'", '', $policy));
        // Scripts only from this site (no inline script); a worker also from blob: (expo-sqlite), which only those scripts can make.
        $this->assertStringContainsString("worker-src 'self' blob:", $policy);
        $this->assertStringNotContainsString("'unsafe-inline'", str_replace("style-src 'self' 'unsafe-inline'", '', $policy));
        $this->assertSame([], $page->headers->getCookies());
    }

    public function test_the_apps_address_ends_in_a_slash_its_service_workers_scope(): void
    {
        $this->get('/app?from=site')->assertStatus(301)->assertRedirect('/app/?from=site');
        $this->visit('/app/')->assertOk();
    }

    public function test_an_address_with_a_nul_byte_is_not_found(): void
    {
        File::put($this->build.'/login.html', '<!doctype html><html><head></head><body>تسجيل الدخول</body></html>');

        $this->get('/app/%00')->assertNotFound();
        $this->get('/app/login%00')->assertNotFound();
        $this->get('/app/_expo/static/js/web/entry-abc123.js%00.png')->assertNotFound();
    }

    public function test_every_path_of_the_app_is_its_page(): void
    {
        $this->get('/app/collections/5/pay')->assertOk()->assertSee('<div id="root">', false);
        $this->get('/app/readings/box/7')->assertOk()->assertSee('<div id="root">', false);
    }

    public function test_the_sign_in_screen_is_its_prerendered_page_with_the_company(): void
    {
        File::put($this->build.'/login.html', '<!doctype html><html><head></head><body><div id="root">تسجيل الدخول</div></body></html>');
        File::put($this->build.'/home.html', '<!doctype html><html><head></head><body>not served</body></html>');

        $login = $this->get('/app/login')->assertOk()->assertSee('تسجيل الدخول')->assertSee('name="sp-company"', false)
            ->assertHeader('Cache-Control', 'no-cache, private')
            ->assertHeader('Cross-Origin-Embedder-Policy', 'require-corp');
        // The same policy as the app's page: no inline script.
        $this->assertSame($this->visit('/app/')->headers->get('Content-Security-Policy'), $login->headers->get('Content-Security-Policy'));
        $this->visit('/app/login/')->assertOk()->assertSee('تسجيل الدخول');
        // Only the screens that render alike for everyone; any other address is the app's page.
        $this->get('/app/home')->assertOk()->assertDontSee('not served');
        $this->get('/app/company')->assertOk()->assertSee('<div id="root"></div>', false);
    }

    public function test_hashed_files_are_cached_for_good_and_others_are_checked_each_time(): void
    {
        $this->get('/app/_expo/static/js/web/entry-abc123.js')->assertOk()
            ->assertHeader('Content-Type', 'text/javascript; charset=utf-8')
            ->assertHeader('Cache-Control', 'immutable, max-age=31536000, public');
        $this->get('/app/sw.js')->assertOk()->assertHeader('Cache-Control', 'no-cache, public')->assertHeader('Service-Worker-Allowed', '/app/');
    }

    public function test_a_missing_file_or_one_outside_the_build_is_not_found(): void
    {
        $this->get('/app/_expo/static/js/web/entry-missing.js')->assertNotFound();
        $this->get('/app/logo.png')->assertNotFound();
        $this->get('/app/../../secret.txt')->assertNotFound();
        $this->get('/app/%2e%2e/%2e%2e/secret.txt')->assertNotFound();
    }

    public function test_on_the_platforms_address_the_page_asks_for_the_company(): void
    {
        $page = $this->visit('http://superpowers.test/app/')->assertOk();

        $this->assertStringNotContainsString('sp-company', $page->getContent());
    }

    public function test_without_a_build_there_is_no_app(): void
    {
        config(['powercollect.web_app.directory' => $this->build.'/missing']);

        $this->visit('/app/')->assertNotFound();
    }
}
