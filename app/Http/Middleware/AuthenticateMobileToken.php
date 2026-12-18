<?php

namespace App\Http\Middleware;

use App\Models\MobileAccessToken;
use App\Support\UserDeviceAccess;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateMobileToken
{
    /** The routes a device over the device limit may still call: signing out. */
    protected const SIGN_OUT_ROUTES = ['mobile.logout', 'mobile.v1.logout'];

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $plainTextToken = $this->plainTextToken($request);
        $token = MobileAccessToken::findByPlainText($plainTextToken);

        if (! $token && UserDeviceAccess::pullAppEndedNote($plainTextToken)) {
            // Signed out to make room for a sign-in on another device: say so, not just "unauthenticated".
            return $this->deviceLimit();
        }

        if (! $token || $token->expires_at->isPast() || ! $token->user?->is_active) {
            return $this->unauthenticated();
        }

        if ($token->user->isAuditOnly()) {
            return $this->auditOnly();
        }

        if (! $request->routeIs(...static::SIGN_OUT_ROUTES) && ! app(UserDeviceAccess::class)->allowed($token->user, 'mobile:'.$token->id)) {
            $token->delete();

            return $this->deviceLimit();
        }

        Auth::setUser($token->user);
        $request->attributes->set('mobile_access_token', $token);
        $request->setUserResolver(fn () => $token->user);

        $token->forceFill(['last_used_at' => now()])->saveQuietly();

        $this->authenticated($request, $token);

        return $next($request);
    }

    /** The token the request carries: v1 reads only the bearer header. */
    protected function plainTextToken(Request $request): ?string
    {
        return $request->bearerToken();
    }

    protected function unauthenticated(): Response
    {
        return response()->json(['message' => 'Unauthenticated.'], 401);
    }

    protected function auditOnly(): Response
    {
        abort(403);
    }

    protected function deviceLimit(): Response
    {
        return response()->json(['message' => __(UserDeviceAccess::LIMIT_MESSAGE)], 401);
    }

    /**
     * Anything a version of the API keeps on the token for the request.
     */
    protected function authenticated(Request $request, MobileAccessToken $token): void {}
}
