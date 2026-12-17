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
            $tenant->status === TenantStatus::Cancelled => __("The company's subscription was cancelled."),
            $tenant->status === TenantStatus::Archived => __("The company's account was archived after a long suspension; its data is kept."),
            $ended => __("The company's subscription ended on :date and its grace period is over.", ['date' => $endsOn->toDateString()]),
            default => __("The platform's administration suspended the company's account."),
        };

        return [
            'company' => (string) $tenant->name,
            'reason' => $reason,
            'headline' => __('Company account suspended'),
            'steps' => [
                __("Contact the platform's administration and send them your company's name."),
                __('Have the renewal payment recorded by the administration; the account works again the moment it is, on the website and in the app.'),
                __('All your data is kept; nothing was deleted.'),
            ],
            'contact' => [
                'phone' => self::contact('phone'),
                'whatsapp' => self::contact('whatsapp'),
                'email' => self::contact('email'),
            ],
            'message' => __("The company's account is suspended. Contact the platform's administration."),
        ];
    }

    private static function contact(string $channel): ?string
    {
        $value = trim((string) config("platform.contact.{$channel}"));

        return $value === '' ? null : $value;
    }
}
