<?php

namespace App\Models;

use App\Enums\ProvisioningStatus;
use App\Enums\TenantStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * A company the panel asked for, prepared in the background
 * (ProvisionCompany): what to make it with, how it went, and its first
 * Super Admin's password (encrypted), kept only until the panel shows it once.
 *
 * @property ProvisioningStatus $status
 * @property TenantStatus $company_status
 */
#[Fillable([
    'tenant_id', 'name', 'domain', 'database_name', 'admin_username', 'admin_name', 'contact_phone', 'contact_email',
    'plan_id', 'company_status', 'ends_at', 'trial_ends_at', 'signup_request_id', 'platform_admin_id',
])]
#[Hidden(['admin_password'])]
class CompanyProvisioning extends Model
{
    use CentralConnection;

    protected $attributes = ['status' => 'pending'];

    protected function casts(): array
    {
        return [
            'status' => ProvisioningStatus::class,
            'company_status' => TenantStatus::class,
            'admin_password' => 'encrypted',
            'ends_at' => 'date',
            'trial_ends_at' => 'date',
            'credentials_shown_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<SignupRequest, $this>
     */
    public function signupRequest(): BelongsTo
    {
        return $this->belongsTo(SignupRequest::class);
    }

    /**
     * @return BelongsTo<Plan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }
}
