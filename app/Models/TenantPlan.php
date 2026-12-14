<?php

namespace App\Models;

use App\Enums\TenantStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * The plan a company is on, from when, until when, and the end of its trial.
 */
#[Fillable(['tenant_id', 'plan_id', 'starts_at', 'ends_at', 'trial_ends_at'])]
class TenantPlan extends Model
{
    use CentralConnection;

    protected function casts(): array
    {
        return [
            'starts_at' => 'date',
            'ends_at' => 'date',
            'trial_ends_at' => 'date',
        ];
    }

    /**
     * The last day the company is open on this plan: the end of its trial
     * while it is on trial (or the plan's end, if sooner), else the plan's
     * end; none for an open-ended plan.
     */
    public function endsOn(TenantStatus $status): ?CarbonInterface
    {
        $ends = array_filter([$status === TenantStatus::Trial ? $this->trial_ends_at : null, $this->ends_at]);

        return $ends === [] ? null : min($ends);
    }

    /**
     * @return BelongsTo<Plan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
