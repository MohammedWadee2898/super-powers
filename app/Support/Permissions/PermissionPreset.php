<?php

namespace App\Support\Permissions;

use App\Enums\PermissionKey;
use App\Models\Permission;
use App\Models\User;
use App\Models\UserType;
use Illuminate\Support\Facades\DB;

/**
 * The built-in permission sets a new employee starts with, by user type.
 *
 * A user type is a free label the company names itself («محصّل», «قارئ»…), so
 * a type is matched to a preset by its whole name (see names());
 * a type with no match starts with nothing, and any preset can still be applied
 * by hand from the employee's edit screen. Each set is the least an employee of
 * that kind needs to use the website and the app screens (ScreenCatalog), and
 * stays editable afterwards in Settings → Permissions. Only what the person
 * creating the account may hand on is granted (User::canGrantPermission).
 * There is no auditor preset: financial audit access and its branch scope are
 * a Super Admin's separate decision (Settings → Permissions).
 */
enum PermissionPreset: string
{
    case Manager = 'manager';
    case Collector = 'collector';
    case Reader = 'reader';
    case DataEntry = 'data_entry';
    case Accountant = 'accountant';

    public function label(): string
    {
        return match ($this) {
            self::Manager => __('Branch manager'),
            self::Collector => __('Collector'),
            self::Reader => __('Meter reader'),
            self::DataEntry => __('Data entry clerk'),
            self::Accountant => __('Accountant'),
        };
    }

    /**
     * The whole names (compared after normalise()) that make a user type this
     * preset. Only a whole name counts: «مدير مالي», «مساعد مدير» or
     * «مشرف قراءات» are other jobs and start with nothing.
     *
     * @return list<string>
     */
    private function names(): array
    {
        return match ($this) {
            self::Manager => ['مدير', 'مدير فرع', 'مدير الفرع', 'manager', 'branch manager'],
            self::Collector => ['محصل', 'محصل ميداني', 'collector'],
            self::Reader => ['قارئ', 'قارئ عدادات', 'قارئ العدادات', 'كهربائي', 'reader', 'meter reader'],
            self::DataEntry => ['مدخل بيانات', 'مدخل', 'data entry'],
            self::Accountant => ['محاسب', 'accountant'],
        };
    }

    /**
     * What the preset grants.
     *
     * @return list<PermissionKey>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Manager => [
                PermissionKey::ViewUsers, PermissionKey::CreateUsers, PermissionKey::UpdateUsers,
                PermissionKey::ViewSubscriptions, PermissionKey::CreateSubscriptions, PermissionKey::UpdateSubscriptions,
                PermissionKey::UpdateSubscriptionMinimumCharge, PermissionKey::UpdateSubscriptionKilowattPrice, PermissionKey::BulkUpdateSubscriptions,
                PermissionKey::ViewMeterBoxes, PermissionKey::CreateMeterBoxes, PermissionKey::UpdateMeterBoxes,
                PermissionKey::ViewSubAreas, PermissionKey::CreateSubAreas, PermissionKey::UpdateSubAreas,
                PermissionKey::ViewTariffs, PermissionKey::ViewCircuitBreakers,
                PermissionKey::ViewMeterReadings, PermissionKey::RecordMeterReadings, PermissionKey::ApproveMeterReadings,
                PermissionKey::CorrectMeterReadings, PermissionKey::CorrectLastMeterReadings, PermissionKey::BrowseMeterReadingWeeks,
                PermissionKey::ViewReadingAssignments, PermissionKey::ManageReadingAssignments, PermissionKey::ApproveReadingAssignments,
                PermissionKey::PrintReadingSheets, PermissionKey::ReviewReadingSubmissions,
                PermissionKey::ViewCollections, PermissionKey::RecordCollections, PermissionKey::RecordCashPayments, PermissionKey::RecordTransferPayments,
                PermissionKey::CloseCashBoxes, PermissionKey::ManageBranchClosings, PermissionKey::AddCharges, PermissionKey::AddDiscounts, PermissionKey::AddClearings,
                PermissionKey::ViewFinancialReports, PermissionKey::ViewBranchPerformance, PermissionKey::ViewDebtAging, PermissionKey::ExportFinancialReports,
                PermissionKey::ViewDisconnections, PermissionKey::ManageDisconnections, PermissionKey::WarnDisconnections, PermissionKey::ExecuteDisconnections,
                PermissionKey::ViewMessages, PermissionKey::SendMessages,
                PermissionKey::CustomizePrintouts, PermissionKey::PrintCompanyForms,
            ],
            // Takes payments in the field, nothing else: the financial log stays with the branch's staff.
            self::Collector => [PermissionKey::RecordCollections, PermissionKey::RecordCashPayments, PermissionKey::RecordTransferPayments],
            // Enters the readings of the boxes assigned to them, in the app or on the website.
            self::Reader => [
                PermissionKey::ViewMeterReadings, PermissionKey::RecordMeterReadings,
                PermissionKey::ViewReadingAssignments, PermissionKey::ViewMeterBoxes,
            ],
            self::DataEntry => [
                PermissionKey::ViewSubscriptions, PermissionKey::CreateSubscriptions, PermissionKey::UpdateSubscriptions,
                PermissionKey::ViewMeterReadings, PermissionKey::RecordMeterReadings, PermissionKey::BrowseMeterReadingWeeks,
                PermissionKey::ViewReadingAssignments, PermissionKey::PrintReadingSheets,
                PermissionKey::CustomizePrintouts,
            ],
            self::Accountant => [
                PermissionKey::ViewSubscriptions,
                PermissionKey::ViewMeterReadings, PermissionKey::ApproveMeterReadings, PermissionKey::BrowseMeterReadingWeeks,
                PermissionKey::ViewCollections, PermissionKey::AddCharges, PermissionKey::AddDiscounts, PermissionKey::AddClearings,
                PermissionKey::ViewFinancialReports, PermissionKey::ExportFinancialReports,
                PermissionKey::CustomizePrintouts,
            ],
        };
    }

    /** The preset named by the form; with none named, the one the user's type stands for; an unknown name is none. */
    public static function named(mixed $chosen, ?UserType $type): ?self
    {
        return $chosen === null || $chosen === '' ? self::forType($type) : self::tryFrom((string) $chosen);
    }

    /** The preset a user type's whole name stands for, or none. */
    public static function forType(?UserType $type): ?self
    {
        if ($type === null) {
            return null;
        }

        $name = self::normalise($type->name);

        foreach (self::cases() as $preset) {
            if (in_array($name, array_map(self::normalise(...), $preset->names()), true)) {
                return $preset;
            }
        }

        return null;
    }

    /**
     * The presets as the edit screens list them.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $preset): array => ['value' => $preset->value, 'label' => $preset->label()], self::cases());
    }

    /**
     * Gives the user this preset. By default it only adds the preset's
     * permissions the actor may hand on (merge: nothing is taken away). With
     * `$replace` the permissions the actor may hand on that the preset does
     * not include are removed too, and whoever got them from this user loses
     * them (see removedByReplacing()); permissions beyond the actor's reach,
     * managing permissions and audit access are never touched.
     *
     * @return list<int> the ids of the preset's permissions the actor could grant
     */
    public function applyTo(User $user, User $actor, bool $replace = false): array
    {
        // The rows first (a company seeded before a permission was added lacks it), then what the actor may hand on.
        $ids = Permission::idsFor($this->permissions());
        $grantable = PermissionPage::grantablePermissionIds($actor);
        $wanted = array_values(array_intersect($ids, $grantable));

        DB::transaction(function () use ($user, $actor, $replace, $wanted): void {
            $held = $user->permissions()->get()->keyBy('id');
            $removed = $replace ? $this->removedByReplacing($user, $actor, $wanted) : [];
            $final = array_values(array_unique([...array_diff($held->keys()->all(), $removed), ...$wanted]));

            $user->permissions()->sync(collect($final)->mapWithKeys(fn (int $id): array => [$id => [
                'grantable' => (bool) $held->get($id)?->pivot->grantable,
                'granted_by' => $held->has($id) ? $held->get($id)->pivot->granted_by : ($actor->isSuperAdmin() ? null : $actor->id),
            ]])->all());

            $user->withdrawGrantsOf($removed);
        });

        $user->unsetRelation('permissions');

        return $wanted;
    }

    /**
     * The permission ids replacing would take from the user: what they hold
     * that the actor may hand on and the preset lacks, except managing
     * permissions and audit access.
     *
     * @param  list<int>|null  $wanted  the preset's ids the actor may grant (worked out when null)
     * @param  list<int>|null  $grantable  every id the actor may grant (worked out when null)
     * @return list<int>
     */
    public function removedByReplacing(User $user, User $actor, ?array $wanted = null, ?array $grantable = null): array
    {
        $grantable ??= PermissionPage::grantablePermissionIds($actor);
        $wanted ??= array_values(array_intersect(Permission::idsFor($this->permissions()), $grantable));
        $kept = Permission::query()->whereIn('key', array_map(fn (PermissionKey $key): string => $key->value, self::neverRemoved()))->pluck('id')->all();
        $mine = array_intersect($user->permissions()->pluck('permissions.id')->all(), $grantable);

        return array_values(array_diff($mine, $wanted, $kept));
    }

    /**
     * The preset each user type's name stands for, for the new-user form
     * (only shown to whoever may give permissions).
     *
     * @return array<int, array{value: string, label: string, permissions: int}>
     */
    public static function typePresetsFor(User $actor): array
    {
        if (! $actor->can('manage', Permission::class)) {
            return [];
        }

        $grantable = array_flip(PermissionPage::grantablePermissionIds($actor));
        $ids = Permission::query()->pluck('id', 'key');

        return UserType::query()->get()->mapWithKeys(fn (UserType $type): array => [$type->id => self::forType($type)])->filter()
            ->map(fn (self $preset): array => [
                'value' => $preset->value,
                'label' => $preset->label(),
                // Only what this creator can hand on: that is what the account will get.
                'permissions' => count(array_filter($preset->permissions(), fn (PermissionKey $key): bool => isset($ids[$key->value], $grantable[$ids[$key->value]]))),
            ])->all();
    }

    /**
     * What replacing would take from the employee, by preset, in words (the
     * edit screen lists it before the owner confirms).
     *
     * @return array<string, list<string>>
     */
    public static function removalLabelsFor(User $user, User $actor): array
    {
        if (! $actor->can('manage', Permission::class) || $user->isSuperAdmin()) {
            return [];
        }

        // One pass over the permissions for all the presets.
        $grantable = PermissionPage::grantablePermissionIds($actor);
        $ids = Permission::query()->pluck('id', 'key');
        $labels = fn (int $id): string => __(PermissionKey::tryFrom((string) $ids->search($id))?->label() ?? (string) $ids->search($id));

        return collect(self::cases())->mapWithKeys(function (self $preset) use ($user, $actor, $grantable, $ids, $labels): array {
            $wanted = array_values(array_intersect(array_filter(array_map(fn (PermissionKey $key): ?int => $ids[$key->value] ?? null, $preset->permissions())), $grantable));

            return [$preset->value => array_map($labels, $preset->removedByReplacing($user, $actor, $wanted, $grantable))];
        })->all();
    }

    /**
     * What a preset never takes away.
     *
     * @return list<PermissionKey>
     */
    public static function neverRemoved(): array
    {
        return [PermissionKey::ManagePermissions, PermissionKey::AuditClosings, PermissionKey::ViewAllClosings];
    }

    /** Lower case, without diacritics, and with the alef, ya and ta-marbuta forms written one way, so «محصِّل» matches «محصل», and a leading «ال» is dropped. */
    private static function normalise(string $text): string
    {
        $text = preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $text) ?? $text;

        $text = mb_strtolower(strtr($text, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ى' => 'ي', 'ة' => 'ه', 'ئ' => 'ي', 'ؤ' => 'و', 'ء' => '']));
        $words = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return implode(' ', array_map(fn (string $word): string => mb_strlen($word) > 3 && str_starts_with($word, 'ال') ? mb_substr($word, 2) : $word, $words));
    }
}
