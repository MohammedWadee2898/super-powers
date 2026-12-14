<?php

namespace App\Http\Controllers\Platform;

use App\Enums\ProvisioningStatus;
use App\Enums\TenantStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\StoreCompanyRequest;
use App\Http\Requests\Platform\UpdateCompanyPlanRequest;
use App\Http\Requests\Platform\UpdateCompanyStatusRequest;
use App\Jobs\ProvisionCompany;
use App\Models\CompanyProvisioning;
use App\Models\Plan;
use App\Models\PlatformAuditLog;
use App\Models\SignupRequest;
use App\Models\Tenant;
use App\Models\TenantPlan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The companies on the platform: the list, a company's page (its status and
 * plan), and a new company, prepared in the background (ProvisionCompany).
 */
class CompanyController extends Controller
{
    /** How many days ahead the list of companies whose trial or plan ends soon looks. */
    public const ENDING_SOON_DAYS = 7;

    public function index(): Response
    {
        $companies = Tenant::query()->with(['domains', 'tenantPlan.plan'])->orderBy('name')->get();

        return Inertia::render('Platform/Companies/Index', [
            'companies' => $companies->map(fn (Tenant $tenant): array => $this->summary($tenant)),
            'endingSoon' => $companies
                ->filter(fn (Tenant $tenant): bool => $tenant->isActive() && $tenant->endsOn()?->between(today(), today()->addDays(self::ENDING_SOON_DAYS)) === true)
                ->sortBy(fn (Tenant $tenant): string => $tenant->endsOn()->toDateString())
                ->map(fn (Tenant $tenant): array => ['id' => $tenant->id, 'name' => $tenant->name, 'endsOn' => $tenant->endsOn()->toDateString(), 'onTrial' => $tenant->status === TenantStatus::Trial])
                ->values(),
            'provisionings' => CompanyProvisioning::query()->where('status', '!=', ProvisioningStatus::Ready)->latest()->get()
                ->map(fn (CompanyProvisioning $provisioning): array => [...$provisioning->only(['id', 'tenant_id', 'name', 'domain', 'error']), 'status' => $provisioning->status->value]),
        ]);
    }

    public function show(Request $request, Tenant $tenant): Response
    {
        $tenant->load(['domains', 'tenantPlan.plan']);

        return Inertia::render('Platform/Companies/Show', [
            'company' => [
                ...$this->summary($tenant),
                'domains' => $tenant->domains->sortBy('id')->pluck('domain')->values(),
                'installDefaults' => $tenant->usesInstallDefaults(),
                'createdAt' => $tenant->created_at?->toDateString(),
                'startsAt' => $tenant->tenantPlan?->starts_at?->toDateString(),
            ],
            'plans' => Plan::query()->ordered()->get(['id', 'name']),
            'statuses' => TenantStatus::options(),
            // Its audit lines (with addresses) only for the roles that read the audit log.
            'audit' => $request->user('platform')->may('audit')
                ? PlatformAuditLog::query()->with('admin:id,name')->where('tenant_id', $tenant->id)->latest('id')->limit(20)->get()->map(fn (PlatformAuditLog $line): array => AuditLogController::line($line))
                : null,
        ]);
    }

    public function create(Request $request): Response
    {
        $signupRequest = $request->integer('request') ? SignupRequest::query()->find($request->integer('request')) : null;

        return Inertia::render('Platform/Companies/Create', [
            'plans' => Plan::query()->ordered()->get(['id', 'name']),
            'subdomainBase' => config('tenancy.subdomain_base') ?: null,
            'fromRequest' => $signupRequest?->only(['id', 'company_name', 'contact_name', 'plan_id']),
        ]);
    }

    public function store(StoreCompanyRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $provisioning = DB::connection((new CompanyProvisioning)->getConnectionName())->transaction(function () use ($request, $data): CompanyProvisioning {
            // An earlier try at the same code gives way to this one: one that failed, or one whose company is gone (the code is free).
            CompanyProvisioning::query()->where('tenant_id', $data['code'])->whereNotIn('status', ProvisioningStatus::inProgress())->delete();

            return CompanyProvisioning::query()->create([
                'tenant_id' => $data['code'],
                'name' => $data['name'],
                'domain' => $request->companyDomain(),
                'database_name' => $data['database_name'] ?? null,
                'admin_username' => $data['admin_username'],
                'admin_name' => $data['admin_name'],
                'plan_id' => $data['plan_id'] ?? null,
                'company_status' => $data['status'],
                'ends_at' => isset($data['months']) ? today()->addMonths((int) $data['months']) : null,
                'trial_ends_at' => $data['status'] === TenantStatus::Trial->value ? today()->addDays((int) $data['trial_days']) : null,
                'signup_request_id' => $data['signup_request_id'] ?? null,
                'platform_admin_id' => $request->user('platform')->id,
            ]);
        });

        ProvisionCompany::dispatch($provisioning);

        return to_route('platform.provisionings.show', $provisioning);
    }

    /**
     * How the company's preparation is going; once it is ready, its sign-in
     * address and its first Super Admin's password, shown until the owner
     * says it is copied (credentialsCopied), then never again.
     */
    public function provisioning(CompanyProvisioning $provisioning): Response
    {
        $credentials = $provisioning->status === ProvisioningStatus::Ready && $provisioning->admin_password !== null
            ? ['username' => $provisioning->admin_username, 'password' => $provisioning->admin_password]
            : null;

        $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'https';

        return Inertia::render('Platform/Companies/Provisioning', [
            'provisioning' => [
                ...$provisioning->only(['id', 'tenant_id', 'name', 'domain', 'error']),
                'status' => $provisioning->status->value,
                'loginUrl' => "{$scheme}://{$provisioning->domain}/login",
                'credentialsShown' => $provisioning->credentials_shown_at !== null && $credentials === null,
            ],
            'credentials' => $credentials,
        ]);
    }

    /**
     * The owner has copied the first sign-in: the password is forgotten.
     */
    public function credentialsCopied(CompanyProvisioning $provisioning): RedirectResponse
    {
        $cleared = CompanyProvisioning::query()->whereKey($provisioning->id)->whereNotNull('admin_password')->update(['admin_password' => null, 'credentials_shown_at' => now()]);

        if ($cleared > 0) {
            PlatformAuditLog::record('credentials.viewed', $provisioning->tenant_id, ['username' => $provisioning->admin_username]);
        }

        return to_route('platform.provisionings.show', $provisioning);
    }

    public function updateStatus(UpdateCompanyStatusRequest $request, Tenant $tenant): RedirectResponse
    {
        $status = TenantStatus::from($request->validated('status'));
        $from = $tenant->status;

        if ($from !== $status) {
            $tenant->forceFill(['status' => $status])->save();
            PlatformAuditLog::record('company.status', $tenant->id, ['from' => $from->value, 'to' => $status->value]);
        }

        return back()->with('status', 'تم حفظ حالة الشركة.');
    }

    public function updatePlan(UpdateCompanyPlanRequest $request, Tenant $tenant): RedirectResponse
    {
        $data = $request->validated();
        $current = $tenant->tenantPlan()->with('plan')->first();

        DB::connection($tenant->getConnectionName())->transaction(function () use ($tenant, $data, $current): void {
            if (($data['plan_id'] ?? null) === null) {
                $current?->delete();
            } else {
                TenantPlan::query()->updateOrCreate(['tenant_id' => $tenant->id], [
                    'plan_id' => $data['plan_id'],
                    'starts_at' => $data['starts_at'],
                    'ends_at' => $data['ends_at'] ?? null,
                    'trial_ends_at' => $data['trial_ends_at'] ?? null,
                ]);
            }

            PlatformAuditLog::record('company.plan', $tenant->id, [
                'from' => $current?->plan?->name,
                'to' => ($data['plan_id'] ?? null) === null ? null : Plan::query()->find($data['plan_id'])?->name,
                'ends_at' => $data['ends_at'] ?? null,
            ]);
        });

        return back()->with('status', 'تم حفظ خطة الشركة.');
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(Tenant $tenant): array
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
        ];
    }
}
