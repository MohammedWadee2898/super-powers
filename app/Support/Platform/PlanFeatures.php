<?php

namespace App\Support\Platform;

use App\Enums\PermissionKey;
use App\Enums\PlanFeature;
use App\Enums\PlanLimit;
use App\Models\Plan;
use App\Models\TenantPlan;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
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
    /** How long an add waits for another one under the same limit to finish. */
    public const LOCK_WAIT_SECONDS = 5;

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
     * Add one more of what the plan limits, after checking there is room:
     * the check and the adding hold the company's lock on that limit, so two
     * adds at once cannot both take the last place. Without a limit it is
     * added at once.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $add
     * @return TResult
     *
     * @throws ValidationException
     */
    public function withRoomFor(PlanLimit $limit, Closure $add): mixed
    {
        if ($this->plan()?->limit($limit) === null) {
            return $add();
        }

        try {
            return Cache::lock('plan-limit:'.tenant()->getTenantKey().':'.$limit->value, 30)->block(self::LOCK_WAIT_SECONDS, function () use ($limit, $add): mixed {
                $this->ensureCanAdd($limit);

                return $add();
            });
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages(['plan_limit' => __('Another addition is being saved. Try again in a moment.')]);
        }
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
