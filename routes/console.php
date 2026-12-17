<?php

use App\Support\Operations\Heartbeat;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Str;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Each runs for every active company in turn (App\Console\Concerns\RunsInEveryTenant), which also reports a
// company's failure and tells its Super Admins.
// The databases and stored files are backed up every night, and sent off the server when a backup disk is set.
Schedule::command('backup:run')->dailyAt('02:30')->withoutOverlapping();
// A run stopped half way (a deploy, a restart) holds its lock ten minutes, not Laravel's default day.
Schedule::command('closings:process')->everyMinute()->withoutOverlapping(10);
Schedule::command('readings:prepare-distributions')->hourly()->withoutOverlapping(10);
// Records kept for a while only (API v2's operation records) are removed once they are old.
Schedule::command('tenants:prune')->dailyAt('03:30')->withoutOverlapping();

// The companies' lifecycle (config/platform.php, docs/saas/LIFECYCLE.ar.md), each step audited and safe to run twice:
// a company whose trial or plan ended is suspended once its grace is over (its data kept; the panel can resume it),
Schedule::command('platform:expire-companies')->dailyAt('00:20')->withoutOverlapping(10);
// one suspended long enough is archived after a final backup (never deleted by itself),
Schedule::command('platform:archive-companies')->dailyAt('03:00')->withoutOverlapping(60);
// those ending soon are reminded once per threshold (7, 3, 1 days),
Schedule::command('platform:send-reminders')->dailyAt('09:10')->withoutOverlapping(10);
// and the owners get the day's digest (mail, and the panel's overview), from 07:40; each later hour mails it
// again only while no owner could be emailed (the mail was down).
Schedule::command('platform:daily-digest')->hourlyAt(40)->between('7:00', '23:59')->withoutOverlapping(10);

// A queue that keeps more than 100 jobs waiting (a stopped worker) is reported, through the QueueBusy event.
Schedule::command('queue:monitor database:default --max=100')->everyFiveMinutes();

// Every duty runs on one server only when the site runs on several (a lock in the cache), and leaves a
// heartbeat (when it last finished, and whether it succeeded) for the health check (/health, the panel).
foreach (Schedule::events() as $event) {
    $duty = (string) Str::of($event->command)->after('artisan')->trim(" '")->before(' ');
    $event->onOneServer()
        ->onSuccess(fn () => Heartbeat::record($duty, true))
        ->onFailure(fn () => Heartbeat::record($duty, false))
        // Any duty finishing shows the scheduler is running, whichever duties there are.
        ->after(fn () => Heartbeat::record('scheduler', true));
}
