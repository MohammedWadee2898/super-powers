<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A user signed in with a password someone else made (the company's first
 * Super Admin, whose password the platform sent) works nowhere before
 * changing it: every page leads to the profile's password form, which, with
 * signing out, is all that stays open.
 */
class EnsurePasswordChanged
{
    /** What stays open: the profile and its password form, the session check, and signing out. */
    private const OPEN = ['profile.edit', 'password.update', 'logout', 'auth.session'];

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->must_change_password === true && ! $request->routeIs(self::OPEN)) {
            return redirect()->route('profile.edit')->with('status', 'password-change-required');
        }

        return $next($request);
    }
}
