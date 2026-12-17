<?php

namespace App\Support\Closing;

use App\Enums\PermissionKey;
use App\Enums\UserRole;
use App\Models\ClosingSetting;
use App\Models\User;
use App\Support\Platform\PlanFeatures;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class BranchClosingAccess
{
    public static function view(User $user): bool
    {
        return $user->is_active && ($user->isSuperAdmin() || self::audit($user) || ($user->workBranchId() && ($user->hasPermission(PermissionKey::ManageBranchClosings) || $user->hasPermission(PermissionKey::CloseCashBoxes) || in_array($user->id, ClosingSetting::forBranch($user->workBranchId())->receivers ?? [], true) || in_array($user->id, ClosingSetting::forBranch($user->workBranchId())->approvers ?? [], true))));
    }

    public static function manage(User $user, int $branchId): bool
    {
        return $user->is_active && ($user->isSuperAdmin() || ($user->hasPermission(PermissionKey::ManageBranchClosings) && $user->workBranchId() === $branchId));
    }

    /**
     * The active users who manage the branch's closings by their own
     * account: the Super Admins and the branch's own staff holding "Manage
     * Branch Closings". Unlike `manage()`, it never asks `workBranchId()`,
     * which answers for the request's actor, not for these users.
     *
     * @return Collection<int, User>
     */
    public static function managers(int $branchId): Collection
    {
        $branchStaffMayManage = app(PlanFeatures::class)->allowsPermission(PermissionKey::ManageBranchClosings);

        return User::query()->where('is_active', true)
            ->where(fn (Builder $query) => $query->where('role', UserRole::SuperAdmin)
                ->when($branchStaffMayManage, fn (Builder $query) => $query->orWhere(fn (Builder $inBranch) => $inBranch
                    ->where('branch_id', $branchId)
                    ->whereHas('permissions', fn (Builder $permission) => $permission->where('key', PermissionKey::ManageBranchClosings->value)))))
            ->get();
    }

    /**
     * Whether the user may close, count and receive the branch's boxes: the
     * branch admin and approvers, anyone given the "Close Cash Boxes"
     * permission, and the receivers named in the closing settings.
     */
    public static function receive(User $user, int $branchId): bool
    {
        return self::approve($user, $branchId) || ($user->is_active && $user->workBranchId() === $branchId
            && ($user->hasPermission(PermissionKey::CloseCashBoxes) || in_array($user->id, ClosingSetting::forBranch($branchId)->receivers ?? [], true)));
    }

    public static function audit(User $user): bool
    {
        return $user->is_active && ($user->hasFinancialAuditAccess() || ($user->hasPermission(PermissionKey::ViewAllClosings)));
    }

    public static function closedOnly(User $user, int $branchId): bool
    {
        return self::audit($user) && ! self::receive($user, $branchId);
    }

    public static function approve(User $user, int $branchId): bool
    {
        return self::manage($user, $branchId) || ($user->is_active && $user->workBranchId() === $branchId && in_array($user->id, ClosingSetting::forBranch($branchId)->approvers ?? [], true));
    }
}
