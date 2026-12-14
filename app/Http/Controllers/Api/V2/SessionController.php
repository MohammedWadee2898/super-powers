<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V2\LoginRequest;
use App\Http\Resources\Api\V2\MeResource;
use App\Models\MobileAccessToken;
use App\Models\User;
use App\Support\Api\ApiError;
use App\Support\UserDeviceAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class SessionController extends Controller
{
    /** Failed sign-ins allowed per username from one address, as v1 and the website allow. */
    public const ATTEMPTS_PER_USERNAME = 5;

    /** Failed sign-ins allowed from one address across all usernames, so one password cannot be tried on many accounts (GAPS S2). */
    public const ATTEMPTS_PER_ADDRESS = 30;

    /**
     * Sign in and get this device's token: the field app's v1 sign-in
     * (UserDeviceAccess::issueMobile: an allowed token sent back is
     * extended, else room is made within the account's device limit), with
     * the device's details kept on the token.
     */
    public function store(LoginRequest $request): JsonResponse
    {
        $validated = $request->validated();
        // The v1 key, so the two versions share one count per username.
        $usernameKey = Str::transliterate(Str::lower($validated['username']).'|'.$request->ip());
        $addressKey = 'v2-login-address|'.$request->ip();

        foreach ([$usernameKey => self::ATTEMPTS_PER_USERNAME, $addressKey => self::ATTEMPTS_PER_ADDRESS] as $key => $attempts) {
            if (RateLimiter::tooManyAttempts($key, $attempts)) {
                throw ApiError::rateLimited(RateLimiter::availableIn($key));
            }
        }

        $user = User::query()->where('username', $validated['username'])->first();
        if (! $user || ! $user->is_active || ! Hash::check($validated['password'], $user->password)) {
            RateLimiter::hit($usernameKey);
            RateLimiter::hit($addressKey);

            throw new ApiError(422, 'invalid_credentials', trans('auth.failed'), ['errors' => ['username' => [trans('auth.failed')]]]);
        }

        RateLimiter::clear($usernameKey);

        if ($user->isAuditOnly()) {
            throw new ApiError(403, 'audit_only', __('Audit-only accounts work on the website, not in the app.'));
        }

        $plainTextToken = app(UserDeviceAccess::class)->issueMobile($user, $request->bearerToken(), $request->boolean('remember'));
        $token = MobileAccessToken::findByPlainText($plainTextToken);
        $build = (string) $request->header('X-App-Build', '');
        $token->update([
            'device_id' => Str::limit((string) $request->header('X-Device-Id'), 100, '') ?: $token->device_id,
            'device_name' => $validated['device_name'] ?? $token->device_name,
            'platform' => in_array($request->header('X-App-Platform'), ['android', 'ios'], true) ? $request->header('X-App-Platform') : $token->platform,
            'app_build' => ctype_digit($build) && strlen($build) <= 9 ? (int) $build : $token->app_build,
        ]);

        // `me` describes the user just signed in.
        Auth::setUser($user);

        return response()->json([
            'token' => $plainTextToken,
            'expires_at' => $token->expires_at->toIso8601String(),
            'me' => new MeResource($user),
        ]);
    }

    public function destroy(Request $request): Response
    {
        $request->attributes->get('mobile_access_token')->delete();

        return response()->noContent();
    }
}
