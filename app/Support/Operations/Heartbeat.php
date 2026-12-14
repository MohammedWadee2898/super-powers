<?php

namespace App\Support\Operations;

use Illuminate\Support\Facades\Cache;

/**
 * When a scheduled duty last finished, and whether it succeeded, kept in
 * the platform's cache by the scheduler (routes/console.php) and read by
 * the health check: a scheduler that stopped, or a backup that has not
 * run, shows as an old or missing beat.
 */
class Heartbeat
{
    public static function record(string $duty, bool $succeeded): void
    {
        Cache::forever(self::key($duty), ['at' => now()->getTimestamp(), 'ok' => $succeeded]);
    }

    /**
     * @return array{at: int, ok: bool}|null
     */
    public static function last(string $duty): ?array
    {
        $beat = Cache::get(self::key($duty));

        return is_array($beat) && is_int($beat['at'] ?? null) ? ['at' => $beat['at'], 'ok' => (bool) ($beat['ok'] ?? false)] : null;
    }

    private static function key(string $duty): string
    {
        return "heartbeat:{$duty}";
    }
}
