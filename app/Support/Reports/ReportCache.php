<?php

namespace App\Support\Reports;

use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Caches report figures under a version that changes whenever the data
 * behind them may have changed, so a cached figure is never stale:
 *
 * - `history`: the ledger before today. It moves only when a line is
 *   changed in place or recorded with an earlier date, never when today's
 *   payments come in, so the opening balance of a past period stays cached.
 * - `activity`: anything the dashboard shows (lines, readings, boxes,
 *   subscriptions). Its figures are also kept for a minute at most.
 */
class ReportCache
{
    public const HISTORY = 'history';

    public const ACTIVITY = 'activity';

    /** @var array<string, true>|null the scopes touched while touchOnceAfter() runs */
    private static ?array $deferred = null;

    /**
     * The cached value for `key` at the current version of `scope`,
     * computed and kept for `seconds` (for good when null) when missing.
     *
     * @template TValue
     *
     * @param  Closure(): TValue  $compute
     * @return TValue
     */
    public static function remember(string $scope, string $key, ?int $seconds, Closure $compute): mixed
    {
        $cacheKey = "report:{$scope}:".self::version($scope).':'.$key;

        return $seconds === null
            ? Cache::rememberForever($cacheKey, $compute)
            : Cache::remember($cacheKey, $seconds, $compute);
    }

    /**
     * Mark everything cached under `scope` as out of date, once the change
     * is committed: the cache row is not held locked by every open write.
     */
    public static function touch(string $scope): void
    {
        if (self::$deferred !== null) {
            self::$deferred[$scope] = true;

            return;
        }

        DB::afterCommit(fn () => Cache::forever("report-version:{$scope}", (string) Str::ulid()));
    }

    /**
     * Runs work that changes many records one by one (a reader's upload of
     * fifty readings) and touches each scope it changed once, at its end,
     * instead of once per record: one cache write, not fifty on the same
     * row from every reader at once.
     *
     * @template TValue
     *
     * @param  Closure(): TValue  $work
     * @return TValue
     */
    public static function touchOnceAfter(Closure $work): mixed
    {
        if (self::$deferred !== null) {
            return $work();
        }

        self::$deferred = [];

        try {
            return $work();
        } finally {
            $scopes = array_keys(self::$deferred);
            self::$deferred = null;
            foreach ($scopes as $scope) {
                self::touch($scope);
            }
        }
    }

    private static function version(string $scope): string
    {
        return (string) Cache::get("report-version:{$scope}", '0');
    }
}
