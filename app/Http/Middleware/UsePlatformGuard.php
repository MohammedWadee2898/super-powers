<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * On the central domains the default guard is the platform's: a company's
 * session or "remember me" cookie (the `web` guard) means nothing there, and
 * resolving it would look for a `users` table the central database lacks.
 */
class UsePlatformGuard
{
    public function handle(Request $request, Closure $next): Response
    {
        Auth::shouldUse('platform');

        return $next($request);
    }
}
