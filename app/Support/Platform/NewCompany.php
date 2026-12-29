<?php

namespace App\Support\Platform;

use App\Enums\ProvisioningStatus;
use App\Enums\TenantStatus;
use App\Models\CompanyProvisioning;
use App\Models\PlatformAdmin;
use App\Models\SignupRequest;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A new company asked for in the panel, before its preparation is queued
 * (ProvisionCompany): one per code and one per signup request, even when
 * the form is sent twice at once (a double press, two tabs). The second is
 * told so, never given an error page.
 */
class NewCompany
{
    /**
     * @param  array<string, mixed>  $data  StoreCompanyRequest's validated data
     *
     * @throws ValidationException when the code or the request is being prepared already
     */
    public function prepare(array $data, string $domain, PlatformAdmin $admin): CompanyProvisioning
    {
        try {
            return DB::connection((new CompanyProvisioning)->getConnectionName())->transaction(function () use ($data, $domain, $admin): CompanyProvisioning {
                $requestId = $data['signup_request_id'] ?? null;

                if ($requestId !== null) {
                    // The request held while its company is asked for: a second press waits, then finds it taken.
                    SignupRequest::query()->whereKey($requestId)->lockForUpdate()->first();
                    if (CompanyProvisioning::query()->where('signup_request_id', $requestId)->whereIn('status', [...ProvisioningStatus::inProgress(), ProvisioningStatus::Ready])->exists()) {
                        throw ValidationException::withMessages(['signup_request_id' => __('This request became a company, or one is being prepared from it.')]);
                    }
                    // A try that failed gives way, whatever its code.
                    CompanyProvisioning::query()->where('signup_request_id', $requestId)->where('status', ProvisioningStatus::Failed)->delete();
                }

                // An earlier try at the same code gives way to this one: one that failed, or one whose company is gone (the code is free).
                CompanyProvisioning::query()->where('tenant_id', $data['code'])->whereNotIn('status', ProvisioningStatus::inProgress())->delete();

                return CompanyProvisioning::query()->create([
                    'tenant_id' => $data['code'],
                    'name' => $data['name'],
                    'domain' => $domain,
                    'database_name' => $data['database_name'] ?? null,
                    'admin_username' => $data['admin_username'],
                    'admin_name' => $data['admin_name'],
                    'contact_phone' => $data['contact_phone'] ?? null,
                    'contact_email' => $data['contact_email'] ?? null,
                    'plan_id' => $data['plan_id'] ?? null,
                    'company_status' => $data['status'],
                    'ends_at' => isset($data['months']) ? CompanyLifecycle::today()->addMonthsNoOverflow((int) $data['months']) : null,
                    'trial_ends_at' => $data['status'] === TenantStatus::Trial->value ? CompanyLifecycle::today()->addDays((int) $data['trial_days']) : null,
                    'signup_request_id' => $requestId,
                    'platform_admin_id' => $admin->id,
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            // The other press got there first (its code or its request).
            throw ValidationException::withMessages(['code' => __('This company is being prepared already. Open the companies to follow it.')]);
        }
    }
}
