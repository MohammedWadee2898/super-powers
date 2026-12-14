<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * What a plan may turn on or off for a company. A feature the plan leaves
 * out closes the pages behind its permissions (User::hasPermission), even
 * for a Super Admin; its data stays.
 */
enum PlanFeature: string
{
    use HasOptions;

    case MobileApp = 'mobile_app';
    case Messages = 'messages';
    case AdvancedReports = 'advanced_reports';
    case Brand = 'brand';
    case CustomDomains = 'custom_domains';

    public function label(): string
    {
        return match ($this) {
            self::MobileApp => 'Plan feature: mobile app',
            self::Messages => 'Plan feature: messages',
            self::AdvancedReports => 'Plan feature: advanced reports',
            self::Brand => 'Plan feature: brand',
            self::CustomDomains => 'Plan feature: custom domains',
        };
    }

    /**
     * The permissions the feature opens.
     *
     * @return list<PermissionKey>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Messages => [PermissionKey::ViewMessages, PermissionKey::SendMessages],
            self::AdvancedReports => [PermissionKey::ViewBranchPerformance, PermissionKey::ViewDebtAging, PermissionKey::ViewTransactionAudit],
            self::CustomDomains => [PermissionKey::ManageBranchDomains],
            self::MobileApp, self::Brand => [],
        };
    }

    public static function forPermission(PermissionKey $key): ?self
    {
        foreach (self::cases() as $feature) {
            if (in_array($key, $feature->permissions(), true)) {
                return $feature;
            }
        }

        return null;
    }
}
