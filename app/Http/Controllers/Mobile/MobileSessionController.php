<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreMobileSessionRequest;
use App\Http\Resources\Mobile\SessionUserResource;
use App\Models\User;
use App\Support\MobileSignInThrottle;
use App\Support\UserDeviceAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class MobileSessionController extends Controller
{
    public function store(StoreMobileSessionRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $wait = MobileSignInThrottle::waitFor($validated['username'], $request->ip());

        if ($wait !== null) {
            return response()->json(['message' => trans('auth.throttle', [
                'seconds' => $wait,
                'minutes' => ceil($wait / 60),
            ])], 429);
        }

        $user = User::query()->where('username', $validated['username'])->first();

        if (! $user || ! $user->is_active || ! Hash::check($validated['password'], $user->password)) {
            MobileSignInThrottle::failed($validated['username'], $request->ip());

            return response()->json(['message' => trans('auth.failed')], 422);
        }

        MobileSignInThrottle::succeeded($validated['username'], $request->ip());

        abort_if($user->isAuditOnly(), 403);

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
