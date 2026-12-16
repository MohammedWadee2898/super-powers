<?php

namespace App\Support\Platform;

use App\Models\Tenant;
use App\Support\Messaging\PhoneNumber;

/**
 * The WhatsApp messages the owner sends a company from the panel, as wa.me
 * links the owner presses (never sent by the platform itself): the welcome
 * with its sign-in, and the renewal reminder. Without a phone kept for the
 * company, the link opens WhatsApp to choose the chat.
 */
class CompanyWhatsApp
{
    public static function link(?string $phone, string $body): string
    {
        return filled($phone) && PhoneNumber::digits($phone) !== ''
            ? PhoneNumber::whatsAppLink($phone, $body, (string) config('platform.whatsapp_country_code'))
            : 'https://wa.me/?text='.rawurlencode($body);
    }

    /**
     * The company is ready: its sign-in address, the first Super Admin's
     * username and one-time password, and to change it at the first sign-in.
     */
    public static function welcome(string $companyName, string $loginUrl, string $username, ?string $password, ?string $phone): string
    {
        $lines = [
            "مرحباً، تم تجهيز حساب {$companyName} في Super Powers.",
            "رابط الدخول: {$loginUrl}",
            "اسم المستخدم: {$username}",
            ...($password === null ? [] : ["كلمة المرور المؤقتة: {$password}"]),
            'غيّر كلمة المرور عند أول دخول.',
        ];

        return self::link($phone, implode("\n", $lines));
    }

    /**
     * The company's trial or plan ends soon, or has ended and is in its grace.
     *
     * @param  array{ends_on: string, days_left: int, state: string, on_trial: bool, grace_ends_on: string}  $subscription
     */
    public static function reminder(Tenant $tenant, array $subscription): string
    {
        $what = $subscription['on_trial'] ? 'الفترة التجريبية' : 'اشتراك';
        $lines = $subscription['days_left'] < 0
            ? [
                "مرحباً {$tenant->name}، انتهى {$what} شركتكم في Super Powers يوم {$subscription['ends_on']}.",
                "الشركة تعمل الآن في فترة سماح حتى {$subscription['grace_ends_on']}، ثم يُوقَف الحساب وتبقى بياناته محفوظة.",
            ]
            : [
                "مرحباً {$tenant->name}، ينتهي {$what} شركتكم في Super Powers يوم {$subscription['ends_on']} (".CompanyLifecycle::inDays($subscription['days_left']).').',
            ];

        return self::link($tenant->contactPhone(), implode("\n", [...$lines, 'للتجديد أرسلوا إثبات الدفع (تحويل بنكي أو محفظة) ويُمدَّد الاشتراك فور تسجيله.']));
    }
}
