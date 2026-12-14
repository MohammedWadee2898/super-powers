<?php

namespace Tests\Feature;

use App\Support\Branding\Brand;
use App\Support\Branding\CompanyForms;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Every page, printout and form shows the company's name and logo, in Super
 * Powers' one fixed look.
 */
class BrandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
    }

    public function test_the_adopted_install_shows_mas_name_and_logo_in_the_fixed_look(): void
    {
        $response = $this->get(route('login'));

        $response->assertInertia(fn ($page) => $page
            ->where('brand', [
                'name' => 'مصعب العجل وأحمد الكفارنة',
                'nameEnglish' => 'MA Trading',
                'logo' => '/images/logo-ma.svg',
                'printColor' => '#14213D',
            ]));
        $response->assertSee('data-ui-navigation="topbar"', false);
        $response->assertSee('<link rel="icon" href="/images/platform/icon.svg">', false);
        $response->assertDontSee('id="brand-colors"', false);
    }

    public function test_a_saved_name_and_logo_reach_pages_and_printouts_with_the_fixed_print_colour(): void
    {
        app(Brand::class)->update('شركة خليل للكهرباء', 'Khalil Power Co.', UploadedFile::fake()->image('khalil.png', 120, 60));
        $logo = Storage::disk('public')->url(Storage::disk('public')->files('brand')[0]);

        $this->get(route('login'))->assertInertia(fn ($page) => $page
            ->where('brand.name', 'شركة خليل للكهرباء')
            ->where('brand.nameEnglish', 'Khalil Power Co.')
            ->where('brand.logo', $logo)
            ->where('brand.printColor', '#14213D'));

        $layout = CompanyForms::defaultLayout();
        $this->assertSame('شركة خليل للكهرباء', $layout['header']['company']);
        $this->assertSame('Khalil Power Co.', $layout['header']['subtitle']);
    }

    public function test_the_trim_migration_keeps_only_the_name_and_main_logo_and_deletes_the_other_logos(): void
    {
        Storage::disk('public')->put('brand/main-1.png', 'main');
        Storage::disk('public')->put('brand/light-1.png', 'light');
        Storage::disk('public')->put('brand/print-1.png', 'print');
        Storage::disk('local')->put('brand/brand.json', json_encode([
            'version' => 1,
            'company' => ['name' => 'شركة قديمة', 'nameEnglish' => 'Old Co', 'shortName' => 'ق', 'tagline' => 'سطر'],
            'logos' => ['main' => 'brand/main-1.png', 'light' => 'brand/light-1.png', 'icon' => null, 'print' => 'brand/print-1.png'],
            'colors' => ['primary' => '#1E88E5'],
            'design' => ['preset' => 'soft'],
            'customCss' => 'body{color:red}',
        ]));
        $migration = require database_path('migrations/tenant/2026_12_16_000001_trim_brand_identity.php');

        $migration->up();
        $migration->up();

        $this->assertSame(['name' => 'شركة قديمة', 'nameEnglish' => 'Old Co', 'logo' => 'brand/main-1.png'], json_decode(Storage::disk('local')->get('brand/brand.json'), true));
        $this->assertSame(['brand/main-1.png'], Storage::disk('public')->files('brand'));
        $this->assertSame('شركة قديمة', app(Brand::class)->profile()['name']);
    }

    public function test_the_trim_migration_drops_a_hand_edited_logo_path_instead_of_failing(): void
    {
        Storage::disk('public')->put('brand/stray.png', 'stray');
        $migration = require database_path('migrations/tenant/2026_12_16_000001_trim_brand_identity.php');

        foreach (['../../.env', 'brand/../../.env', '/images/../../.env', 'https://evil.test/logo.png'] as $path) {
            Storage::disk('local')->put('brand/brand.json', json_encode(['company' => ['name' => 'شركة'], 'logos' => ['main' => $path]]));

            $migration->up();

            $this->assertNull(json_decode(Storage::disk('local')->get('brand/brand.json'), true)['logo'], $path);
        }

        $this->assertSame([], Storage::disk('public')->files('brand'));
    }
}
