<?php

namespace App\Support;

use App\Enums\UserRole;
use App\Models\User;
use App\Notifications\ActionCompleted;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * The sign-in limits of the website and the field app (API v1 and v2),
 * one count for all three:
 * - 5 failures a minute for a username from one address (as before);
 * - 30 a minute from one address across all usernames, so one password
 *   cannot be tried on many accounts (GAPS S2);
 * - 20 in 15 minutes for a username from any address. Anyone can reach
 *   it for someone else's username, so the first attempt it refuses in a
 *   window tells the company's active Super Admins under the bell.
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
            $count = RateLimiter::increment($key, $seconds);
            if ($count > $max) {
                $wait = max($wait ?? 0, RateLimiter::availableIn($key));
            }
            if ($key === $name[0] && $count === $max + 1) {
                // After the response, so the attempt that locks a real username takes no longer than any other.
                defer(fn () => rescue(fn () => self::notifyLockedOut($username)))->always();
            }
        }

        if (RateLimiter::tooManyAttempts($address[0], $address[1])) {
            $wait = max($wait ?? 0, RateLimiter::availableIn($address[0]));
        }

        return $wait;
    }

    /**
     * Whether the password is the user's, for an active user. An unknown or
     * stopped account is checked against a stand-in hash, so it takes as
     * long as a wrong password and the time does not tell which usernames
     * exist.
     */
    public static function passwordMatches(?User $user, string $password): bool
    {
        if ($user === null || ! $user->is_active) {
            Hash::check($password, self::standInHash());

            return false;
        }

        return Hash::check($password, $user->password);
    }

    /**
     * A bcrypt hash of a random password at the default cost (12), so the
     * stand-in check does the same work as a real one without reading
     * anything first.
     */
    private const STAND_IN_HASH = '$2y$12$s5OoiujlmX0NhM88lZ1YTuNW3yQ2i7PNHgUwtU8UnP6ga1W/b8sqS';

    private static ?string $standIn = null;

    /**
     * The precomputed stand-in hash, or, under another hashing setup (cost
     * or algorithm), one made once at that setup's cost and kept.
     */
    private static function standInHash(): string
    {
        if (! Hash::needsRehash(self::STAND_IN_HASH)) {
            return self::STAND_IN_HASH;
        }

        return self::$standIn ??= cache()->rememberForever('sign-in-stand-in-hash', fn (): string => Hash::make(bin2hex(random_bytes(20))));
    }

    /**
     * The username was just stopped for the rest of its window: its
     * company's active Super Admins are told once, if the account exists.
     */
    private static function notifyLockedOut(string $username): void
    {
        $user = User::query()->acrossBranches()->where('username', $username)->first();
        if ($user === null) {
            return;
        }
        $superAdmins = User::query()->acrossBranches()
            ->where('role', UserRole::SuperAdmin->value)
            ->where('is_active', true)
            ->get();

        Notification::send($superAdmins, new ActionCompleted('sign-in-locked', $user->username));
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
