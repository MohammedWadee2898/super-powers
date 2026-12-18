<?php

namespace App\Support\Api;

use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * What API v2's sign-in gives a user whose password is temporary (a new
 * company's first Super Admin's), instead of a session: a ticket that only
 * POST /api/v2/password reads, to set a new password and sign in. It is not a
 * token: no route's authentication accepts it. It is encrypted with the
 * application key, names the user and the company, lasts a few minutes and
 * is used once (it carries a print of the password it replaces).
 */
class PasswordChangeTicket
{
    public const MINUTES = 10;

    /**
     * @return array{change_ticket: string, change_ticket_expires_at: string}
     */
    public static function issue(User $user): array
    {
        $expires = now()->addMinutes(self::MINUTES);

        return [
            'change_ticket' => Crypt::encryptString(json_encode([
                'user' => $user->getKey(),
                'company' => tenant()?->getTenantKey(),
                'password' => self::print($user),
                'expires' => $expires->getTimestamp(),
            ])),
            'change_ticket_expires_at' => $expires->toIso8601String(),
        ];
    }

    /**
     * The user a ticket is for, while it is valid: in this company, not
     * expired, the account active and its temporary password still unchanged.
     */
    public static function user(string $ticket): ?User
    {
        try {
            $payload = json_decode(Crypt::decryptString($ticket), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            return null;
        }

        if (! is_array($payload) || ($payload['company'] ?? null) !== tenant()?->getTenantKey() || (int) ($payload['expires'] ?? 0) < now()->getTimestamp()) {
            return null;
        }

        $user = User::query()->find($payload['user'] ?? null);

        return $user !== null && $user->is_active && $user->must_change_password && hash_equals(self::print($user), (string) ($payload['password'] ?? ''))
            ? $user
            : null;
    }

    /** A print of the password's hash: a new password makes the ticket useless. */
    private static function print(User $user): string
    {
        return hash('sha256', $user->getAuthPassword());
    }
}
