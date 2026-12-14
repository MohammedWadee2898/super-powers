<?php

namespace App\Http\Middleware;

use App\Enums\PlatformRole;
use App\Enums\SignupRequestStatus;
use App\Models\PlatformAdmin;
use App\Models\SignupRequest;
use App\Support\Operations\HealthCheck;
use App\Support\Platform\PlatformIdentity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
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
            // What needs the owner's attention in the platform's running (a stopped scheduler, a failed backup, failed jobs).
            // Checked at most once a minute, not on every page the owner opens.
            'systemAlerts' => fn (): array => $admin instanceof PlatformAdmin && $admin->role === PlatformRole::Owner
                ? Cache::remember('platform:system-alerts', 60, fn (): array => collect(app(HealthCheck::class)->run())->reject(fn (array $check): bool => $check['status'] === 'ok')->map(fn (array $check): array => ['tone' => $check['status'] === 'fail' ? 'danger' : 'warn', 'message' => $check['message']])->values()->all())
                : [],
            // The landing requests waiting for an answer, shown beside the inbox's link.
            'newRequests' => fn (): int => $admin instanceof PlatformAdmin && $admin->may('requests') ? SignupRequest::query()->where('status', SignupRequestStatus::New)->count() : 0,
        ];
    }
}
