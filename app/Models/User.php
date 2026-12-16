<?php

namespace App\Models;

use App\Enums\AuditAction;
use App\Enums\PaymentMethod;
use App\Enums\PermissionKey;
use App\Enums\UserRole;
use App\Models\Concerns\BelongsToBranch;
use App\Support\Branches\BranchDomainContext;
use App\Support\Branches\BranchViewContext;
use App\Support\DeletionBlocker;
use App\Support\Platform\PlanFeatures;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

#[Fillable(['name', 'username', 'password', 'role', 'branch_id', 'is_active', 'user_type_id', 'max_devices'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use BelongsToBranch, HasFactory, Notifiable;

    /** Why the last active Super Admin cannot be deactivated, demoted or deleted. */
    public const LAST_SUPER_ADMIN_MESSAGE = 'The last active system administrator cannot be deactivated, change role or be deleted; add another system administrator first.';

    /** Keep administrator lockout protections independent of employee job titles. */
    protected static function booted(): void
    {
        static::saved(fn (User $user) => $user->savePendingAuditSettings());

        // However it is reached, the company must keep one active Super Admin, or nobody can get back in to fix anything.
        static::updating(function (User $user): void {
            $losesTheRole = $user->isDirty('role') && $user->role !== UserRole::SuperAdmin;
            $losesAccess = $user->isDirty('is_active') && ! $user->is_active;

            if (($losesTheRole || $losesAccess) && $user->isOnlyActiveSuperAdmin()) {
                throw ValidationException::withMessages(['is_active' => __(self::LAST_SUPER_ADMIN_MESSAGE)]);
            }
        });

        static::deleting(function (User $user): void {
            if ($user->isOnlyActiveSuperAdmin()) {
                throw ValidationException::withMessages(['delete' => __(self::LAST_SUPER_ADMIN_MESSAGE)]);
            }
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'role' => UserRole::class,
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'max_devices' => 'integer',
        ];
    }

    public function userType(): BelongsTo
    {
        return $this->belongsTo(UserType::class);
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class)->withPivot('grantable', 'granted_by');
    }

    /**
     * Whether the user may hand this permission on to their branch's
     * staff: the Super Admin always; anyone else only a delegable
     * permission they hold with the right to grant it.
     */
    public function canGrantPermission(PermissionKey $key): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        return $key->isDelegable() && $this->loadMissing('permissions')->permissions
            ->contains(fn (Permission $permission): bool => $permission->key === $key->value && $permission->pivot->grantable);
    }

    /**
     * Takes these permissions back from everyone this user handed them
     * to, once the user no longer holds them.
     *
     * @param  array<int, int>  $permissionIds
     */
    public function withdrawGrantsOf(array $permissionIds): void
    {
        if ($permissionIds === []) {
            return;
        }

        DB::table('permission_user')
            ->where('granted_by', $this->id)
            ->whereIn('permission_id', $permissionIds)
            ->delete();
    }

    public function registeredSubscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class, 'registered_by');
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === UserRole::SuperAdmin;
    }

    /**
     * Whether, as stored, this is the only Super Admin who is active: the
     * one account the company cannot lose.
     */
    public function isOnlyActiveSuperAdmin(): bool
    {
        return $this->getOriginal('role') === UserRole::SuperAdmin
            && (bool) $this->getOriginal('is_active')
            && ! self::query()
                ->where('role', UserRole::SuperAdmin->value)
                ->where('is_active', true)
                ->whereKeyNot($this->getKey())
                ->exists();
    }

    /** Administrative membership stays unchanged when viewing another branch. */
    public function workBranchId(): ?int
    {
        return BranchDomainContext::id() ?? BranchViewContext::id() ?? $this->branch_id;
    }

    public function workBranch(): ?Branch
    {
        return BranchDomainContext::branch() ?? BranchViewContext::branch() ?? $this->branch;
    }

    public function canEnterBranch(Branch $branch): bool
    {
        return $this->is_active && ($this->isSuperAdmin() || $this->branch_id === $branch->id
            || ($this->hasFinancialAuditAccess() && $this->auditIncludesBranch($branch->id)));
    }

    /**
     * Whether the user may sign in on the central site while branch links
     * are on: the Super Admin, the financial auditors (who work across
     * branches) and whoever manages the branches themselves, which is done
     * only there. Everyone else signs in from their branch's link.
     */
    public function canUseCentralSite(): bool
    {
        return $this->is_active && ($this->isSuperAdmin() || $this->hasFinancialAuditAccess()
            || $this->hasAnyPermission(PermissionKey::CreateBranches, PermissionKey::UpdateBranches, PermissionKey::DeleteBranches, PermissionKey::ManageBranchDomains));
    }

    /** Whoever holds a company-wide permission (only the Super Admin grants those) is managed by the Super Admin. */
    public function isProtectedFromBranchManagement(): bool
    {
        return $this->isSuperAdmin() || $this->loadMissing('permissions')->permissions
            ->contains(fn (Permission $permission): bool => PermissionKey::tryFrom($permission->key)?->isCompanyWide() ?? false);
    }

    /** Read subscriber accounts across branches without granting branch administration. */
    public function canViewAllSubscriberAccounts(): bool
    {
        return $this->canAuditAction(AuditAction::ViewAccounts);
    }

    public function hasFinancialAuditAccess(): bool
    {
        return $this->is_active && $this->hasPermission(PermissionKey::AuditClosings);
    }

    /** Whether financial audit is the account's only assigned work. */
    /**
     * Why the user may not sign in to the app (API v1 and v2), or null: an
     * audit-only account, and a temporary password (a new company's first
     * Super Admin's, the platform's), work on the website only.
     *
     * @return array{code: string, message: string}|null
     */
    public function appSignInRefusal(): ?array
    {
        return match (true) {
            $this->isAuditOnly() => ['code' => 'audit_only', 'message' => __('Audit-only accounts work on the website, not in the app.')],
            $this->must_change_password === true => ['code' => 'password_change_required', 'message' => __('Change your temporary password on the website first, then sign in to the app.')],
            default => null,
        };
    }

    public function isAuditOnly(): bool
    {
        return ! $this->isSuperAdmin() && $this->hasFinancialAuditAccess()
            && $this->loadMissing('permissions')->permissions->every(
                fn (Permission $permission): bool => in_array($permission->key, [PermissionKey::AuditClosings->value, PermissionKey::ViewAllClosings->value], true),
            );
    }

    /**
     * Audit settings waiting to be saved with the user: set through the
     * audit_settings attribute, written to user_audit_scopes and
     * user_audit_branches once the user is saved. False when none are waiting.
     *
     * @var array{scope: string, branch_ids: list<int>, actions: list<string>}|false|null
     */
    private array|false|null $pendingAuditSettings = false;

    public function auditScope(): HasOne
    {
        return $this->hasOne(UserAuditScope::class);
    }

    /** The branches a financial auditor limited to selected branches may audit. */
    public function auditBranches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class, 'user_audit_branches')->orderBy('user_audit_branches.id');
    }

    /**
     * The saved audit settings, or null when none were set (everything is audited).
     *
     * @return array{scope: string, branch_ids: list<int>, actions: list<string>}|null
     */
    public function getAuditSettingsAttribute(): ?array
    {
        if ($this->pendingAuditSettings !== false) {
            return $this->pendingAuditSettings;
        }

        $scope = $this->loadMissing('auditScope')->auditScope;

        return $scope === null ? null : [
            'scope' => $scope->scope,
            'branch_ids' => $this->loadMissing('auditBranches')->auditBranches->modelKeys(),
            'actions' => $scope->actions,
        ];
    }

    /** @param  array{scope: string, branch_ids: list<int>, actions: list<string>}|null  $settings */
    public function setAuditSettingsAttribute(?array $settings): void
    {
        $this->pendingAuditSettings = $settings;
    }

    /** Write the audit settings set on the user, once the user has been saved. */
    private function savePendingAuditSettings(): void
    {
        if ($this->pendingAuditSettings === false) {
            return;
        }

        $settings = $this->pendingAuditSettings;
        $this->pendingAuditSettings = false;

        if ($settings === null) {
            $this->auditScope()->delete();
            $this->auditBranches()->detach();
        } else {
            $this->auditScope()->updateOrCreate([], ['scope' => $settings['scope'], 'actions' => array_values($settings['actions'])]);
            $this->auditBranches()->detach();
            $this->auditBranches()->attach(array_values(array_unique($settings['branch_ids'])));
        }

        $this->unsetRelation('auditScope')->unsetRelation('auditBranches');
    }

    /** @return array{scope: string, branch_ids: list<int>, actions: list<string>} */
    public function auditSettings(): array
    {
        return $this->audit_settings ?? [
            'scope' => 'all', 'branch_ids' => [],
            'actions' => array_column(AuditAction::cases(), 'value'),
        ];
    }

    public function canAuditAction(AuditAction $action): bool
    {
        return $this->isSuperAdmin() || ($this->hasFinancialAuditAccess()
            && in_array($action->value, $this->auditSettings()['actions'], true));
    }

    public function auditIncludesBranch(?int $branchId): bool
    {
        return $this->isSuperAdmin() || ($this->hasFinancialAuditAccess() && ($this->auditSettings()['scope'] === 'all'
            || in_array($branchId, $this->auditSettings()['branch_ids'], true)));
    }

    public function scopeAuditBranches(Builder $query, string $column = 'branch_id'): Builder
    {
        if (! $this->isSuperAdmin() && $this->hasFinancialAuditAccess() && $this->auditSettings()['scope'] === 'selected') {
            $query->whereIn($column, $this->auditSettings()['branch_ids']);
        }

        return $query;
    }

    /**
     * The area (منطقة) the user's branch sits in — the only area where
     * anyone but a Super Admin may add or edit sub-areas. Null when the
     * user has no branch or the branch has no area set.
     */
    public function branchAreaId(): ?int
    {
        return $this->workBranch()?->area_id;
    }

    /**
     * Super Admins implicitly hold every permission; everyone else needs an
     * explicit grant recorded in the permission_user pivot. The grants are
     * read once and reused, since one page checks many permissions. Before
     * either, the company's plan must have the permission's feature.
     */
    public function hasPermission(PermissionKey $key): bool
    {
        if (! app(PlanFeatures::class)->allowsPermission($key)) {
            return false;
        }

        if ($this->isSuperAdmin()) {
            return true;
        }

        return $this->loadMissing('permissions')->permissions->contains('key', $key->value);
    }

    /**
     * Whether the user holds at least one of the given permissions.
     */
    public function hasAnyPermission(PermissionKey ...$keys): bool
    {
        foreach ($keys as $key) {
            if ($this->hasPermission($key)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The ways the user may take a payment: those offered now whose own
     * permission they hold (cash, or a bank transfer).
     *
     * @return array<int, PaymentMethod>
     */
    public function allowedPaymentMethods(): array
    {
        return array_values(array_filter(
            PaymentMethod::offered(),
            fn (PaymentMethod $method): bool => $this->hasPermission($method->permission()),
        ));
    }

    /**
     * Why the user can't be deleted yet — everything that carries their
     * name, so that who did what is never lost or erased — or null when
     * they can: an account added by mistake. Stopping the account is the
     * way to retire someone who has worked.
     */
    public function deletionBlocker(): ?string
    {
        $named = fn (string $model, string ...$columns): int => $model::query()
            ->where(function ($query) use ($columns): void {
                foreach ($columns as $column) {
                    $query->orWhere($column, $this->id);
                }
            })
            ->count();

        return DeletionBlocker::describe('user', [
            'registered_subscriptions' => $this->registeredSubscriptions()->count(),
            'transactions' => $named(SubscriptionTransaction::class, 'recorded_by', 'employee_id', 'cancelled_by'),
            'payment_amendments' => $named(TransactionAmendment::class, 'user_id'),
            'permanent_deletions' => $named(TransactionDeletion::class, 'user_id'),
            'personal_detail_changes' => $named(SubscriberProfileChange::class, 'user_id'),
            'readings' => $named(MeterReading::class, 'recorded_by', 'approved_by'),
            'standing_discounts' => $named(StandingDiscount::class, 'granted_by'),
            'closings' => $named(Closing::class, 'prepared_by', 'reviewed_by'),
            'closing_history' => $named(ClosingEvent::class, 'user_id') + $named(ClosingPayment::class, 'matched_by'),
            'cash_transfers' => $named(CashTransfer::class, 'sent_by', 'recipient_id', 'received_by'),
            'bulk_changes' => $named(SubscriptionBulkChange::class, 'user_id', 'undone_by'),
            'price_changes' => $named(TariffRateChange::class, 'changed_by'),
            'messages' => $named(MessageBatch::class, 'created_by') + $named(SubscriptionMessage::class, 'sent_by'),
            'disconnection_lists' => $named(DisconnectionList::class, 'created_by', 'closed_by')
                + $named(DisconnectionListItem::class, 'added_by', 'removed_by', 'disconnected_by')
                + $named(DisconnectionEvent::class, 'user_id'),
            'reading_distribution' => $named(ReadingCycle::class, 'created_by', 'closed_by')
                + $named(ReadingAssignment::class, 'user_id', 'assigned_by', 'approved_by')
                + $named(ReadingAssignmentEvent::class, 'actor_id', 'from_user_id', 'to_user_id')
                + $named(ReadingSubmission::class, 'user_id', 'reviewed_by')
                + $named(PaperSheet::class, 'created_by', 'last_printed_by'),
        ], instead: true);
    }

    /**
     * Delete the account, its permissions, notifications and sessions (so
     * it is signed out); deletionBlocker() must allow it first.
     */
    public function deleteAccount(): void
    {
        DB::transaction(function (): void {
            $this->notifications()->delete();
            DB::table('sessions')->where('user_id', $this->id)->delete();
            $this->delete();
        });
    }
}
