<?php

namespace App\Support;

use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * The field app's sign-in limits, shared by API v1 and v2: five failures
 * per username from one address (as the website allows), and thirty per
 * address across all usernames, so one password cannot be tried on many
 * accounts (GAPS S2). A success clears the username's count only.
 */
class MobileSignInThrottle
{
    public const ATTEMPTS_PER_USERNAME = 5;

    public const ATTEMPTS_PER_ADDRESS = 30;

    /**
     * Seconds until this sign-in may be tried again, or null when it may be tried now.
     */
    public static function waitFor(string $username, string $ip): ?int
    {
        foreach (self::limits($username, $ip) as $key => $attempts) {
            if (RateLimiter::tooManyAttempts($key, $attempts)) {
                return RateLimiter::availableIn($key);
            }
        }

        return null;
    }

    public static function failed(string $username, string $ip): void
    {
        foreach (array_keys(self::limits($username, $ip)) as $key) {
            RateLimiter::hit($key);
        }
    }

    public static function succeeded(string $username, string $ip): void
    {
        RateLimiter::clear(array_key_first(self::limits($username, $ip)));
    }

    /**
     * @return array<string, int>
     */
    private static function limits(string $username, string $ip): array
    {
        return [
            Str::transliterate(Str::lower($username).'|'.$ip) => self::ATTEMPTS_PER_USERNAME,
            'mobile-login-address|'.$ip => self::ATTEMPTS_PER_ADDRESS,
        ];
    }
}
