<?php

namespace Tests\Feature\Platform;

use App\Enums\PlatformRole;
use App\Models\PlatformAdmin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * The first owner account is made from the command line: its password is
 * made there and shown once, never kept in .env or the repository.
 */
class PlatformAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_first_owner_is_made_with_a_password_shown_once(): void
    {
        $this->artisan('platform:admin', ['email' => 'Owner@SuperPowers.test', 'name' => 'المالك'])
            ->expectsOutputToContain('Password (shown once)')
            ->assertSuccessful();

        $admin = PlatformAdmin::query()->sole();
        $this->assertSame(['owner@superpowers.test', PlatformRole::Owner], [$admin->email, $admin->role]);
        $this->assertFalse(Hash::check('password', $admin->password));
    }

    public function test_an_email_already_used_or_an_unknown_role_is_refused(): void
    {
        PlatformAdmin::factory()->create(['email' => 'owner@superpowers.test']);

        $this->artisan('platform:admin', ['email' => 'owner@superpowers.test', 'name' => 'المالك'])->assertFailed();
        $this->artisan('platform:admin', ['email' => 'new@superpowers.test', 'name' => 'جديد', '--role' => 'god'])->assertFailed();

        $this->assertSame(1, PlatformAdmin::query()->count());
    }
}
