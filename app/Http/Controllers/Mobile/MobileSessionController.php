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
            SignInThrottle::failed($validated['username'], $request->ip());

            return response()->json(['message' => trans('auth.failed')], 422);
        }

        SignInThrottle::succeeded($validated['username'], $request->ip());

        $refusal = $user->appSignInRefusal();
        abort_if($refusal !== null, 403, $refusal['message'] ?? '');

        $devices = app(UserDeviceAccess::class);
        $token = $devices->issueMobile($user, $request->bearerToken(), $request->boolean('remember'));

        return response()->json([
            'user' => new SessionUserResource($user),
            'token' => $token,
            'signed_out_devices' => $devices->signedOutDevices(),
            'notice' => UserDeviceAccess::signedOutNotice($devices->signedOutDevices()),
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
