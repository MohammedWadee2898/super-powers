<?php

namespace Tests\Feature;

use App\Support\Branding\Brand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Yaml\Yaml;
use Tests\TestCase;

/**
 * The field app's brand: the company's name and logo with Super Powers'
 * fixed fonts and colours, under the keys the installed apps already read.
 */
class MobileBrandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
    }

    public function test_the_app_gets_the_companys_name_and_logo_with_the_fixed_palette(): void
    {
        $required = Yaml::parseFile(__DIR__.'/mobile-api-contract.yaml')['components']['schemas']['BrandColors']['required'];

        $response = $this->getJson(route('mobile.v1.brand'))->assertOk()
            ->assertJsonPath('company', ['name' => 'مصعب العجل وأحمد الكفارنة', 'short_name' => 'مصعب العجل وأحمد الكفارنة', 'tagline' => null])
            ->assertJsonPath('logos', ['main' => url('/images/logo-ma.svg'), 'light' => url('/images/logo-ma.svg'), 'icon' => url('/images/logo-ma.svg')])
            ->assertJsonPath('fonts', ['body' => 'zain', 'heading' => 'zain'])
            // Super Powers' navy with white on it in the light theme, its amber with navy on it in the dark.
            ->assertJsonPath('colors.light.brand_fill', '#14213D')
            ->assertJsonPath('colors.light.brand_fill_ink', '#FFFFFF')
            ->assertJsonPath('colors.dark.brand_fill', '#F5A524')
            ->assertJsonPath('colors.dark.brand_fill_ink', '#14213D')
            ->assertJsonPath('colors.light.action', '#24272E');

        foreach (['light', 'dark'] as $theme) {
            $this->assertSame($required, array_keys($response->json("colors.$theme")));
        }

        $this->assertSame($response->json(), $this->getJson('/api/v2/brand')->json());
    }

    public function test_a_new_logo_reaches_the_app_and_changes_only_the_name_and_logos(): void
    {
        $before = $this->getJson(route('mobile.v1.brand'))->json();

        app(Brand::class)->update('شركة خليل', null, UploadedFile::fake()->image('khalil.png', 120, 60));
        $after = $this->getJson(route('mobile.v1.brand'))->assertOk()->json();

        $this->assertSame('شركة خليل', $after['company']['name']);
        $this->assertStringStartsWith(url('/storage/brand/logo-'), $after['logos']['main']);
        $this->assertSame([$before['fonts'], $before['colors']], [$after['fonts'], $after['colors']]);
        $this->assertNotSame($before['fingerprint'], $after['fingerprint']);
    }

    /**
     * The installed Flutter app ships this look (frozen from its assets in
     * tests/Feature/fixtures/mobile-v1); API v1's default must stay it. Remove together with API v1.
     */
    public function test_the_look_the_app_ships_with_is_the_servers_default(): void
    {
        $shipped = json_decode((string) file_get_contents(base_path('tests/Feature/fixtures/mobile-v1/brand_default.json')), true, flags: JSON_THROW_ON_ERROR);
        $server = $this->getJson(route('mobile.v1.brand'))->json();

        $this->assertSame([$server['company'], $server['fonts'], $server['colors']], [$shipped['company'], $shipped['fonts'], $shipped['colors']]);
    }
}
