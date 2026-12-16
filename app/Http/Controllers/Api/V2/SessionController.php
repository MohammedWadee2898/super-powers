<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V2\LoginRequest;
use App\Http\Resources\Api\V2\MeResource;
use App\Models\MobileAccessToken;
use App\Models\User;
use App\Support\Api\ApiError;
use App\Support\Api\WebAppSession;
use App\Support\SignInThrottle;
use App\Support\UserDeviceAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class SessionController extends Controller
{
    /**
     * Sign in and get this device's token: the field app's v1 sign-in
     * (UserDeviceAccess::issueMobile: an allowed token sent back is
     * extended, else room is made within the account's device limit), with
     * the device's details kept on the token. The web app (`client: web`) gets
     * it in an HttpOnly cookie instead of the body (WebAppSession), a new one
     * on every sign-in, with the APK's lifetime (12 hours, 30 days remembered).
     */
    public function store(LoginRequest $request): JsonResponse
    {
        $validated = $request->validated();
        // Only this site's own page may ask for the cookie (no signing a visitor in from another site).
        if (WebAppSession::wanted($request) && ! WebAppSession::fromOwnPage($request)) {
            throw new ApiError(403, 'forbidden', __('This request did not come from the app.'));
        }
        // The same counts as v1 and the website.
        $wait = SignInThrottle::attempt($validated['username'], $request->ip());
        if ($wait !== null) {
            throw ApiError::rateLimited($wait);
        }

        $user = User::query()->where('username', $validated['username'])->first();
        if (! $user || ! $user->is_active || ! Hash::check($validated['password'], $user->password)) {
            throw new ApiError(422, 'invalid_credentials', trans('auth.failed'), ['errors' => ['username' => [trans('auth.failed')]]]);
        }

        SignInThrottle::succeeded($validated['username'], $request->ip());

        if ($user->isAuditOnly()) {
            throw new ApiError(403, 'audit_only', __('Audit-only accounts work on the website, not in the app.'));
        }

        // A temporary password (the platform's, for a new company's first Super Admin) is changed on the website first.
        if ($user->must_change_password) {
            throw new ApiError(403, 'password_change_required', __('Change your temporary password on the website first, then sign in to the app.'));
        }

        $web = WebAppSession::wanted($request);
        $existingToken = WebAppSession::token($request);
        // The web app's token is rotated on every sign-in: the one its cookie held is revoked, never extended.
        if ($web && $existingToken !== null) {
            MobileAccessToken::findByPlainText($existingToken)?->delete();
            $existingToken = null;
        }
        $plainTextToken = app(UserDeviceAccess::class)->issueMobile($user, $existingToken, $request->boolean('remember'), $web);
        $token = MobileAccessToken::findByPlainText($plainTextToken);
        $build = (string) $request->header('X-App-Build', '');
        $token->update([
            'device_id' => Str::limit((string) $request->header('X-Device-Id'), 100, '') ?: $token->device_id,
            'device_name' => $validated['device_name'] ?? $token->device_name,
            'platform' => in_array($request->header('X-App-Platform'), ['android', 'ios', 'web'], true) ? $request->header('X-App-Platform') : $token->platform,
            'app_build' => ctype_digit($build) && strlen($build) <= 9 ? (int) $build : $token->app_build,
        ]);

        // `me` describes the user just signed in.
        Auth::setUser($user);

        // The web app never sees its token: it is kept in an HttpOnly cookie (WebAppSession).
        $response = response()->json([
            'token' => $web ? null : $plainTextToken,
            'expires_at' => $token->expires_at->toIso8601String(),
            'me' => new MeResource($user),
        ]);

        return $web ? $response->withCookie(WebAppSession::cookie($plainTextToken, $token->expires_at, $request)) : $response;
    }

    /** Signs out: the token is revoked, and the web app's cookie removed. */
    public function destroy(Request $request): Response
    {
        $request->attributes->get('mobile_access_token')->delete();
        $response = response()->noContent();

        return WebAppSession::cookieToken($request) !== null ? $response->withCookie(WebAppSession::forget($request)) : $response;
    }
}
