<?php

namespace App\Support\Platform;

use App\Enums\TenantStatus;
use App\Enums\ProvisioningStatus;
use App\Enums\SignupRequestStatus;
use App\Models\CompanyProvisioning;
use App\Models\DailyDigest;
use App\Models\SignupRequest;
use App\Models\Tenant;
use App\Support\Tenancy\TenantProvisioner;
use Illuminate\Support\Str;

/**
 * What the panel's companies pages show: the home (the platform at a
 * glance, those ending soon, the companies by state), a company's summary
 * row, and a free code for a company made from a request.
 */
class CompaniesPage
{
    /** The lists the companies page filters by, beside «all». */
    public const FILTERS = ['trial', 'active', 'ending_soon', 'grace', 'suspended', 'archived', 'cancelled'];

    public function __construct(private CompanyLifecycle $lifecycle, private PlatformBilling $billing) {}

    /**
     * The home's props: the filter, the companies in it, the overview (with
     * this month's revenue for the roles that see billing), those ending
     * soon with their WhatsApp reminder, and the companies being prepared.
     *
     * @return array<string, mixed>
     */
    public function index(string $filter, bool $withRevenue): array
    {
        $companies = Tenant::query()->with(['domains', 'tenantPlan.plan'])->orderBy('name')->get();
        // Each company's subscription once: its state, the lists and the counts all come from it.
        $subscriptions = $companies->mapWithKeys(fn (Tenant $tenant): array => [$tenant->id => $this->lifecycle->subscription($tenant)]);
        $inList = fn (Tenant $tenant, string $list): bool => in_array($list, [CompanyLifecycle::ENDING_SOON, CompanyLifecycle::GRACE], true)
            ? ($subscriptions[$tenant->id]['state'] ?? null) === $list
            : $tenant->status->value === $list;
        $filter = in_array($filter, self::FILTERS, true) ? $filter : 'all';
        $digest = DailyDigest::query()->latest('day')->first();

        return [
            'filter' => $filter,
            'companies' => $companies->filter(fn (Tenant $tenant): bool => $filter === 'all' || $inList($tenant, $filter))->values()
                ->map(fn (Tenant $tenant): array => [...$this->summary($tenant), 'state' => $subscriptions[$tenant->id]['state'] ?? null]),
            'overview' => [
                'counts' => collect(self::FILTERS)->mapWithKeys(fn (string $list): array => [$list => $companies->filter(fn (Tenant $tenant): bool => $inList($tenant, $list))->count()]),
                'revenue' => $withRevenue ? $this->billing->monthlyRevenue(CompanyLifecycle::today()) : null,
                'newRequests' => SignupRequest::query()->where('status', SignupRequestStatus::New)->count(),
                'digest' => $digest === null ? null : ['day' => $digest->day->toDateString(), 'summary' => $digest->summary],
            ],
            // Ending within the first reminder or in their grace, soonest first, each with its WhatsApp reminder.
            'endingSoon' => $companies
                ->filter(fn (Tenant $tenant): bool => $inList($tenant, CompanyLifecycle::ENDING_SOON) || $inList($tenant, CompanyLifecycle::GRACE))
                ->sortBy(fn (Tenant $tenant): string => $subscriptions[$tenant->id]['ends_on'])
                ->values()
                ->map(fn (Tenant $tenant): array => [
                    'id' => $tenant->id,
                    'name' => $tenant->name,
                    'endsOn' => $subscriptions[$tenant->id]['ends_on'],
                    'daysLeft' => $subscriptions[$tenant->id]['days_left'],
                    'state' => $subscriptions[$tenant->id]['state'],
                    'onTrial' => $subscriptions[$tenant->id]['on_trial'],
                    'whatsapp' => CompanyWhatsApp::reminder($tenant, $subscriptions[$tenant->id]),
                ]),
            'provisionings' => CompanyProvisioning::query()->where('status', '!=', ProvisioningStatus::Ready)->latest()->get()
                ->map(fn (CompanyProvisioning $provisioning): array => [...$provisioning->only(['id', 'tenant_id', 'name', 'domain', 'error']), 'status' => $provisioning->status->value]),
        ];
    }

    /**
     * A free company code from a request's company name ("كهرباء الشمال" →
     * "khrbaa-alshmal"), numbered when taken; "company-<request>" when the
     * name gives none.
     */
    public function suggestCode(SignupRequest $signupRequest): string
    {
        $base = Str::limit(trim(Str::slug(Str::ascii($signupRequest->company_name)), '-'), 24, '');
        $base = preg_match(TenantProvisioner::ID_PATTERN, $base) ? rtrim($base, '-') : "company-{$signupRequest->id}";
        $taken = fn (string $code): bool => Tenant::query()->whereKey($code)->exists() || CompanyProvisioning::query()->where('tenant_id', $code)->whereIn('status', ProvisioningStatus::inProgress())->exists();

        for ($code = $base, $number = 2; $taken($code); $number++) {
            $code = "{$base}-{$number}";
        }

        return $code;
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(Tenant $tenant): array
    {
        $plan = $tenant->tenantPlan;

        return [
            'id' => $tenant->id,
            'name' => $tenant->name,
            'status' => $tenant->status->value,
            'statusLabel' => __($tenant->status->label()),
            'domain' => $tenant->domains->sortBy('id')->first()?->domain,
            'plan' => $plan === null ? null : ['id' => $plan->plan_id, 'name' => $plan->plan->name],
            'endsAt' => $plan?->ends_at?->toDateString(),
            'trialEndsAt' => $plan?->trial_ends_at?->toDateString(),
            // Agreed open-ended: a plan with no end and no trial. Its payment form starts with «بلا انتهاء» ticked; a trial company always gets an end.
            'openEnded' => $plan !== null && $plan->ends_at === null && $plan->trial_ends_at === null && $tenant->status !== TenantStatus::Trial,
            // The last open day, the trial's while on trial.
            'endsOn' => $tenant->endsOn()?->toDateString(),
        ];
    }
}
