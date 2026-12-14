<?php

namespace App\Http\Middleware;

use App\Models\Branch;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveBranchDomain
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('powercollect.branch_domains_enabled') || $request->is('up') || ! tenancy()->initialized) {
            return $next($request);
        }

        // The company was found by this address (IdentifyTenant): it is one of its branches' or the company's own.
        $branch = Branch::query()->where('domain', strtolower($request->getHost()))->first();

        if ($branch) {
            $request->attributes->set('unavailable_branch_domain', true);
            abort_unless($branch->domain_enabled && $branch->is_active, 404);
            abort_if($request->is('api/*'), 404);
            $request->attributes->set('unavailable_branch_domain', false);
            $request->attributes->set('domain_branch', $branch);
        }

        $cookieDomain = config('session.domain');
        config(['session.domain' => null]);

        try {
            return $next($request);
        } finally {
            config(['session.domain' => $cookieDomain]);
        }
    }
}
