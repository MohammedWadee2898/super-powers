<?php

/*
|--------------------------------------------------------------------------
| The companies' lifecycle on the platform
|--------------------------------------------------------------------------
|
| How a company's subscription to Super Powers runs by itself: the trial a
| new company gets, the reminders before its end, the grace after it, and
| when a suspended company is archived (its data is never deleted by
| itself). Read by CompanyLifecycle and the platform:* commands.
|
*/

$days = fn (string $value): array => array_values(array_unique(array_filter(array_map('intval', explode(',', $value)), fn (int $day): bool => $day > 0)));

return [

    // A new company's trial when the panel gives no plan (or the request asked for none).
    'trial_days' => (int) env('PLATFORM_TRIAL_DAYS', 14),

    // Days before the end of a trial or plan on which the company is reminded (once each).
    'reminder_days' => $days((string) env('PLATFORM_REMINDER_DAYS', '7,3,1')),

    // Days after the end during which the company still works, warned «انتهى الاشتراك — فترة سماح».
    'grace_days' => (int) env('PLATFORM_GRACE_DAYS', 7),

    // Days a company stays suspended before it is archived (after a final backup).
    'archive_after_days' => (int) env('PLATFORM_ARCHIVE_AFTER_DAYS', 60),

    // Hours during which a payment recorded by mistake can be undone.
    'payment_undo_hours' => (int) env('PLATFORM_PAYMENT_UNDO_HOURS', 24),

    // The currency a company's payment is recorded in when its plan names none.
    'currency' => env('PLATFORM_CURRENCY', 'ILS'),

    // How a suspended company reaches the platform to renew (the suspended page and the apps' message). None by default.
    'contact' => [
        'phone' => env('PLATFORM_CONTACT_PHONE'),
        'whatsapp' => env('PLATFORM_CONTACT_WHATSAPP'),
        'email' => env('PLATFORM_CONTACT_EMAIL'),
    ],

    // The country code for the WhatsApp links to a company's phone, when it is written locally (0599…).
    'whatsapp_country_code' => (string) env('PLATFORM_WHATSAPP_COUNTRY_CODE', env('SMS_COUNTRY_CODE', '970')),

];
