<?php

namespace Qa;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;

/**
 * Sandbox-only request profiler (NOT part of the app; wired in locally by a throwaway edit of
 * bootstrap/providers.php). Appends one JSON line per request to $QA_PROFILE_FILE: query count, DB time,
 * wall time, peak memory and every statement slower than 50 ms.
 */
class QaProfiler extends ServiceProvider
{
    public function boot(): void
    {
        $file = getenv('QA_PROFILE_FILE');
        if (! $file) {
            return;
        }
        $start = $_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true);
        $queries = [];
        DB::listen(function ($q) use (&$queries): void {
            $queries[] = [$q->time, $q->sql, $q->connectionName, $q->bindings];
        });
        $this->app->terminating(function () use (&$queries, $file, $start): void {
            $db = array_sum(array_column($queries, 0));
            $slow = array_values(array_filter($queries, fn ($q) => $q[0] >= 50));
            $dup = array_count_values(array_map(fn ($q) => $q[1], $queries));
            arsort($dup);
            file_put_contents($file, json_encode([
                'uri' => request()->getRequestUri(), 'status' => http_response_code(), 'wall_ms' => round((microtime(true) - $start) * 1000, 1),
                'queries' => count($queries), 'db_ms' => round($db, 1), 'peak_mb' => round(memory_get_peak_usage(true) / 1048576, 1),
                'slow' => array_map(fn ($q) => ['ms' => round($q[0], 1), 'sql' => substr($q[1], 0, 2500), 'bindings' => array_map(fn ($b) => $b instanceof \DateTimeInterface ? $b->format('Y-m-d H:i:s') : $b, $q[3])], $slow),
                'top_repeat' => array_slice(array_map(fn ($sql, $n) => ['n' => $n, 'sql' => substr($sql, 0, 160)], array_keys($dup), $dup), 0, 1),
            ], JSON_UNESCAPED_UNICODE)."\n", FILE_APPEND);
        });
    }
}
