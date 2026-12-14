<?php

namespace App\Support\Operations;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Throwable;

/**
 * The platform's state at a glance, for the /health address and the
 * panel: the platform's database answers, the queue is not piling up, no
 * background job failed lately, the scheduler is running and last night's
 * backup succeeded. Each check is `ok`, `warn` (worth a look) or `fail`
 * (something stopped), with a line for the owner (lang/ar.json). Read in the
 * platform's own context (outside any company).
 */
class HealthCheck
{
    /** Some duty finishes every minute (closings:process) or five (the queue watch); older than this, the scheduler has stopped. */
    private const SCHEDULER_STALE_MINUTES = 10;

    /** The backup runs nightly; older than this, a night was missed. */
    private const BACKUP_STALE_HOURS = 26;

    /**
     * @return array<string, array{status: 'ok'|'warn'|'fail', message: string}>
     */
    public function run(): array
    {
        return [
            'database' => $this->database(),
            'queue' => $this->queue(),
            'failed_jobs' => $this->failedJobs(),
            'scheduler' => $this->scheduler(),
            'backup' => $this->backup(),
        ];
    }

    /**
     * @param  array<string, array{status: string, message: string}>  $checks
     */
    public static function healthy(array $checks): bool
    {
        return collect($checks)->doesntContain('status', 'fail');
    }

    /** @return array{status: 'ok'|'fail', message: string} */
    private function database(): array
    {
        try {
            DB::connection(config('tenancy.database.central_connection'))->select('select 1');

            return ['status' => 'ok', 'message' => __('The platform\'s database answers.')];
        } catch (Throwable) {
            return ['status' => 'fail', 'message' => __('The platform\'s database does not answer.')];
        }
    }

    /** @return array{status: 'ok'|'fail', message: string} */
    private function queue(): array
    {
        $limit = (int) config('powercollect.health.queue_backlog');

        try {
            // Jobs due now: one delayed on purpose (a retry later, a held company's) is not a backlog.
            $waiting = Queue::connection()->pendingSize();
        } catch (Throwable) {
            return ['status' => 'fail', 'message' => __('The job queue could not be read.')];
        }

        return $waiting > $limit
            ? ['status' => 'fail', 'message' => __(':count jobs are waiting in the queue: check that the queue worker is running.', ['count' => $waiting])]
            : ['status' => 'ok', 'message' => __(':count jobs are waiting in the queue.', ['count' => $waiting])];
    }

    /** @return array{status: 'ok'|'warn', message: string} */
    private function failedJobs(): array
    {
        if (config('queue.failed.driver') !== 'database-uuids') {
            return ['status' => 'ok', 'message' => __('Failed jobs are not kept in the database.')];
        }

        try {
            $failed = DB::connection(config('queue.failed.database'))->table(config('queue.failed.table'))->where('failed_at', '>=', now()->subDay())->count();
        } catch (Throwable) {
            return ['status' => 'warn', 'message' => __('The failed jobs could not be read.')];
        }

        return $failed > 0
            ? ['status' => 'warn', 'message' => __(':count background jobs failed in the last 24 hours: see the server log (php artisan queue:failed).', ['count' => $failed])]
            : ['status' => 'ok', 'message' => __('No background job failed in the last 24 hours.')];
    }

    /** @return array{status: 'ok'|'warn'|'fail', message: string} */
    private function scheduler(): array
    {
        $beat = Heartbeat::last('scheduler');

        if ($beat === null) {
            return ['status' => 'warn', 'message' => __('The scheduler has not been seen running yet.')];
        }

        $minutes = (int) floor((now()->getTimestamp() - $beat['at']) / 60);

        return $minutes > self::SCHEDULER_STALE_MINUTES
            ? ['status' => 'fail', 'message' => __('The scheduler has not run for :minutes minutes: check that it is running.', ['minutes' => $minutes])]
            : ['status' => 'ok', 'message' => __('The scheduler is running.')];
    }

    /** @return array{status: 'ok'|'warn'|'fail', message: string} */
    private function backup(): array
    {
        $beat = Heartbeat::last('backup:run');

        if ($beat === null) {
            return ['status' => 'warn', 'message' => __('No backup has been recorded yet.')];
        }

        if (! $beat['ok']) {
            return ['status' => 'fail', 'message' => __('The last backup failed: see the server log.')];
        }

        $hours = (int) floor((now()->getTimestamp() - $beat['at']) / 3600);

        return $hours > self::BACKUP_STALE_HOURS
            ? ['status' => 'fail', 'message' => __('The last successful backup was :hours hours ago.', ['hours' => $hours])]
            : ['status' => 'ok', 'message' => __('The last backup succeeded.')];
    }
}
