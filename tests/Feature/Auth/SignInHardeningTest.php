<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\ActionCompleted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Mockery;
use Tests\TestCase;

/**
 * An unknown or stopped account takes as long to refuse as a wrong
 * password, and a username stopped by the 15-minute limit is reported to
 * the company's Super Admins.
 */
class SignInHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_unknown_username_still_checks_a_password_hash_on_the_site_and_both_apps(): void
    {
        $this->countPasswordChecks(3);

        $this->post('/login', ['username' => 'nobody-here', 'password' => 'password'])->assertSessionHasErrors('username');
        $this->postJson('/api/mobile/login', ['username' => 'nobody-here', 'password' => 'password'])->assertUnprocessable();
        $this->postJson('/api/v2/auth/login', ['username' => 'nobody-here', 'password' => 'password'])->assertUnprocessable();
    }

    public function test_a_stopped_account_still_checks_a_password_hash_in_the_apps(): void
    {
        $user = User::factory()->create(['is_active' => false]);
        $this->countPasswordChecks(2);

        $this->postJson('/api/mobile/login', ['username' => $user->username, 'password' => 'password'])->assertUnprocessable();
        $this->postJson('/api/v2/auth/login', ['username' => $user->username, 'password' => 'password'])->assertUnprocessable();
    }

    public function test_the_super_admins_are_told_once_when_a_username_is_stopped(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $owner = User::factory()->superAdmin()->create();
        $stoppedOwner = User::factory()->superAdmin()->create(['is_active' => false]);

        foreach (range(1, 25) as $attempt) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$attempt}"])
                ->postJson('/api/mobile/login', ['username' => $user->username, 'password' => 'wrong']);
        }

        Notification::assertSentToTimes($owner, ActionCompleted::class, 1);
        Notification::assertSentTo($owner, fn (ActionCompleted $alert): bool => $alert->action === 'sign-in-locked' && $alert->subject === $user->username);
        Notification::assertNothingSentTo($stoppedOwner);
        Notification::assertNothingSentTo($user);
    }

    public function test_an_unknown_username_reaching_the_limit_tells_no_one(): void
    {
        Notification::fake();
        User::factory()->superAdmin()->create();

        foreach (range(1, 21) as $attempt) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$attempt}"])
                ->postJson('/api/mobile/login', ['username' => 'nobody-here', 'password' => 'wrong']);
        }

        Notification::assertNothingSent();
    }

    /**
     * Expects exactly this many password checks; everything else reaches the real hasher.
     */
    private function countPasswordChecks(int $times): void
    {
        $hasher = Mockery::mock(app('hash'));
        $hasher->shouldReceive('check')->times($times)->andReturnFalse();
        Hash::swap($hasher);
    }
}
