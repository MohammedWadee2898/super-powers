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
 * (something stopped), with a line in Arabic for the owner. Read in the
 * platform's own context (outside any company).
 */
class HealthCheck
{
    /** The scheduler runs closings:process every minute; older than this, it has stopped. */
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

            return ['status' => 'ok', 'message' => 'قاعدة بيانات المنصة تعمل.'];
        } catch (Throwable) {
            return ['status' => 'fail', 'message' => 'قاعدة بيانات المنصة لا تستجيب.'];
        }
    }

    /** @return array{status: 'ok'|'fail', message: string} */
    private function queue(): array
    {
        $limit = (int) config('powercollect.health.queue_backlog');

        try {
            $waiting = Queue::connection()->size();
        } catch (Throwable) {
            return ['status' => 'fail', 'message' => 'تعذّرت قراءة طابور المهام.'];
        }

        return $waiting > $limit
            ? ['status' => 'fail', 'message' => "في الطابور {$waiting} مهمة تنتظر: تأكد أن عامل الطوابير يعمل."]
            : ['status' => 'ok', 'message' => "في الطابور {$waiting} مهمة تنتظر."];
    }

    /** @return array{status: 'ok'|'warn', message: string} */
    private function failedJobs(): array
    {
        if (config('queue.failed.driver') !== 'database-uuids') {
            return ['status' => 'ok', 'message' => 'المهام الفاشلة لا تُحفظ في قاعدة البيانات.'];
        }

        try {
            $failed = DB::connection(config('queue.failed.database'))->table(config('queue.failed.table'))->where('failed_at', '>=', now()->subDay())->count();
        } catch (Throwable) {
            return ['status' => 'warn', 'message' => 'تعذّرت قراءة المهام الفاشلة.'];
        }

        return $failed > 0
            ? ['status' => 'warn', 'message' => "{$failed} مهمة خلفية فشلت خلال آخر 24 ساعة: راجع سجل الخادم (php artisan queue:failed)."]
            : ['status' => 'ok', 'message' => 'لم تفشل أي مهمة خلفية خلال آخر 24 ساعة.'];
    }

    /** @return array{status: 'ok'|'warn'|'fail', message: string} */
    private function scheduler(): array
    {
        $beat = Heartbeat::last('closings:process');

        if ($beat === null) {
            return ['status' => 'warn', 'message' => 'لم يُسجَّل تشغيل للمجدول بعد.'];
        }

        $minutes = (int) floor((now()->getTimestamp() - $beat['at']) / 60);

        return $minutes > self::SCHEDULER_STALE_MINUTES
            ? ['status' => 'fail', 'message' => "المجدول لم يعمل منذ {$minutes} دقيقة: تأكد من تشغيله."]
            : ['status' => 'ok', 'message' => 'المجدول يعمل.'];
    }

    /** @return array{status: 'ok'|'warn'|'fail', message: string} */
    private function backup(): array
    {
        $beat = Heartbeat::last('backup:run');

        if ($beat === null) {
            return ['status' => 'warn', 'message' => 'لم تُسجَّل نسخة احتياطية بعد.'];
        }

        if (! $beat['ok']) {
            return ['status' => 'fail', 'message' => 'فشلت آخر نسخة احتياطية: راجع سجل الخادم.'];
        }

        $hours = (int) floor((now()->getTimestamp() - $beat['at']) / 3600);

        return $hours > self::BACKUP_STALE_HOURS
            ? ['status' => 'fail', 'message' => "آخر نسخة احتياطية ناجحة قبل {$hours} ساعة."]
            : ['status' => 'ok', 'message' => 'آخر نسخة احتياطية نجحت.'];
    }
}
