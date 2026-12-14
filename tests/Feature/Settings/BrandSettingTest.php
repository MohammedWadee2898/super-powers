<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use App\Support\Branding\Brand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The company's name and one small logo, set by the Super Admin from
 * Settings: the logo is checked for type, size and dimensions, a replaced
 * one is deleted, and nothing else about the look can be set.
 */
class BrandSettingTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
        $this->superAdmin = User::factory()->superAdmin()->create();
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function form(array $changes = []): array
    {
        return ['name' => 'شركة خليل للكهرباء', 'nameEnglish' => 'Khalil Power Co.', ...$changes];
    }

    public function test_only_the_super_admin_sets_the_name_and_logo(): void
    {
        $branchAdmin = User::factory()->branchAdmin()->create();

        $this->actingAs($branchAdmin)->get(route('settings.appearance.edit'))->assertForbidden();
        $this->actingAs($branchAdmin)->post(route('settings.appearance.update'), $this->form())->assertForbidden();

        $this->actingAs($this->superAdmin)->get(route('settings.appearance.edit'))
            ->assertInertia(fn ($page) => $page
                ->component('Settings/Appearance')
                ->where('profile', ['name' => 'مصعب العجل وأحمد الكفارنة', 'nameEnglish' => 'MA Trading', 'hasOwnLogo' => false])
                ->where('logoRules.maxKilobytes', 200)
                ->where('logoRules.maxPixels', 512)
                ->where('can.manageBrand', true));
    }

    public function test_saving_reaches_every_page_and_colours_or_design_sent_along_are_ignored(): void
    {
        $this->actingAs($this->superAdmin)
            ->post(route('settings.appearance.update'), $this->form([
                'logo' => UploadedFile::fake()->image('khalil.png', 200, 100),
                'colors' => ['primary' => '#FF0000'],
                'design' => ['preset' => 'soft'],
                'customCss' => 'body{display:none}',
            ]))
            ->assertRedirect(route('settings.appearance.edit'))
            ->assertSessionHas('status', 'brand-updated');

        $files = Storage::disk('public')->files('brand');
        $this->assertCount(1, $files);
        $this->assertSame(['name', 'nameEnglish', 'logo'], array_keys(json_decode(Storage::disk('local')->get('brand/brand.json'), true)));

        $this->get(route('dashboard'))
            ->assertInertia(fn ($page) => $page
                ->where('brand.name', 'شركة خليل للكهرباء')
                ->where('brand.logo', Storage::disk('public')->url($files[0]))
                ->where('brand.printColor', '#14213D'))
            ->assertDontSee('#FF0000')
            ->assertDontSee('display:none');
    }

    public function test_replacing_the_logo_deletes_the_old_file_and_removing_it_shows_the_default_again(): void
    {
        $this->actingAs($this->superAdmin)->post(route('settings.appearance.update'), $this->form(['logo' => UploadedFile::fake()->image('first.png', 100, 100)]));
        $first = Storage::disk('public')->files('brand');

        $this->post(route('settings.appearance.update'), $this->form(['logo' => UploadedFile::fake()->image('second.webp', 300, 300)]))->assertSessionHasNoErrors();
        $second = Storage::disk('public')->files('brand');
        $this->assertCount(1, $second);
        $this->assertNotSame($first, $second);
        $this->assertStringEndsWith('.webp', $second[0]);

        $this->post(route('settings.appearance.update'), $this->form())->assertSessionHasNoErrors();
        $this->assertSame($second, Storage::disk('public')->files('brand'));

        $this->post(route('settings.appearance.update'), $this->form(['remove_logo' => true]))->assertSessionHasNoErrors();
        $this->assertSame([], Storage::disk('public')->files('brand'));
        $this->assertSame('/images/logo-ma.svg', app(Brand::class)->logoUrl());
    }

    public function test_a_logo_must_be_a_small_png_jpeg_or_webp_image(): void
    {
        $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><rect width="10" height="10"/></svg>');

        foreach ([
            'SVG' => $svg,
            'GIF' => UploadedFile::fake()->image('logo.gif', 100, 100),
            'over 200 KB' => UploadedFile::fake()->image('logo.png', 100, 100)->size(201),
            'wider than 512 px' => UploadedFile::fake()->image('logo.png', 513, 100),
            'taller than 512 px' => UploadedFile::fake()->image('logo.jpg', 100, 513),
        ] as $file) {
            $this->actingAs($this->superAdmin)->from(route('settings.appearance.edit'))
                ->post(route('settings.appearance.update'), $this->form(['logo' => $file]))
                ->assertSessionHasErrors('logo');
        }

        $this->assertSame([], Storage::disk('public')->files('brand'));
        $this->assertFalse(Storage::disk('local')->exists('brand/brand.json'));

        $this->post(route('settings.appearance.update'), $this->form(['logo' => UploadedFile::fake()->image('logo.jpg', 512, 512)->size(200)]))
            ->assertSessionHasNoErrors();
    }

    public function test_a_save_waits_for_another_save_of_the_same_company_and_never_sweeps_its_logo(): void
    {
        $this->actingAs($this->superAdmin)->post(route('settings.appearance.update'), $this->form(['logo' => UploadedFile::fake()->image('first.png', 100, 100)]));
        $kept = Storage::disk('public')->files('brand');
        $otherSave = Cache::lock('brand-update:'.tenant()->getTenantKey(), 30);
        $otherSave->get();

        $this->post(route('settings.appearance.update'), $this->form(['logo' => UploadedFile::fake()->image('second.png', 100, 100)]))
            ->assertSessionHasErrors('logo');

        $otherSave->release();
        $this->assertSame($kept, Storage::disk('public')->files('brand'));
        $this->assertSame(Storage::disk('public')->url($kept[0]), app(Brand::class)->logoUrl());
    }

    public function test_the_name_is_required(): void
    {
        $this->actingAs($this->superAdmin)->post(route('settings.appearance.update'), $this->form(['name' => '']))
            ->assertSessionHasErrors('name');
    }
}
