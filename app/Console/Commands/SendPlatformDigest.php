<?php

namespace App\Console\Commands;

use App\Enums\PlatformRole;
use App\Mail\PlatformDigest as PlatformDigestMail;
use App\Models\PlatformAdmin;
use App\Support\Platform\PlatformDigest;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendPlatformDigest extends Command
{
    protected $signature = 'platform:daily-digest';

    protected $description = 'Keep today\'s digest of the platform for the panel and email it to the platform owners, once a day';

    public function handle(PlatformDigest $digest): int
    {
        $day = today()->toDateString();
        $summary = $digest->summary(now());
        $digests = DB::connection(config('tenancy.database.central_connection'))->table('platform_digests');

        // Claimed by its day: a second run (another server, a retry) sends nothing.
        if ($digests->insertOrIgnore(['day' => $day, 'summary' => json_encode($summary, JSON_UNESCAPED_UNICODE), 'created_at' => now(), 'updated_at' => now()]) === 0) {
            $this->components->info("The digest of {$day} was already sent.");

            return self::SUCCESS;
        }

        $emailed = 0;
        foreach (PlatformAdmin::query()->where('role', PlatformRole::Owner)->orderBy('id')->get() as $owner) {
            try {
                Mail::to($owner->email)->send(new PlatformDigestMail($day, $summary));
                $emailed++;
            } catch (Throwable $exception) {
                // The panel still shows it.
                report($exception);
            }
        }

        $digests->where('day', $day)->update(['emailed' => $emailed]);
        $this->components->info("The digest of {$day} is kept and emailed to {$emailed} owners.");

        return self::SUCCESS;
    }
}
