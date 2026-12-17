<?php

namespace Tests\Feature\Users;

use App\Enums\PermissionKey;
use App\Models\Branch;
use App\Models\Permission;
use App\Models\User;
use App\Models\UserType;
use App\Support\Navigation\ScreenCatalog;
use App\Support\Permissions\PermissionPreset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PermissionPresetTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{0: string, 1: PermissionPreset}> */
    public static function typeNames(): array
    {
        return [
            'manager' => ['مدير فرع', PermissionPreset::Manager],
            'collector' => ['محصّل ميداني', PermissionPreset::Collector],
            'reader' => ['قارئ عدادات', PermissionPreset::Reader],
            'electrician is a reader' => ['كهربائي', PermissionPreset::Reader],
            'data entry' => ['مدخل بيانات', PermissionPreset::DataEntry],
            'accountant' => ['المحاسب', PermissionPreset::Accountant],
        ];
    }

    #[DataProvider('typeNames')]
    public function test_a_new_employee_of_a_known_type_starts_with_exactly_that_types_permissions(string $typeName, PermissionPreset $preset): void
    {
        $type = UserType::factory()->create(['name' => $typeName]);

        $this->actingAs(User::factory()->superAdmin()->create())->post(route('users.store'), [
            'name' => 'موظف جديد', 'username' => 'new.employee', 'branch_id' => Branch::factory()->create()->id,
            'user_type_id' => $type->id, 'password' => 'Tulip2026ab', 'password_confirmation' => 'Tulip2026ab',
        ])->assertSessionHasNoErrors();

        $employee = User::query()->where('username', 'new.employee')->sole();
        $this->assertEqualsCanonicalizing(
            array_map(fn (PermissionKey $key): string => $key->value, $preset->permissions()),
            $employee->permissions()->pluck('key')->all(),
        );
        // Employees are never made company-wide administrators by a preset.
        $this->assertFalse($employee->isSuperAdmin());
        $this->assertFalse($employee->hasPermission(PermissionKey::ManagePermissions));
    }

    public function test_a_type_with_no_matching_name_or_no_type_starts_with_nothing(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $branch = Branch::factory()->create();
        $type = UserType::factory()->create(['name' => 'موظف استقبال']);

        foreach ([$type->id, null] as $index => $typeId) {
            $this->actingAs($admin)->post(route('users.store'), [
                'name' => 'موظف', 'username' => "plain.{$index}", 'branch_id' => $branch->id, 'user_type_id' => $typeId,
                'password' => 'Tulip2026ab', 'password_confirmation' => 'Tulip2026ab',
            ])->assertSessionHasNoErrors();
            $this->assertSame(0, User::query()->where('username', "plain.{$index}")->sole()->permissions()->count());
        }
    }

    public function test_a_company_wide_administrator_is_not_given_a_preset(): void
    {
        $type = UserType::factory()->create(['name' => 'مدير']);

        $this->actingAs(User::factory()->superAdmin()->create())->post(route('users.store'), [
            'name' => 'مدير عام', 'username' => 'general', 'company_wide' => true, 'user_type_id' => $type->id,
            'password' => 'Tulip2026ab', 'password_confirmation' => 'Tulip2026ab',
        ])->assertSessionHasNoErrors();

        $this->assertSame(0, User::query()->where('username', 'general')->sole()->permissions()->count());
    }

    public function test_a_branch_manager_only_hands_on_what_the_owner_let_them_hand_on(): void
    {
        $branch = Branch::factory()->create();
        $manager = User::factory()->collector()->create(['branch_id' => $branch->id]);
        $manager->permissions()->sync([]);
        $handOn = Permission::idsFor([PermissionKey::CreateUsers, PermissionKey::RecordCollections, PermissionKey::RecordCashPayments]);
        $manager->permissions()->sync(collect($handOn)->mapWithKeys(fn (int $id): array => [$id => ['grantable' => true]])->all());
        $type = UserType::factory()->create(['name' => 'محصل']);

        $this->actingAs($manager)->post(route('users.store'), [
            'name' => 'محصل جديد', 'username' => 'new.collector', 'user_type_id' => $type->id,
            'password' => 'Tulip2026ab', 'password_confirmation' => 'Tulip2026ab',
        ])->assertSessionHasNoErrors();

        $employee = User::query()->where('username', 'new.collector')->sole();
        $this->assertEqualsCanonicalizing([PermissionKey::RecordCollections->value, PermissionKey::RecordCashPayments->value], $employee->permissions()->pluck('key')->all());
        $this->assertSame($manager->id, $employee->permissions()->first()->pivot->granted_by);
    }

    public function test_every_preset_holds_only_current_grantable_permissions_a_branch_may_use(): void
    {
        foreach (PermissionPreset::cases() as $preset) {
            $this->assertNotEmpty($preset->permissions(), $preset->value);
            foreach ($preset->permissions() as $key) {
                $this->assertFalse($key->isRetired(), "{$preset->value} holds the retired {$key->value}");
                $this->assertNotSame(PermissionKey::ManagePermissions, $key, "{$preset->value} must not make a manager of permissions");
            }
            $this->assertSame(count($preset->permissions()), count(array_unique(array_map(fn (PermissionKey $key): string => $key->value, $preset->permissions()))), "{$preset->value} lists a permission twice");
        }
    }

    public function test_the_collector_and_reader_presets_open_the_screens_the_app_catalog_offers_them(): void
    {
        $screens = fn (PermissionPreset $preset): array => array_column(app(ScreenCatalog::class)->for($this->employeeWith($preset)), 'key');

        $collector = $screens(PermissionPreset::Collector);
        $this->assertContains('collections.payment', $collector);
        $this->assertContains('cash_boxes.mine', $collector);
        $this->assertNotContains('readings.entry', $collector);

        $reader = $screens(PermissionPreset::Reader);
        $this->assertContains('readings.entry', $reader);
        $this->assertContains('readings.weekly', $reader);
        $this->assertNotContains('collections.payment', $reader);
    }

    public function test_the_edit_screen_applies_the_types_preset_keeping_what_the_actor_cannot_touch_and_offers_the_choices(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $type = UserType::factory()->create(['name' => 'قارئ']);
        $employee = User::factory()->collector()->create(['user_type_id' => $type->id]);
        $employee->permissions()->sync(Permission::idsFor([PermissionKey::RecordCashPayments, PermissionKey::SendMessages]));

        $this->actingAs($admin)->get(route('users.edit', $employee))->assertInertia(fn ($page) => $page
            ->where('typePreset', 'reader')->has('presetOptions', count(PermissionPreset::cases())));

        $this->actingAs($admin)->post(route('users.apply-preset', $employee))->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing(
            array_map(fn (PermissionKey $key): string => $key->value, PermissionPreset::Reader->permissions()),
            $employee->permissions()->pluck('key')->all(),
        );
    }

    public function test_the_edit_screen_can_apply_another_chosen_preset(): void
    {
        $employee = User::factory()->collector()->create(['user_type_id' => null]);

        $this->actingAs(User::factory()->superAdmin()->create())->post(route('users.apply-preset', $employee), ['preset' => 'accountant'])->assertSessionHasNoErrors();

        $this->assertTrue($employee->fresh()->hasPermission(PermissionKey::AddDiscounts));
        $this->assertFalse($employee->fresh()->hasPermission(PermissionKey::RecordCollections));
        $this->actingAs(User::factory()->superAdmin()->create())->post(route('users.apply-preset', $employee))->assertStatus(422);
    }

    public function test_someone_who_cannot_manage_permissions_cannot_apply_a_preset(): void
    {
        $employee = User::factory()->collector()->create();
        $editor = User::factory()->collector()->create(['branch_id' => $employee->branch_id]);
        $editor->permissions()->sync(Permission::idsFor([PermissionKey::UpdateUsers]));

        $this->actingAs($editor)->post(route('users.apply-preset', $employee), ['preset' => 'manager'])->assertForbidden();
        $this->actingAs($editor)->get(route('users.edit', $employee))->assertInertia(fn ($page) => $page->where('presetOptions', []));
    }

    private function employeeWith(PermissionPreset $preset): User
    {
        $user = User::factory()->collector()->create();
        $user->permissions()->sync(Permission::idsFor($preset->permissions()));

        return $user->fresh();
    }
}
