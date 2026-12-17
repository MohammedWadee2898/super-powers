<?php

namespace App\Support\Platform;

use App\Enums\TenantStatus;
use App\Models\Tenant;

/**
 * What a company that cannot work is told, on the website, in the app and in
 * the API: whose account it is, why it is closed, how to renew and how to
 * reach the platform (config/platform.php `contact`, nothing hard-coded).
 */
class SuspendedNotice
{
    /**
     * @return array{company: string, reason: string, headline: string, steps: list<string>, contact: array{phone: ?string, whatsapp: ?string, email: ?string}, message: string}
     */
    public static function for(Tenant $tenant): array
    {
        $endsOn = $tenant->endsOn();
        $ended = $endsOn !== null && $endsOn->lt(CompanyLifecycle::today());

        $reason = match (true) {
            $tenant->status === TenantStatus::Cancelled => 'أُلغي اشتراك الشركة.',
            $tenant->status === TenantStatus::Archived => 'أُرشف حساب الشركة بعد توقفه مدة طويلة؛ بياناتها محفوظة.',
            $ended => 'انتهى اشتراك الشركة بتاريخ '.$endsOn->toDateString().' وانتهت فترة السماح.',
            default => 'أوقفت إدارة المنصة حساب الشركة.',
        };

        return [
            'company' => (string) $tenant->name,
            'reason' => $reason,
            'headline' => 'حساب الشركة موقوف',
            'steps' => [
                'تواصل مع إدارة المنصة وأرسل لها اسم شركتك.',
                'سجّل دفعة التجديد عند الإدارة؛ يعود الحساب للعمل فور تسجيلها، في الموقع والتطبيق معاً.',
                'بياناتك كلها محفوظة ولم يُحذف منها شيء.',
            ],
            'contact' => [
                'phone' => self::contact('phone'),
                'whatsapp' => self::contact('whatsapp'),
                'email' => self::contact('email'),
            ],
            'message' => 'حساب الشركة موقوف. تواصل مع إدارة المنصة.',
        ];
    }

    private static function contact(string $channel): ?string
    {
        $value = trim((string) config("platform.contact.{$channel}"));

        return $value === '' ? null : $value;
    }
}
