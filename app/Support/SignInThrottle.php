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
 * The username limits count each attempt before its password is checked
 * (an atomic increment, so parallel attempts cannot slip past a check made
 * before they are counted), and a success clears them. The address limit
 * counts failures only (failed()), so an office signing many people in
 * from one address is never held up, and a success never takes a failure
 * back.
 */
class SignInThrottle
{
    public const PER_USERNAME_AND_ADDRESS = 5;

    public const PER_ADDRESS = 30;

    public const PER_USERNAME = 20;

    public const PER_USERNAME_SECONDS = 900;

    /**
     * Counts this attempt against the username limits. Seconds until
     * sign-in may be tried again when a limit is reached (the password must
     * then not be checked), else null.
     */
    public static function attempt(string $username, string $ip): ?int
    {
        [$pair, $address, $name] = self::limits($username, $ip);
        $wait = null;

        foreach ([$pair, $name] as [$key, $max, $seconds]) {
            if (RateLimiter::increment($key, $seconds) > $max) {
                $wait = max($wait ?? 0, RateLimiter::availableIn($key));
            }
        }

        if (RateLimiter::tooManyAttempts($address[0], $address[1])) {
            $wait = max($wait ?? 0, RateLimiter::availableIn($address[0]));
        }

        return $wait;
    }

    /**
     * A wrong password (or an unknown or stopped account) counts against
     * the address.
     */
    public static function failed(string $username, string $ip): void
    {
        [, [$key, , $seconds]] = self::limits($username, $ip);
        RateLimiter::increment($key, $seconds);
    }

    /**
     * A sign-in that succeeded clears its username's counts; the address
     * keeps its failures.
     */
    public static function succeeded(string $username, string $ip): void
    {
        [$pair, , $name] = self::limits($username, $ip);
        RateLimiter::clear($pair[0]);
        RateLimiter::clear($name[0]);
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
