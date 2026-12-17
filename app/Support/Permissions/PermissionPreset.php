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
 * a type is matched to a preset by the words in its name (see matchingWords());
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
     * Words that make a user type's name this preset (compared after normalise()).
     *
     * @return list<string>
     */
    private function matchingWords(): array
    {
        return match ($this) {
            self::Manager => ['مدير', 'مشرف', 'manager'],
            self::Collector => ['محصل', 'تحصيل', 'collector'],
            self::Reader => ['قارئ', 'قراءة', 'كهربائي', 'reader', 'electrician'],
            self::DataEntry => ['مدخل', 'إدخال', 'data entry'],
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

    /** The preset a user type's name stands for, or none. */
    public static function forType(?UserType $type): ?self
    {
        if ($type === null) {
            return null;
        }

        $name = self::normalise($type->name);

        foreach (self::cases() as $preset) {
            foreach ($preset->matchingWords() as $word) {
                if (str_contains($name, self::normalise($word))) {
                    return $preset;
                }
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
     * Gives the user this preset. Only the permissions the actor may hand on
     * change: the preset replaces the ones the user held among them, and
     * anything beyond the actor's reach stays as it was.
     *
     * @return list<int> the ids of the preset's permissions the actor could grant
     */
    public function applyTo(User $user, User $actor): array
    {
        // The rows first (a company seeded before a permission was added lacks it), then what the actor may hand on.
        $ids = Permission::idsFor($this->permissions());
        $grantable = PermissionPage::grantablePermissionIds($actor);
        $wanted = array_values(array_intersect($ids, $grantable));

        DB::transaction(function () use ($user, $actor, $grantable, $wanted): void {
            $held = $user->permissions()->get()->keyBy('id');
            $final = array_values(array_unique([...$wanted, ...array_diff($held->keys()->all(), $grantable)]));

            $user->permissions()->sync(collect($final)->mapWithKeys(fn (int $id): array => [$id => [
                'grantable' => (bool) $held->get($id)?->pivot->grantable,
                'granted_by' => $held->has($id) ? $held->get($id)->pivot->granted_by : ($actor->isSuperAdmin() ? null : $actor->id),
            ]])->all());

            $user->withdrawGrantsOf(array_values(array_diff($held->keys()->all(), $final)));
        });

        $user->unsetRelation('permissions');

        return $wanted;
    }

    /** Lower case, without diacritics, and with the alef, ya and ta-marbuta forms written one way, so «محصِّل» matches «محصل». */
    private static function normalise(string $text): string
    {
        $text = preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $text) ?? $text;

        return mb_strtolower(strtr($text, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ى' => 'ي', 'ة' => 'ه', 'ئ' => 'ي', 'ؤ' => 'و', 'ء' => '']));
    }
}
