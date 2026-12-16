<?php

namespace App\Http\Controllers;

use App\Models\TenantPayment;
use App\Models\TenantPlan;
use App\Support\Platform\CompanyLifecycle;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The company's own subscription to the platform, for its Super Admins:
 * its plan and end, and the payments the platform recorded for it (read
 * only; the platform records them).
 */
class BillingSettingController extends Controller
{
    public function index(CompanyLifecycle $lifecycle): Response
    {
        Gate::authorize('view-billing');

        return Inertia::render('Settings/Billing', [
            'plan' => TenantPlan::query()->where('tenant_id', tenant()->getTenantKey())->with('plan:id,name')->first()?->plan?->name,
            'subscription' => $lifecycle->subscription(tenant()),
            'payments' => TenantPayment::query()->where('tenant_id', tenant()->getTenantKey())->latest('id')->limit(100)->get()
                ->map(fn (TenantPayment $payment): array => $payment->summary()),
        ]);
    }
}
