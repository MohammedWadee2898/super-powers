<?php

namespace App\Console\Commands;

use App\Enums\TenantStatus;
use App\Models\PlatformAuditLog;
use App\Models\Tenant;
use App\Support\Platform\CompanyLifecycle;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ExpireCompanies extends Command
{
    protected $signature = 'platform:expire-companies';

    protected $description = 'Suspend every open company whose trial or plan ended before its grace (PLATFORM_GRACE_DAYS) (never the adopted install or a company without a plan), each audited';

    public function handle(CompanyLifecycle $lifecycle): int
    {
        $suspended = 0;

        foreach (Tenant::query()->openOnPlan()->orderBy('id')->get()->filter($lifecycle->isPastGrace(...)) as $tenant) {
            // Read again, locked: a payment or an edit since the list was read is never saved over.
            $endedOn = DB::connection($tenant->getConnectionName())->transaction(function () use ($tenant, $lifecycle): ?string {
                $tenant = Tenant::query()->whereKey($tenant->getKey())->lockForUpdate()->with('tenantPlan')->first();
                if ($tenant === null || ! $lifecycle->isPastGrace($tenant)) {
                    return null;
                }

                $from = $tenant->status;
                $endedOn = $tenant->endsOn()->toDateString();
                $tenant->forceFill(['status' => TenantStatus::Suspended])->save();
                PlatformAuditLog::record('company.expired', $tenant->id, ['from' => $from->value, 'to' => TenantStatus::Suspended->value, 'ended_on' => $endedOn, 'grace_days' => CompanyLifecycle::graceDays()]);

                return $endedOn;
            });

            if ($endedOn !== null) {
                $suspended++;
                $this->components->twoColumnDetail($tenant->id, "suspended (ended {$endedOn})");
            }
        }

        $this->components->info("{$suspended} companies suspended.");

        return self::SUCCESS;
    }
}
