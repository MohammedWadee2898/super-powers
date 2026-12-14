<?php

namespace Tests\Feature\Platform;

use App\Enums\PlatformRole;
use App\Models\PlatformAuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * The owner names the platform and replaces its logos from the panel; the
 * landing page shows them. No file in the repository is edited.
 */
class PlatformIdentityTest extends TestCase
{
    use RefreshDatabase;
    use WorksOnThePlatform;

    public function test_the_owner_renames_the_platform_and_replaces_a_logo(): void
    {
        // After leaving the company, which puts the disks back as they were.
        $this->signInToThePanel();
        Storage::fake('public');

        $this->post($this->panel('/identity'), ['name' => 'قوى خارقة', 'nameEnglish' => 'Super Powers Co', 'tagline' => 'سطر جديد', 'logos' => ['main' => UploadedFile::fake()->image('logo.png', 400, 80)]])
            ->assertSessionHasNoErrors();
        $first = Storage::disk('public')->files('platform');
        $this->post($this->panel('/identity'), ['name' => 'قوى خارقة', 'nameEnglish' => 'Super Powers Co', 'tagline' => 'سطر جديد', 'logos' => ['main' => UploadedFile::fake()->image('logo.webp', 400, 80)]])
            ->assertSessionHasNoErrors();

        $files = Storage::disk('public')->files('platform');
        $this->assertCount(1, $files);
        $this->assertNotSame($first, $files);
        $this->get(self::PLATFORM)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('platform.name', 'قوى خارقة')
            ->where('platform.nameEnglish', 'Super Powers Co')
            ->where('platform.tagline', 'سطر جديد')
            ->where('platform.logos.main', Storage::disk('public')->url($files[0]))
            ->where('platform.logos.light', '/images/platform/logo-light.svg'));
        $this->assertSame(2, PlatformAuditLog::query()->where('action', 'identity.updated')->count());
    }

    public function test_a_name_left_empty_goes_back_to_the_default(): void
    {
        $this->signInToThePanel();

        $this->post($this->panel('/identity'), ['name' => 'قوى خارقة', 'nameEnglish' => 'Super Powers Co', 'tagline' => 'سطر جديد'])->assertSessionHasNoErrors();
        $this->post($this->panel('/identity'), ['name' => 'قوى خارقة', 'nameEnglish' => 'Super Powers Co', 'tagline' => ''])->assertSessionHasNoErrors();

        $this->get(self::PLATFORM)->assertInertia(fn (AssertableInertia $page) => $page->where('platform.tagline', 'منصة إدارة وتحصيل اشتراكات المولدات'));
    }

    public function test_a_logo_must_be_a_small_raster_image(): void
    {
        // After leaving the company, which puts the disks back as they were.
        $this->signInToThePanel();
        Storage::fake('public');
        $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');

        $this->post($this->panel('/identity'), ['name' => 'س', 'nameEnglish' => 'S', 'logos' => ['main' => $svg, 'icon' => UploadedFile::fake()->image('icon.png')->size(2048)]])
            ->assertSessionHasErrors(['logos.main', 'logos.icon']);

        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_only_the_owner_changes_the_identity(): void
    {
        $this->signInToThePanel(PlatformRole::Support);

        $this->post($this->panel('/identity'), ['name' => 'س', 'nameEnglish' => 'S'])->assertForbidden();
    }
}
