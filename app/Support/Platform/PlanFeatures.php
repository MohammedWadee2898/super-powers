<?php

namespace App\Support\Platform;

use App\Enums\PermissionKey;
use App\Enums\PlanFeature;
use App\Enums\PlanLimit;
use App\Models\Plan;
use App\Models\TenantPlan;
use Illuminate\Validation\ValidationException;

/**
 * The company's plan, asked before any permission: a page opens only when
 * the plan has its feature and the user holds its permission, and a
 * subscription, branch or user is added only within the plan's limits.
 * Existing data is never closed. Outside a company, in the adopted install
 * (install_defaults) and in a company with no plan, everything is open.
 * Read once per request or job (scoped).
 */
class PlanFeatures
{
    private bool $resolved = false;

    private ?Plan $plan = null;

    public function plan(): ?Plan
    {
        if (! $this->resolved) {
            $this->resolved = true;
            $this->plan = tenancy()->initialized && ! tenant()->usesInstallDefaults()
                ? TenantPlan::query()->where('tenant_id', tenant()->getTenantKey())->with('plan')->first()?->plan
                : null;
        }

        return $this->plan;
    }

    public function allows(PlanFeature $feature): bool
    {
        return $this->plan()?->allows($feature) ?? true;
    }

    public function allowsPermission(PermissionKey $key): bool
    {
        $feature = PlanFeature::forPermission($key);

        return $feature === null || $this->allows($feature);
    }

    /**
     * Refuse one more of what the plan limits, once the company has reached it.
     *
     * @throws ValidationException
     */
    public function ensureCanAdd(PlanLimit $limit): void
    {
        $most = $this->plan()?->limit($limit);

        if ($most !== null && $limit->used() >= $most) {
            throw ValidationException::withMessages([
                'plan_limit' => __('The company has reached its plan\'s limit of :most :what. To add more, upgrade the plan with the platform\'s team.', ['most' => $most, 'what' => __($limit->label())]),
            ]);
        }
    }
}
