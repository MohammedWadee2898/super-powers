<?php

namespace Tests\Feature\Platform;

use App\Enums\PlatformRole;
use App\Models\PlatformAdmin;

/**
 * Requests to the platform's own domain (superpowers.test, phpunit.xml),
 * outside any company, as a fresh request there would be.
 */
trait WorksOnThePlatform
{
    protected const PLATFORM = 'http://superpowers.test';

    /**
     * Midday, where the server's day (UTC) and the companies' business day
     * (Gaza) are the same date: a test about the two differing sets its own time.
     */
    protected function setUpWorksOnThePlatform(): void
    {
        $this->travelTo(now()->setTime(12, 0));
    }

    protected function leaveTheCompany(): void
    {
        tenancy()->end();
    }

    protected function panel(string $path = ''): string
    {
        return self::PLATFORM.'/panel'.$path;
    }

    protected function admin(PlatformRole $role = PlatformRole::Owner): PlatformAdmin
    {
        return PlatformAdmin::factory()->role($role)->create();
    }

    /**
     * Leave the company, then sign in to the panel (leaving a company
     * forgets who was signed in).
     */
    protected function signInToThePanel(PlatformRole $role = PlatformRole::Owner): PlatformAdmin
    {
        $admin = $this->admin($role);
        $this->leaveTheCompany();
        $this->actingAs($admin, 'platform');

        return $admin;
    }
}
