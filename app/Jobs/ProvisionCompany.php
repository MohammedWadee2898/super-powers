<?php

namespace App\Jobs;

use App\Enums\ProvisioningStatus;
use App\Enums\SignupRequestStatus;
use App\Models\CompanyProvisioning;
use App\Models\PlatformAdmin;
use App\Models\PlatformAuditLog;
use App\Models\SignupRequest;
use App\Models\Tenant;
use App\Models\TenantPlan;
use App\Support\Tenancy\TenantProvisioner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Makes the company the panel asked for, outside any request: its record,
 * address and database through TenantProvisioner, then its status and plan.
 * The first Super Admin's password is kept (encrypted) for the panel to
 * show once. A failure leaves no company behind (TenantProvisioner) and is
 * shown in the panel with its reason; the code can then be asked for again.
 */
class ProvisionCompany implements ShouldQueue
{
    use Queueable;

    /** Run once: a half-made company is undone by the provisioner, not tried again. */
    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(public CompanyProvisioning $provisioning) {}

    public function handle(TenantProvisioner $provisioner): void
    {
        $provisioning = $this->provisioning->fresh('plan');

        if ($provisioning === null || $provisioning->status !== ProvisioningStatus::Pending) {
            return;
        }

        try {
            $password = $provisioner->create(
                $provisioning->tenant_id,
                $provisioning->name,
                $provisioning->domain,
                ['name' => $provisioning->database_name],
                $provisioning->database_name === null,
                $provisioning->admin_username,
                $provisioning->admin_name,
            );
        } catch (Throwable $exception) {
            report($exception);
            $this->failed($exception);

            return;
        }

        DB::connection($provisioning->getConnectionName())->transaction(function () use ($provisioning, $password): void {
            Tenant::query()->findOrFail($provisioning->tenant_id)->forceFill(['status' => $provisioning->company_status])->save();

            if ($provisioning->plan_id !== null) {
                TenantPlan::query()->create([
                    'tenant_id' => $provisioning->tenant_id,
                    'plan_id' => $provisioning->plan_id,
                    'starts_at' => today(),
                    'ends_at' => $provisioning->ends_at,
                    'trial_ends_at' => $provisioning->trial_ends_at,
                ]);
            }

            if ($provisioning->signup_request_id !== null) {
                SignupRequest::query()->whereKey($provisioning->signup_request_id)->update(['status' => SignupRequestStatus::Converted, 'tenant_id' => $provisioning->tenant_id]);
            }

            $provisioning->forceFill(['status' => ProvisioningStatus::Ready, 'admin_password' => $password])->save();

            PlatformAuditLog::record('company.created', $provisioning->tenant_id, [
                'name' => $provisioning->name,
                'domain' => $provisioning->domain,
                'plan' => $provisioning->plan?->name,
                'status' => $provisioning->company_status->value,
            ], PlatformAdmin::query()->find($provisioning->platform_admin_id));
        });
    }

    public function failed(?Throwable $exception): void
    {
        $this->provisioning->forceFill(['status' => ProvisioningStatus::Failed, 'error' => $exception?->getMessage()])->save();
    }
}
