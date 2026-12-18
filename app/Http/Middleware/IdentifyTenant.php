<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Support\Api\ApiError;
use App\Support\Api\ApiErrors;
use App\Support\Platform\SuspendedNotice;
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
    /** API v2 paths that answer even when the company is stopped (openapi.yaml, «تحديد الشركة»). */
    private const OPEN_WHEN_STOPPED = ['api/v2/brand', 'api/v2/app/version', 'api/v2/auth/logout'];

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

        // What the app needs to show the suspension screen (and to sign out) stays open on a stopped company's address.
        $answersWhenStopped = ApiErrors::handles($request) && $request->is(...self::OPEN_WHEN_STOPPED);
        if (! $tenant->isActive() && ! $answersWhenStopped) {
            return $this->suspended($tenant, $request);
        }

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

    /**
     * A closed company's answer, in the shape the caller reads: API v2 a 423
     * with its code, API v1 and other JSON callers a clear message with the
     * same code, and a browser (the website and /app) a plain Arabic page
     * saying why and how to renew. Never touches the company's data.
     */
    private function suspended(Tenant $tenant, Request $request): Response
    {
        $notice = SuspendedNotice::for($tenant);

        if (ApiErrors::handles($request)) {
            throw new ApiError(423, 'tenant_suspended', $notice['message'], ['company' => $notice['company'], 'reason' => $notice['reason'], 'contact' => $notice['contact']]);
        }

        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json(['message' => $notice['message'], 'code' => 'tenant_suspended', 'reason' => $notice['reason'], 'contact' => $notice['contact']], 403);
        }

        return response()->view('tenant-suspended', ['notice' => $notice], 403);
    }
}
