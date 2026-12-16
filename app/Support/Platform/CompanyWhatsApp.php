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
            __("Hello, :company's Super Powers account is ready.", ['company' => $companyName]),
            __('Sign-in address: :url', ['url' => $loginUrl]),
            __('Username: :username', ['username' => $username]),
            ...($password === null ? [] : [__('Temporary password: :password', ['password' => $password])]),
            __('Change the password at the first sign-in.'),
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
        $what = __($subscription['on_trial'] ? 'your trial' : 'your subscription');
        $lines = $subscription['days_left'] < 0
            ? [
                __('Hello :company, :what of your company on Super Powers ended on :date.', ['company' => $tenant->name, 'what' => $what, 'date' => $subscription['ends_on']]),
                __('The company works in its grace until :date, then the account is suspended and its data kept.', ['date' => $subscription['grace_ends_on']]),
            ]
            : [
                __('Hello :company, :what of your company on Super Powers ends on :date (:when).', ['company' => $tenant->name, 'what' => $what, 'date' => $subscription['ends_on'], 'when' => CompanyLifecycle::inDays($subscription['days_left'])]),
            ];

        return self::link($tenant->contactPhone(), implode("\n", [...$lines, __('To renew, send the proof of payment (bank transfer or wallet); the subscription is extended as soon as it is recorded.')]));
    }
}
