<?php

namespace App\Console\Commands;

use App\Mail\RenewalReminder;
use App\Models\Tenant;
use App\Support\Platform\CompanyLifecycle;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendRenewalReminders extends Command
{
    protected $signature = 'platform:send-reminders';

    protected $description = 'Remind every open company whose trial or plan ends within a threshold (PLATFORM_REMINDER_DAYS: 7, 3, 1 days), once per threshold, by email to the one kept for it';

    public function handle(CompanyLifecycle $lifecycle): int
    {
        $sent = 0;
        $failed = 0;

        foreach (Tenant::query()->active()->has('tenantPlan')->with('tenantPlan')->orderBy('id')->get() as $tenant) {
            $subscription = $lifecycle->subscription($tenant);
            $threshold = $subscription === null || $subscription['days_left'] < 0 ? null : $this->threshold($subscription['days_left']);

            // Without an email nothing is claimed: an email kept later still gets the reminder due then.
            if ($threshold === null || $tenant->contactEmail() === null) {
                continue;
            }

            // Claimed first, by the unique (company, end, threshold): a second run, or a second server, finds it taken.
            $claimed = $this->reminders()->insertOrIgnore([
                'tenant_id' => $tenant->id,
                'ends_on' => $subscription['ends_on'],
                'days_before' => $threshold,
                'email' => $tenant->contactEmail(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($claimed === 0) {
                continue;
            }

            try {
                Mail::to($tenant->contactEmail())->send(new RenewalReminder($tenant, $subscription));
                $this->reminders()->where(['tenant_id' => $tenant->id, 'ends_on' => $subscription['ends_on'], 'days_before' => $threshold])->update(['sent_at' => now()]);
                $sent++;
                $this->components->twoColumnDetail($tenant->id, "reminded ({$subscription['days_left']} days left)");
            } catch (Throwable $exception) {
                // Not sent: the claim is let go, so the next run tries again.
                report($exception);
                $this->reminders()->where(['tenant_id' => $tenant->id, 'ends_on' => $subscription['ends_on'], 'days_before' => $threshold])->delete();
                $failed++;
            }
        }

        $this->components->info("{$sent} reminders sent.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * The reminder due with this many days left: the nearest threshold not
     * below it (a run missed on day 7 still sends the 7-day one on day 6).
     */
    private function threshold(int $daysLeft): ?int
    {
        $due = array_filter(CompanyLifecycle::reminderDays(), fn (int $day): bool => $day >= $daysLeft);

        return $due === [] ? null : min($due);
    }

    private function reminders(): Builder
    {
        return DB::connection(config('tenancy.database.central_connection'))->table('tenant_reminders');
    }
}
