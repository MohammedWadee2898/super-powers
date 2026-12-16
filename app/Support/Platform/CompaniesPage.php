<?php

namespace App\Support\Platform;

use App\Enums\ProvisioningStatus;
use App\Enums\SignupRequestStatus;
use App\Enums\TenantStatus;
use App\Models\CompanyProvisioning;
use App\Models\SignupRequest;
use App\Models\Tenant;
use App\Support\Tenancy\TenantProvisioner;
use Illuminate\Support\Facades\DB;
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
        $states = $companies->mapWithKeys(fn (Tenant $tenant): array => [$tenant->id => $this->lifecycle->subscription($tenant)['state'] ?? null]);
        $filter = in_array($filter, self::FILTERS, true) ? $filter : 'all';
        $inFilter = fn (Tenant $tenant): bool => match ($filter) {
            'all' => true,
            'ending_soon', 'grace' => $states[$tenant->id] === $filter,
            default => $tenant->status->value === $filter,
        };
        $digest = DB::connection(config('tenancy.database.central_connection'))->table('platform_digests')->latest('day')->first();

        return [
            'filter' => $filter,
            'companies' => $companies->filter($inFilter)->values()->map(fn (Tenant $tenant): array => [...$this->summary($tenant), 'state' => $states[$tenant->id]]),
            'overview' => [
                'counts' => [
                    'trial' => $companies->where('status', TenantStatus::Trial)->count(),
                    'active' => $companies->where('status', TenantStatus::Active)->count(),
                    'ending_soon' => $states->filter(fn (?string $state): bool => $state === CompanyLifecycle::ENDING_SOON)->count(),
                    'grace' => $states->filter(fn (?string $state): bool => $state === CompanyLifecycle::GRACE)->count(),
                    'suspended' => $companies->where('status', TenantStatus::Suspended)->count(),
                    'archived' => $companies->where('status', TenantStatus::Archived)->count(),
                    'cancelled' => $companies->where('status', TenantStatus::Cancelled)->count(),
                ],
                'revenue' => $withRevenue ? $this->billing->monthlyRevenue(today()) : null,
                'newRequests' => SignupRequest::query()->where('status', SignupRequestStatus::New)->count(),
                'digest' => $digest === null ? null : ['day' => $digest->day, 'summary' => json_decode($digest->summary, true)],
            ],
            'endingSoon' => $this->lifecycle->endingSoon($companies)->map(function (Tenant $tenant): array {
                $subscription = $this->lifecycle->subscription($tenant);

                return [
                    'id' => $tenant->id,
                    'name' => $tenant->name,
                    'endsOn' => $subscription['ends_on'],
                    'daysLeft' => $subscription['days_left'],
                    'state' => $subscription['state'],
                    'onTrial' => $subscription['on_trial'],
                    'whatsapp' => CompanyWhatsApp::reminder($tenant, $subscription),
                ];
            }),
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
            // The last open day, the trial's while on trial.
            'endsOn' => $tenant->endsOn()?->toDateString(),
        ];
    }
}
