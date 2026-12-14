<?php

namespace App\Http\Middleware;

use App\Models\PlatformAdmin;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets through only the platform accounts whose role works in the area
 * (App\Enums\PlatformRole::may()).
 */
class EnsurePlatformArea
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string $area): Response
    {
        $admin = $request->user('platform');
        abort_unless($admin instanceof PlatformAdmin && $admin->may($area), 403);

        return $next($request);
    }
}
