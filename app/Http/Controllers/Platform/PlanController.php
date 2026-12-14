<?php

namespace App\Http\Controllers\Platform;

use App\Enums\BillingPeriod;
use App\Enums\PlanFeature;
use App\Enums\ProvisioningStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\PlanRequest;
use App\Models\CompanyProvisioning;
use App\Models\Plan;
use App\Models\PlatformAuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The plans the owner offers. The landing page reads the same table, so a
 * change shows there at once. A plan a company is on cannot be deleted.
 */
class PlanController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Platform/Plans/Index', [
            'plans' => Plan::query()->ordered()->withCount('tenantPlans')->get()->map(fn (Plan $plan): array => [
                ...$plan->only(['id', 'name', 'description', 'price', 'currency', 'max_subscriptions', 'max_branches', 'max_users', 'features', 'sort_order', 'show_on_landing', 'highlighted']),
                'period' => __($plan->billing_period->label()),
                'companies' => $plan->tenant_plans_count,
            ]),
            'features' => PlanFeature::options(),
        ]);
    }

    public function create(): Response
    {
        return $this->form(null);
    }

    public function store(PlanRequest $request): RedirectResponse
    {
        $plan = $this->save(new Plan, $request->validated());
        PlatformAuditLog::record('plan.created', details: ['plan' => $plan->name]);

        return to_route('platform.plans.index')->with('status', 'تمت إضافة الخطة.');
    }

    public function edit(Plan $plan): Response
    {
        return $this->form($plan);
    }

    public function update(PlanRequest $request, Plan $plan): RedirectResponse
    {
        $before = $plan->only(['name', 'price', 'max_subscriptions', 'max_branches', 'max_users', 'features']);
        $this->save($plan, $request->validated());
        PlatformAuditLog::record('plan.updated', details: ['plan' => $plan->name, 'before' => $before]);

        return to_route('platform.plans.index')->with('status', 'تم حفظ الخطة.');
    }

    public function destroy(Plan $plan): RedirectResponse
    {
        if ($plan->tenantPlans()->exists()) {
            throw ValidationException::withMessages(['delete' => 'لا يمكن حذف خطة عليها شركات. انقل الشركات إلى خطة أخرى أولاً.']);
        }

        if (CompanyProvisioning::query()->where('plan_id', $plan->id)->whereIn('status', ProvisioningStatus::inProgress())->exists()) {
            throw ValidationException::withMessages(['delete' => 'لا يمكن حذف خطة شركةٍ قيد التجهيز. انتظر حتى تجهز ثم انقلها إلى خطة أخرى.']);
        }

        $plan->delete();
        PlatformAuditLog::record('plan.deleted', details: ['plan' => $plan->name]);

        return to_route('platform.plans.index')->with('status', 'تم حذف الخطة.');
    }

    private function form(?Plan $plan): Response
    {
        return Inertia::render('Platform/Plans/Edit', [
            'plan' => $plan?->only(['id', 'name', 'description', 'price', 'currency', 'billing_period', 'max_subscriptions', 'max_branches', 'max_users', 'features', 'sort_order', 'show_on_landing', 'highlighted']),
            'features' => PlanFeature::options(),
            'periods' => BillingPeriod::options(),
        ]);
    }

    /**
     * Save the plan; a plan marked «most requested» takes the mark from the others.
     *
     * @param  array<string, mixed>  $data
     */
    private function save(Plan $plan, array $data): Plan
    {
        return DB::connection($plan->getConnectionName())->transaction(function () use ($plan, $data): Plan {
            $plan->fill($data)->save();

            if ($plan->highlighted) {
                Plan::query()->whereKeyNot($plan->id)->update(['highlighted' => false]);
            }

            return $plan;
        });
    }
}
