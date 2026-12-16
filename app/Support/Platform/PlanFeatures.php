<?php

namespace App\Support\Platform;

use App\Enums\PermissionKey;
use App\Enums\PlanFeature;
use App\Enums\PlanLimit;
use App\Models\Plan;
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
 * Read once per request or job (scoped). API v2 asks it by its own feature
 * keys (enabled(), plan()).
 */
class PlanFeatures
{
    /**
     * API v2's feature keys (docs/saas/api-v2/SCREENS.md): the screens and
     * routes the app opens (ScreenCatalog, `v2.feature:<key>`).
     *
     * @var list<string>
     */
    public const KEYS = [
        'mobile_app', 'field_readings', 'reading_distribution', 'field_collections', 'split_payments',
        'sms_messaging', 'cash_boxes', 'dashboard', 'advanced_reports', 'financial_audit', 'disconnections', 'multi_branch',
    ];

    /** How long an add waits for another one under the same limit to finish. */
    public const LOCK_WAIT_SECONDS = 5;

    private bool $resolved = false;

    private ?Plan $plan = null;

    /** The company's plan; none outside a company, in the adopted install or without a plan. */
    public function currentPlan(): ?Plan
    {
        if (! $this->resolved) {
            $this->resolved = true;
            // Read through the company's own relation, so its end (Tenant::endsOn, the subscription banner) needs no second query.
            $this->plan = tenancy()->initialized && ! tenant()->usesInstallDefaults()
                ? tenant()->loadMissing('tenantPlan.plan')->tenantPlan?->plan
                : null;
        }

        return $this->plan;
    }

    /**
     * Whether API v2 feature `$key` (KEYS, from docs/saas/api-v2/SCREENS.md)
     * is open: the app's sign-in, messages and the reports follow the plan's
     * features, several branches its branch limit, and the daily field work
     * every plan has.
     */
    public function enabled(string $key): bool
    {
        return match ($key) {
            'mobile_app' => $this->allows(PlanFeature::MobileApp),
            'sms_messaging' => $this->allows(PlanFeature::Messages),
            'advanced_reports', 'financial_audit' => $this->allows(PlanFeature::AdvancedReports),
            'multi_branch' => ($this->currentPlan()?->limit(PlanLimit::Branches) ?? 2) > 1,
            default => in_array($key, self::KEYS, true),
        };
    }

    /**
     * The plan as API v2's `GET /me` sends it.
     *
     * @return array{name: ?string, features: list<string>, limits: array<string, ?int>, status: string, ends_at: ?string}
     */
    public function plan(): array
    {
        $plan = $this->currentPlan();
        $tenant = tenancy()->initialized ? tenant() : null;

        return [
            'name' => $plan?->name,
            'features' => array_values(array_filter(self::KEYS, $this->enabled(...))),
            'limits' => $plan === null ? [] : ['subscriptions' => $plan->limit(PlanLimit::Subscriptions), 'branches' => $plan->limit(PlanLimit::Branches), 'users' => $plan->limit(PlanLimit::Users)],
            'status' => $tenant?->status->value ?? 'active',
            'ends_at' => $tenant?->endsOn()?->toDateString(),
        ];
    }

    public function allows(PlanFeature $feature): bool
    {
        return $this->currentPlan()?->allows($feature) ?? true;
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
        if ($this->currentPlan()?->limit($limit) === null) {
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
        $most = $this->currentPlan()?->limit($limit);

        if ($most !== null && $limit->used() >= $most) {
            throw ValidationException::withMessages([
                'plan_limit' => __('The company has reached its plan\'s limit of :most :what. To add more, upgrade the plan with the platform\'s team.', ['most' => $most, 'what' => __($limit->label())]),
            ]);
        }
    }
}
