<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreMobileSessionRequest;
use App\Http\Resources\Mobile\SessionUserResource;
use App\Models\User;
use App\Support\SignInThrottle;
use App\Support\UserDeviceAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class MobileSessionController extends Controller
{
    public function store(StoreMobileSessionRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $wait = SignInThrottle::attempt($validated['username'], $request->ip());

        if ($wait !== null) {
            return response()->json(['message' => trans('auth.throttle', [
                'seconds' => $wait,
                'minutes' => ceil($wait / 60),
            ])], 429);
        }

        $user = User::query()->where('username', $validated['username'])->first();

        if (! $user || ! $user->is_active || ! Hash::check($validated['password'], $user->password)) {
            return response()->json(['message' => trans('auth.failed')], 422);
        }

        SignInThrottle::succeeded($validated['username'], $request->ip());

        abort_if($user->isAuditOnly(), 403);
        // A temporary password (the platform's, for a new company's first Super Admin) is changed on the website first.
        abort_if($user->must_change_password, 403, __('Change your temporary password on the website first, then sign in to the app.'));

        return response()->json([
            'user' => new SessionUserResource($user),
            'token' => app(UserDeviceAccess::class)->issueMobile($user, $request->bearerToken(), $request->boolean('remember')),
        ]);
    }

    public function show(Request $request): JsonResponse
    {
        return response()->json(['user' => new SessionUserResource($request->user())]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $request->attributes->get('mobile_access_token')->delete();

        return response()->json(['message' => 'Logged out.']);
    }
}
