<?php

namespace App\Http\Controllers\Platform;

use App\Enums\PlatformPaymentMethod;
use App\Enums\ProvisioningStatus;
use App\Enums\SignupRequestStatus;
use App\Enums\TenantStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\DeleteCompanyRequest;
use App\Http\Requests\Platform\StoreCompanyRequest;
use App\Http\Requests\Platform\UpdateCompanyContactRequest;
use App\Http\Requests\Platform\UpdateCompanyPlanRequest;
use App\Http\Requests\Platform\UpdateCompanyStatusRequest;
use App\Jobs\ProvisionCompany;
use App\Models\CompanyProvisioning;
use App\Models\Plan;
use App\Models\PlatformAuditLog;
use App\Models\SignupRequest;
use App\Models\Tenant;
use App\Models\TenantPayment;
use App\Models\TenantPlan;
use App\Support\Platform\CompanyArchive;
use App\Support\Platform\CompanyLifecycle;
use App\Support\Platform\CompanyWhatsApp;
use App\Support\Platform\PlatformBilling;
use App\Support\Tenancy\TenantProvisioner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * The companies on the platform: the panel's home (the overview and the
 * list), a company's page (its status, plan, contact and payments), a new
 * company, prepared in the background (ProvisionCompany), and an archived
 * one deleted for good.
 */
class CompanyController extends Controller
{
    /** The lists the companies page filters by, beside «all». */
    public const FILTERS = ['trial', 'active', 'ending_soon', 'grace', 'suspended', 'archived', 'cancelled'];

    /**
     * The panel's home: the platform at a glance (companies by state, this
     * month's revenue, new requests, the latest daily digest), those ending
     * soon with their WhatsApp reminder, and the companies, filtered.
     */
    public function index(Request $request, CompanyLifecycle $lifecycle, PlatformBilling $billing): Response
    {
        $companies = Tenant::query()->with(['domains', 'tenantPlan.plan'])->orderBy('name')->get();
        $states = $companies->mapWithKeys(fn (Tenant $tenant): array => [$tenant->id => $lifecycle->subscription($tenant)['state'] ?? null]);
        $filter = in_array($request->query('filter'), self::FILTERS, true) ? $request->query('filter') : 'all';
        $inFilter = fn (Tenant $tenant): bool => match ($filter) {
            'all' => true,
            'ending_soon', 'grace' => $states[$tenant->id] === $filter,
            default => $tenant->status->value === $filter,
        };
        $digest = DB::connection(config('tenancy.database.central_connection'))->table('platform_digests')->latest('day')->first();

        return Inertia::render('Platform/Companies/Index', [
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
                'revenue' => $request->user('platform')->may('billing') ? $billing->monthlyRevenue(today()) : null,
                'newRequests' => SignupRequest::query()->where('status', SignupRequestStatus::New)->count(),
                'digest' => $digest === null ? null : ['day' => $digest->day, 'summary' => json_decode($digest->summary, true)],
            ],
            'endingSoon' => $lifecycle->endingSoon($companies)->map(function (Tenant $tenant) use ($lifecycle): array {
                $subscription = $lifecycle->subscription($tenant);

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
        ]);
    }

    public function show(Request $request, Tenant $tenant, CompanyLifecycle $lifecycle): Response
    {
        $tenant->load(['domains', 'tenantPlan.plan']);
        $subscription = $lifecycle->subscription($tenant);
        $billing = $request->user('platform')->may('billing');

        return Inertia::render('Platform/Companies/Show', [
            'company' => [
                ...$this->summary($tenant),
                'domains' => $tenant->domains->sortBy('id')->pluck('domain')->values(),
                'installDefaults' => $tenant->usesInstallDefaults(),
                'createdAt' => $tenant->created_at?->toDateString(),
                'startsAt' => $tenant->tenantPlan?->starts_at?->toDateString(),
                'contactPhone' => $tenant->contactPhone(),
                'contactEmail' => $tenant->contactEmail(),
                'suspendedAt' => $tenant->suspendedAt()?->toDateString(),
                'subscription' => $subscription,
                'whatsapp' => $subscription === null ? null : CompanyWhatsApp::reminder($tenant, $subscription),
            ],
            'plans' => Plan::query()->ordered()->get(['id', 'name', 'price', 'currency', 'billing_period'])
                ->map(fn (Plan $plan): array => [...$plan->only(['id', 'name', 'price', 'currency']), 'months' => $plan->billing_period->months()]),
            'statuses' => TenantStatus::options(array_values(array_filter(TenantStatus::cases(), fn (TenantStatus $status): bool => $status !== TenantStatus::Archived))),
            'paymentMethods' => PlatformPaymentMethod::options(),
            'payments' => $billing ? $tenant->payments()->latest('id')->limit(50)->get()->map(fn (TenantPayment $payment): array => [...$payment->summary(), 'canUndo' => $payment->canBeUndone()]) : null,
            // Its audit lines (with addresses) only for the roles that read the audit log.
            'audit' => $request->user('platform')->may('audit')
                ? PlatformAuditLog::query()->with('admin:id,name')->where('tenant_id', $tenant->id)->latest('id')->limit(20)->get()->map(fn (PlatformAuditLog $line): array => AuditLogController::line($line))
                : null,
        ]);
    }

    public function create(Request $request): Response
    {
        $signupRequest = $request->integer('request') ? SignupRequest::query()->find($request->integer('request')) : null;

        $plans = Plan::query()->ordered()->get(['id', 'name']);

        return Inertia::render('Platform/Companies/Create', [
            'plans' => $plans,
            'subdomainBase' => config('tenancy.subdomain_base') ?: null,
            'fromRequest' => $signupRequest?->only(['id', 'company_name', 'contact_name', 'phone', 'plan_id', 'tenant_id']),
            // Everything filled in, so a request becomes a company in one press: a free code made from its name, the plan it asked for (else the first) on the configured trial.
            'defaults' => [
                'code' => $signupRequest === null ? '' : $this->freeCode($signupRequest),
                'planId' => $signupRequest?->plan_id ?? $plans->first()?->id,
                'trialDays' => (int) config('platform.trial_days'),
            ],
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
                'contact_phone' => $data['contact_phone'] ?? null,
                'contact_email' => $data['contact_email'] ?? null,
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
        $loginUrl = "{$scheme}://{$provisioning->domain}/login";
        $phone = $provisioning->contact_phone ?? $provisioning->signupRequest?->phone;

        return Inertia::render('Platform/Companies/Provisioning', [
            'provisioning' => [
                ...$provisioning->only(['id', 'tenant_id', 'name', 'domain', 'error']),
                'status' => $provisioning->status->value,
                'loginUrl' => $loginUrl,
                'credentialsShown' => $provisioning->credentials_shown_at !== null && $credentials === null,
                // The welcome, ready to send on WhatsApp: with the password while it is shown, without it after.
                'whatsapp' => $provisioning->status === ProvisioningStatus::Ready
                    ? CompanyWhatsApp::welcome($provisioning->name, $loginUrl, $provisioning->admin_username, $credentials['password'] ?? null, $phone)
                    : null,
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

    /**
     * How the platform reaches the company: the phone its WhatsApp links
     * open, the email its renewal reminders go to.
     */
    public function updateContact(UpdateCompanyContactRequest $request, Tenant $tenant): RedirectResponse
    {
        $tenant->forceFill(['contact_phone' => $request->validated('contact_phone'), 'contact_email' => $request->validated('contact_email')])->save();
        PlatformAuditLog::record('company.contact', $tenant->id, ['phone' => $tenant->contactPhone(), 'email' => $tenant->contactEmail()]);

        return back()->with('status', 'تم حفظ بيانات التواصل.');
    }

    /**
     * An archived company deleted for good, by the owner, who typed its code;
     * a fresh backup of it is taken first and nothing is deleted without it.
     */
    public function destroy(DeleteCompanyRequest $request, Tenant $tenant, CompanyArchive $archive): RedirectResponse
    {
        try {
            $archive->delete($tenant, $request->user('platform'));
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors(['code' => 'لم تُحذف الشركة: تعذّرت النسخة الاحتياطية أو الحذف. '.$exception->getMessage()]);
        }

        return to_route('platform.companies.index', ['filter' => 'archived'])->with('status', "حُذفت الشركة {$tenant->id} نهائياً، وبقيت نسخها الاحتياطية.");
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
     * A free company code from a request's company name ("كهرباء الشمال" →
     * "khrbaa-alshmal"), numbered when taken; "company-<request>" when the
     * name gives none.
     */
    private function freeCode(SignupRequest $signupRequest): string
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
