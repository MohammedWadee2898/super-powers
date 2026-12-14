<?php

namespace App\Console\Commands;

use App\Enums\TenantStatus;
use App\Models\PlatformAuditLog;
use App\Models\Tenant;
use Illuminate\Console\Command;

class ExpireCompanies extends Command
{
    protected $signature = 'platform:expire-companies';

    protected $description = 'Suspend every open company whose trial or plan ended before today (never the adopted install or a company without a plan), each audited';

    public function handle(): int
    {
        $expired = Tenant::query()->active()->has('tenantPlan')->with('tenantPlan')->orderBy('id')->get()
            ->filter(fn (Tenant $tenant): bool => $tenant->endsOn()?->lt(today()) ?? false);

        foreach ($expired as $tenant) {
            $from = $tenant->status;
            $endedOn = $tenant->endsOn()->toDateString();
            $tenant->forceFill(['status' => TenantStatus::Suspended])->save();
            PlatformAuditLog::record('company.expired', $tenant->id, ['from' => $from->value, 'to' => TenantStatus::Suspended->value, 'ended_on' => $endedOn]);
            $this->components->twoColumnDetail($tenant->id, "suspended (ended {$endedOn})");
        }

        $this->components->info("{$expired->count()} companies suspended.");

        return self::SUCCESS;
    }
}
