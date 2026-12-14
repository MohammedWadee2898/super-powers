<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Support\Api\ApiError;
use App\Support\Api\ApiErrors;
use Closure;
use Illuminate\Http\Request;
use Stancl\Tenancy\Contracts\TenantCouldNotBeIdentifiedException;
use Stancl\Tenancy\Resolvers\DomainTenantResolver;
use Stancl\Tenancy\Tenancy;
use Symfony\Component\HttpFoundation\Response;

/**
 * Finds the company a request is for by the address it came to (a row of
 * the central `domains` table: the company's subdomain, a domain of its own
 * or one of its branches' domains) and enters it, before anything else
 * runs. The central domains and the health checks (/up, /health) stay outside any company;
 * an unknown address is not found, a stopped company's is refused and one
 * being restored from a backup answers 503 for the while.
 */
class IdentifyTenant
{
    public function __construct(private Tenancy $tenancy, private DomainTenantResolver $resolver) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('up', 'health') || in_array($request->getHost(), config('tenancy.central_domains'), true)) {
            return $next($request);
        }

        try {
            /** @var Tenant $tenant */
            $tenant = $this->resolver->resolve($request->getHost());
        } catch (TenantCouldNotBeIdentifiedException) {
            abort(404);
        }

        if (! $tenant->isActive() && ApiErrors::handles($request)) {
            throw new ApiError(423, 'tenant_suspended', 'حساب الشركة موقوف. تواصل مع إدارة المنصة.');
        }
        abort_unless($tenant->isActive(), 403, 'حساب الشركة موقوف. تواصل مع إدارة المنصة.');

        // Being restored from a backup: closed for a few minutes, nothing read or written meanwhile.
        if ($tenant->isRestoring()) {
            $message = 'الشركة قيد الصيانة لدقائق. أعد المحاولة بعد قليل.';
            if (ApiErrors::handles($request)) {
                throw new ApiError(503, 'tenant_maintenance', $message, headers: ['Retry-After' => '120']);
            }
            abort(503, $message, ['Retry-After' => '120']);
        }

        $this->tenancy->initialize($tenant);

        return $next($request);
    }
}
