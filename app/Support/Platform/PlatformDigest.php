<?php

namespace App\Support\Platform;

use App\Models\PlatformAuditLog;
use App\Models\SignupRequest;
use App\Models\Tenant;
use App\Support\Operations\Heartbeat;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What the platform's owners read each morning (platform:daily-digest, the
 * panel's overview): requests that came in, companies ending within the first reminder,
 * those suspended or archived that day, failed jobs and the last backup.
 */
class PlatformDigest
{
    public function __construct(private CompanyLifecycle $lifecycle) {}

    /**
     * @return array{new_requests: list<array{id: int, company: string}>, ending: list<array{id: string, name: string, ends_on: string, days_left: int}>, suspended: list<string>, archived: list<string>, failed_jobs: int, backup: array{at: ?string, ok: ?bool}}
     */
    public function summary(CarbonInterface $day): array
    {
        $since = $day->copy()->subDay();
        $companies = Tenant::query()->active()->has('tenantPlan')->with('tenantPlan')->get();
        $backup = Heartbeat::last('backup:run');

        return [
            'new_requests' => SignupRequest::query()->where('created_at', '>=', $since)->orderBy('id')->get(['id', 'company_name'])
                ->map(fn (SignupRequest $request): array => ['id' => $request->id, 'company' => $request->company_name])->all(),
            'ending' => $companies->map(fn (Tenant $tenant): array => ['id' => $tenant->id, 'name' => $tenant->name, ...($this->lifecycle->subscription($tenant) ?? ['days_left' => -1])])
                ->filter(fn (array $company): bool => $company['days_left'] >= 0 && $company['days_left'] <= CompanyLifecycle::endingSoonDays())
                ->sortBy('ends_on')
                ->map(fn (array $company): array => ['id' => $company['id'], 'name' => $company['name'], 'ends_on' => $company['ends_on'], 'days_left' => $company['days_left']])
                ->values()->all(),
            'suspended' => $this->companiesAudited($since, fn (Builder $query) => $query->where('action', 'company.expired')
                ->orWhere(fn (Builder $status) => $status->where('action', 'company.status')->where('details->to', 'suspended'))),
            'archived' => $this->companiesAudited($since, fn (Builder $query) => $query->where('action', 'company.archived')),
            'failed_jobs' => DB::connection(config('tenancy.database.central_connection'))->table('failed_jobs')->where('failed_at', '>=', $since)->count(),
            'backup' => ['at' => $backup === null ? null : date(DATE_ATOM, $backup['at']), 'ok' => $backup['ok'] ?? null],
        ];
    }

    /**
     * The companies the audit lines since then name, for the given actions.
     *
     * @param  Closure(Builder<PlatformAuditLog>): mixed  $actions
     * @return list<string>
     */
    private function companiesAudited(CarbonInterface $since, Closure $actions): array
    {
        return PlatformAuditLog::query()->where('created_at', '>=', $since)->where($actions)->whereNotNull('tenant_id')
            ->distinct()->orderBy('tenant_id')->pluck('tenant_id')->all();
    }
}
