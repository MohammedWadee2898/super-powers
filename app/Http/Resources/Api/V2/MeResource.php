<?php

namespace App\Http\Resources\Api\V2;

use App\Enums\ChargeType;
use App\Enums\PaymentMethod;
use App\Enums\PermissionKey;
use App\Models\Bank;
use App\Models\Branch;
use App\Models\CurrencyRate;
use App\Models\User;
use App\Support\Branches\BranchViewContext;
use App\Support\Navigation\ScreenCatalog;
use App\Support\Platform\CompanyLifecycle;
use App\Support\Platform\PlanFeatures;
use App\Support\Reports\DailySeries;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The signed-in user as API v2 sends it (`Me`): who they are, the branch
 * they work in, their permissions, the company's plan, the screens they
 * may open (ScreenCatalog) and what the payment form needs offline. Takes
 * the place of SessionUserResource's `can_*` flags, which stay in v1.
 *
 * @property-read User $resource
 */
class MeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $this->resource;
        $user->loadMissing(['branch', 'userType', 'permissions']);
        $canSwitch = BranchViewContext::available($request);
        $workBranch = $user->workBranch();
        // `logo` stays for the apps already installed; banks have icons by kind now, not images.
        $bank = fn (Bank $bank): array => ['name' => $bank->name, 'kind' => $bank->kind->value, 'logo' => null];
        $banks = Bank::query()->where('is_active', true)->orderBy('id')->get();

        return [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'role' => $user->role->value,
                'role_label' => $user->userType?->name ?? __($user->role->label()),
                'is_super_admin' => $user->isSuperAdmin(),
                'audit_only' => $user->isAuditOnly(),
            ],
            'work_branch' => [
                'current' => $workBranch?->only('id', 'name'),
                'can_switch' => $canSwitch,
                'options' => $canSwitch ? Branch::query()->acrossBranches()->where('is_active', true)->orderBy('name')->get(['id', 'name'])->map->only('id', 'name')->values()->all() : [],
            ],
            'permissions' => array_values(array_map(fn (PermissionKey $key): string => $key->value, array_filter(
                PermissionKey::cases(),
                fn (PermissionKey $key): bool => ! $key->isRetired() && $user->hasPermission($key),
            ))),
            // `limits` is an object in the contract: an empty one must be sent as {} and not as [].
            'plan' => (static fn (array $plan): array => [...$plan, 'limits' => (object) $plan['limits']])(app(PlanFeatures::class)->plan()),
            // The company's subscription to the platform, for its Super Admins (the app's banner); null for others or without an end.
            'subscription' => app(CompanyLifecycle::class)->forUser($user),
            'screens' => app(ScreenCatalog::class)->for($user),
            'payment' => [
                'methods' => array_map(fn (PaymentMethod $method): string => $method->value, $user->allowedPaymentMethods()),
                'transfer_banks' => $banks->where('is_receiver', true)->map($bank)->values()->all(),
                'sender_banks' => $banks->where('is_sender', true)->map($bank)->values()->all(),
                'currencies' => CurrencyRate::options(),
                'charge_types' => self::chargeTypes(ChargeType::formOptions()),
            ],
            'server_time' => now()->toIso8601String(),
            'business_date' => DailySeries::today()->toDateString(),
            'business_timezone' => config('app.business_timezone'),
        ];
    }

    /**
     * The charge types of ChargeType::formOptions() in API v2's snake_case, the usual amount as money.
     *
     * @param  list<array{value: string, label: string, usualAmount: ?float, needsReason: bool}>  $types
     * @return list<array{value: string, label: string, usual_amount: ?string, needs_reason: bool}>
     */
    public static function chargeTypes(array $types): array
    {
        return array_map(fn (array $type): array => [
            'value' => $type['value'], 'label' => $type['label'],
            'usual_amount' => $type['usualAmount'] === null ? null : number_format((float) $type['usualAmount'], 2, '.', ''),
            'needs_reason' => $type['needsReason'],
        ], $types);
    }
}
