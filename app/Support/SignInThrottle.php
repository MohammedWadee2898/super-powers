<?php

namespace App\Support;

use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * The sign-in limits of the website and the field app (API v1 and v2),
 * one count for all three:
 * - 5 failures a minute for a username from one address (as before);
 * - 30 a minute from one address across all usernames, so one password
 *   cannot be tried on many accounts (GAPS S2);
 * - 20 in 15 minutes for a username from any address.
 *
 * Each attempt is counted before its password is checked (an atomic
 * increment, so parallel attempts cannot slip past a check made before
 * they are counted); a success takes its own count back.
 */
class SignInThrottle
{
    public const PER_USERNAME_AND_ADDRESS = 5;

    public const PER_ADDRESS = 30;

    public const PER_USERNAME = 20;

    public const PER_USERNAME_SECONDS = 900;

    /**
     * Counts this attempt. Seconds until sign-in may be tried again when a
     * limit is reached (the password must then not be checked), else null.
     */
    public static function attempt(string $username, string $ip): ?int
    {
        $wait = null;
        foreach (self::limits($username, $ip) as [$key, $max, $seconds]) {
            if (RateLimiter::increment($key, $seconds) > $max) {
                $wait = max($wait ?? 0, RateLimiter::availableIn($key));
            }
        }

        return $wait;
    }

    /**
     * A sign-in that succeeded clears its username's counts and takes its own attempt off the address.
     */
    public static function succeeded(string $username, string $ip): void
    {
        [$pair, $address, $name] = self::limits($username, $ip);
        RateLimiter::clear($pair[0]);
        RateLimiter::clear($name[0]);
        RateLimiter::decrement($address[0], $address[2]);
    }

    /**
     * @return array{0: array{string, int, int}, 1: array{string, int, int}, 2: array{string, int, int}}
     */
    private static function limits(string $username, string $ip): array
    {
        $username = Str::transliterate(Str::lower($username));

        return [
            // The key the website and the app always used.
            [$username.'|'.$ip, self::PER_USERNAME_AND_ADDRESS, 60],
            ['sign-in-address|'.$ip, self::PER_ADDRESS, 60],
            ['sign-in-username|'.$username, self::PER_USERNAME, self::PER_USERNAME_SECONDS],
        ];
    }
}
