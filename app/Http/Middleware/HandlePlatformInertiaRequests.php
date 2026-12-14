<?php

namespace App\Http\Middleware;

use App\Enums\SignupRequestStatus;
use App\Models\PlatformAdmin;
use App\Models\SignupRequest;
use App\Support\Platform\PlatformIdentity;
use Illuminate\Http\Request;
use Inertia\Middleware;

/**
 * Inertia on the platform's own domains (the landing page and the panel):
 * the platform's identity and the signed-in platform account, nothing of
 * any company's.
 */
class HandlePlatformInertiaRequests extends Middleware
{
    protected $rootView = 'platform';

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $admin = $request->user('platform');

        return [
            ...parent::share($request),
            'platform' => fn (): array => app(PlatformIdentity::class)->forPage(),
            'status' => fn () => $request->session()->get('status'),
            'admin' => fn (): ?array => $admin instanceof PlatformAdmin ? [
                'name' => $admin->name,
                'email' => $admin->email,
                'roleLabel' => __($admin->role->label()),
                'can' => $admin->role->abilities(),
            ] : null,
            // The landing requests waiting for an answer, shown beside the inbox's link.
            'newRequests' => fn (): int => $admin instanceof PlatformAdmin && $admin->may('requests') ? SignupRequest::query()->where('status', SignupRequestStatus::New)->count() : 0,
        ];
    }
}
