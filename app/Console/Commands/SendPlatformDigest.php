<?php

namespace App\Console\Commands;

use App\Enums\PlatformRole;
use App\Mail\PlatformDigest as PlatformDigestMail;
use App\Models\DailyDigest;
use App\Models\PlatformAdmin;
use App\Support\Platform\CompanyLifecycle;
use App\Support\Platform\PlatformDigest;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendPlatformDigest extends Command
{
    protected $signature = 'platform:daily-digest';

    protected $description = 'Keep today\'s digest of the platform for the panel and email it to the platform owners once (run hourly: a digest the mail could not deliver is sent on the next run)';

    public function handle(PlatformDigest $digest): int
    {
        $day = CompanyLifecycle::today()->toDateString();

        // The day's digest is made once (a second server, a retry keep the first one) and shown in the panel at once.
        DailyDigest::query()->insertOrIgnore(['day' => $day, 'summary' => json_encode($digest->summary(now()), JSON_UNESCAPED_UNICODE), 'created_at' => now(), 'updated_at' => now()]);

        // Mailed once: the row stays locked while it is mailed, so a run beside this one waits and then finds it sent.
        return DB::connection((new DailyDigest)->getConnectionName())->transaction(function () use ($day): int {
            $kept = DailyDigest::query()->whereDate('day', $day)->lockForUpdate()->firstOrFail();

            if ($kept->emailed_at !== null) {
                $this->components->info("The digest of {$day} was already sent.");

                return self::SUCCESS;
            }

            $owners = PlatformAdmin::query()->where('role', PlatformRole::Owner)->orderBy('id')->get();
            $emailed = 0;
            foreach ($owners as $owner) {
                try {
                    Mail::to($owner->email)->send(new PlatformDigestMail($day, $kept->summary));
                    $emailed++;
                } catch (Throwable $exception) {
                    report($exception);
                }
            }

            // No owner got it (the mail is down): it stays unsent, and the next hourly run mails it.
            if ($owners->isNotEmpty() && $emailed === 0) {
                $this->components->error("The digest of {$day} could not be emailed to any owner; the next run tries again.");

                return self::FAILURE;
            }

            $kept->update(['emailed_at' => now()]);
            $this->components->info("The digest of {$day} is kept and emailed to {$emailed} owners.");

            // Some owners got it: it is not sent twice to them, but the failure shows on the duty's heartbeat.
            return $emailed === $owners->count() ? self::SUCCESS : self::FAILURE;
        });
    }
}
