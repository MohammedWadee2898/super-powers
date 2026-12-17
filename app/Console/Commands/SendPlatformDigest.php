<?php

namespace App\Console\Commands;

use App\Enums\PlatformRole;
use App\Mail\PlatformDigest as PlatformDigestMail;
use App\Models\DailyDigest;
use App\Models\PlatformAdmin;
use App\Support\Platform\CompanyLifecycle;
use App\Support\Platform\PlatformDigest;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendPlatformDigest extends Command
{
    protected $signature = 'platform:daily-digest';

    protected $description = 'Keep today\'s digest of the platform for the panel and email it to the platform owners, once a day';

    public function handle(PlatformDigest $digest): int
    {
        $day = CompanyLifecycle::today()->toDateString();
        $summary = $digest->summary(now());

        // Claimed by its day: a second run (another server, a retry) sends nothing.
        if (DailyDigest::query()->insertOrIgnore(['day' => $day, 'summary' => json_encode($summary, JSON_UNESCAPED_UNICODE), 'created_at' => now(), 'updated_at' => now()]) === 0) {
            $this->components->info("The digest of {$day} was already sent.");

            return self::SUCCESS;
        }

        $owners = PlatformAdmin::query()->where('role', PlatformRole::Owner)->orderBy('id')->get();
        $emailed = 0;
        foreach ($owners as $owner) {
            try {
                Mail::to($owner->email)->send(new PlatformDigestMail($day, $summary));
                $emailed++;
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        // No owner got it (the mail is down): the day is let go, so the next run sends it again.
        if ($owners->isNotEmpty() && $emailed === 0) {
            DailyDigest::query()->where('day', $day)->delete();
            $this->components->error("The digest of {$day} could not be emailed to any owner; the next run tries again.");

            return self::FAILURE;
        }

        $this->components->info("The digest of {$day} is kept and emailed to {$emailed} owners.");

        // Some owners got it: it is not sent twice to them, but the failure shows on the duty's heartbeat.
        return $emailed === $owners->count() ? self::SUCCESS : self::FAILURE;
    }
}
