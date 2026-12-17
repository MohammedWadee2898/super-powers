<?php

namespace Tests\Feature\Auth;

use App\Enums\PermissionKey;
use App\Models\Branch;
use App\Models\Permission;
use App\Models\User;
use App\Support\NotCommonPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PasswordStrengthTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{0: string}>
     */
    public static function weakPasswords(): array
    {
        return [
            'nine characters' => ['river7sto'],
            'ten digits' => ['5839201746'],
            'ten letters' => ['riverstone'],
            'common word with digits' => ['password2026'],
            'common start with digits' => ['admin12345'],
            'keyboard run' => ['1q2w3e4r5t'],
            'company code with digits' => ['test123456'],
        ];
    }

    #[DataProvider('weakPasswords')]
    public function test_a_weak_password_is_refused_when_creating_a_user(string $password): void
    {
        $superAdmin = User::factory()->superAdmin()->create();

        $this->actingAs($superAdmin)->post(route('users.store'), $this->newUser(['password' => $password, 'password_confirmation' => $password]))
            ->assertSessionHasErrors('password');

        $this->assertDatabaseMissing('users', ['username' => 'new.person']);
    }

    public function test_a_password_built_on_the_username_is_refused(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();

        $this->actingAs($superAdmin)->post(route('users.store'), $this->newUser(['password' => 'New.Person99', 'password_confirmation' => 'New.Person99']))
            ->assertSessionHasErrors('password');
    }

    #[DataProvider('weakPasswords')]
    public function test_a_weak_password_is_refused_when_changing_a_users_password(string $password): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $user = User::factory()->collector()->create(['branch_id' => Branch::factory()->create()->id]);

        $this->actingAs($superAdmin)->put(route('users.update', $user), [
            'name' => $user->name, 'username' => $user->username, 'branch_id' => $user->branch_id, 'is_active' => true,
            'password' => $password, 'password_confirmation' => $password,
        ])->assertSessionHasErrors('password');
    }

    #[DataProvider('weakPasswords')]
    public function test_a_weak_password_is_refused_when_changing_your_own(string $password): void
    {
        $user = User::factory()->superAdmin()->create();

        $this->actingAs($user)->from('/profile')->put('/password', [
            'current_password' => 'password', 'password' => $password, 'password_confirmation' => $password,
        ])->assertSessionHasErrorsIn('updatePassword', 'password');

        $this->assertTrue(password_verify('password', $user->fresh()->password));
    }

    /** @return array<string, array{0: string}> */
    public static function simplePasswords(): array
    {
        return [
            'ten letters and digits' => ['river7stone'],
            'a phrase with digits' => ['Blue-Lamp-2048'],
        ];
    }

    #[DataProvider('simplePasswords')]
    public function test_a_strong_password_is_accepted_when_creating_a_user(string $password): void
    {
        $superAdmin = User::factory()->superAdmin()->create();

        $this->actingAs($superAdmin)->post(route('users.store'), $this->newUser(['password' => $password, 'password_confirmation' => $password]))
            ->assertSessionHasNoErrors();

        $this->assertTrue(password_verify($password, User::where('username', 'new.person')->sole()->password));
    }

    #[DataProvider('simplePasswords')]
    public function test_a_strong_password_is_accepted_when_changing_an_employee_password(string $password): void
    {
        $manager = User::factory()->collector()->create();
        $manager->permissions()->sync(Permission::idsFor([PermissionKey::UpdateUsers, PermissionKey::ManageUserPasswords]));
        $employee = User::factory()->collector()->for($manager->branch)->create();

        $this->actingAs($manager)->put(route('users.update', $employee), [
            'name' => $employee->name, 'username' => $employee->username,
            'password' => $password, 'password_confirmation' => $password,
        ])->assertSessionHasNoErrors();

        $this->assertTrue(password_verify($password, $employee->fresh()->password));
    }

    #[DataProvider('simplePasswords')]
    public function test_a_strong_password_is_accepted_when_changing_your_own(string $password): void
    {
        $user = User::factory()->superAdmin()->create();

        $this->actingAs($user)->from('/profile')->put('/password', ['current_password' => 'password', 'password' => $password, 'password_confirmation' => $password])
            ->assertSessionHasNoErrors();

        $this->assertTrue(password_verify($password, $user->fresh()->password));
    }

    public function test_production_checks_the_password_without_an_outside_service(): void
    {
        $this->app['env'] = 'production';
        Http::fake();

        $this->assertFalse(Validator::make(['password' => 'qwerty123456'], ['password' => Password::default()])->passes());
        $this->assertTrue(Validator::make(['password' => 'river7stone'], ['password' => Password::default()])->passes());
        Http::assertNothingSent();
    }

    public function test_a_short_username_is_refused_only_as_the_whole_password(): void
    {
        $this->assertFalse(NotCommonPassword::isGuessable('Natalia2026x', ['ali']));
        $this->assertTrue(NotCommonPassword::isGuessable('ali1234567', ['ali']));
        $this->assertTrue(NotCommonPassword::isGuessable('zaid.2026.home', ['zaid']));
        $this->assertTrue(NotCommonPassword::isGuessable('Gaza-Power-2026', ['gaza-power']));
    }

    public function test_the_refusal_explains_itself_in_arabic(): void
    {
        $errors = Validator::make(['password' => 'password2026'], ['password' => Password::default()])->errors();

        $this->assertStringContainsString('سهلة التخمين', $errors->first('password'));
    }

    public function test_outside_production_no_outside_service_is_asked(): void
    {
        Http::fake();

        Validator::make(['password' => 'Summer2026ab'], ['password' => Password::default()])->passes();

        Http::assertNothingSent();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function newUser(array $overrides = []): array
    {
        return [
            'name' => 'New Person',
            'username' => 'new.person',
            'branch_id' => Branch::factory()->create()->id,
            ...$overrides,
        ];
    }
}
