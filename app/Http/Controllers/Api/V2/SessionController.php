<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V2\ChangeTemporaryPasswordRequest;
use App\Http\Requests\Api\V2\LoginRequest;
use App\Http\Resources\Api\V2\MeResource;
use App\Models\MobileAccessToken;
use App\Models\User;
use App\Notifications\ActionCompleted;
use App\Support\Api\ApiError;
use App\Support\Api\PasswordChangeTicket;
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
            SignInThrottle::failed($validated['username'], $request->ip());

            throw new ApiError(422, 'invalid_credentials', trans('auth.failed'), ['errors' => ['username' => [trans('auth.failed')]]]);
        }

        SignInThrottle::succeeded($validated['username'], $request->ip());

        $refusal = $user->appSignInRefusal();
        // A temporary password is replaced in the app: a ticket for POST /password, never a session.
        if ($refusal !== null && $refusal['code'] === 'password_change_required') {
            throw new ApiError(403, $refusal['code'], __('Choose a new password in place of the temporary one.'), PasswordChangeTicket::issue($user));
        }
        if ($refusal !== null) {
            throw new ApiError(403, $refusal['code'], $refusal['message']);
        }

        return $this->startSession($request, $user, $validated);
    }

    /**
     * A temporary password replaced from the app (the sign-in's change
     * ticket, the temporary password, the new one under the website's
     * rules), then signed in as POST /auth/login would. The ticket is good
     * once, for a few minutes, in its company only (PasswordChangeTicket).
     */
    public function changePassword(ChangeTemporaryPasswordRequest $request): JsonResponse
    {
        $validated = $request->validated();
        if (WebAppSession::wanted($request) && ! WebAppSession::fromOwnPage($request)) {
            throw new ApiError(403, 'forbidden', __('This request did not come from the app.'));
        }

        $user = PasswordChangeTicket::user($validated['change_ticket']);
        if ($user === null) {
            throw new ApiError(401, 'unauthenticated', __('The time to change the password ran out. Sign in again.'));
        }

        // The temporary password is checked under the sign-in's own limits.
        $wait = SignInThrottle::attempt($user->username, $request->ip());
        if ($wait !== null) {
            throw ApiError::rateLimited($wait);
        }
        if (! Hash::check($validated['current_password'], $user->password)) {
            SignInThrottle::failed($user->username, $request->ip());

            throw new ApiError(422, 'validation_failed', __('validation.current_password'), ['errors' => ['current_password' => [__('validation.current_password')]]]);
        }
        SignInThrottle::succeeded($user->username, $request->ip());

        $user->forceFill(['password' => Hash::make($validated['password']), 'must_change_password' => false])->save();
        $user->notify(new ActionCompleted('password-updated'));

        return $this->startSession($request, $user, $validated);
    }

    /**
     * This device's session for a user just signed in: the token in the body
     * for the APK, in an HttpOnly cookie for the web app, with `me`.
     *
     * @param  array<string, mixed>  $validated
     */
    private function startSession(Request $request, User $user, array $validated): JsonResponse
    {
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
            // Another device was signed out to make room (the user's limit is shared by the website and the app).
            'signed_out_devices' => app(UserDeviceAccess::class)->signedOutDevices(),
            'notice' => UserDeviceAccess::signedOutNotice(app(UserDeviceAccess::class)->signedOutDevices()),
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
