<?php

namespace App\Http\Controllers;

use App\Enums\PermissionKey;
use App\Enums\PlanLimit;
use App\Enums\UserRole;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Models\Branch;
use App\Models\Permission;
use App\Models\User;
use App\Models\UserType;
use App\Notifications\ActionCompleted;
use App\Support\Branches\BranchDomainContext;
use App\Support\Branches\BranchFormOptions;
use App\Support\Navigation\DashboardReturn;
use App\Support\Permissions\PermissionPage;
use App\Support\Permissions\PermissionPreset;
use App\Support\Platform\PlanFeatures;
use App\Support\Queries\DataTableFilters;
use App\Support\RecordDeletion;
use App\Support\UserDeviceAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class UserController extends Controller
{
    private const SORTABLE = ['name', 'username', 'role', 'is_active', 'created_at'];

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): InertiaResponse
    {
        $this->authorize('viewAny', User::class);

        $actor = auth()->user();

        // Each row's permissions decide whether a branch manager may change it (isProtectedFromBranchManagement).
        $query = User::query()->visibleTo($actor)->with(['branch', 'userType', 'permissions']);
        DataTableFilters::applyDataTableFilters($query, $request, ['name', 'username'], self::SORTABLE, 'name');
        DataTableFilters::applyDataTableFilterSelects($query, $request, ['user_type_id', 'is_active', 'branch_id']);

        $users = $query->paginate(DataTableFilters::dataTablePerPage($request))
            ->withQueryString()
            ->through(fn (User $user) => [
                ...$this->editableFields($user),
                'roleLabel' => $user->isSuperAdmin() ? __($user->role->label()) : ($user->userType?->name ?? 'موظف'),
                'branchName' => $user->branch?->name,
                'userTypeName' => $user->userType?->name,
                'canUpdate' => $actor->can('update', $user),
                'canDelete' => $actor->can('delete', $user),
            ]);

        return Inertia::render('Users/Index', [
            'users' => $users,
            'canCreate' => $actor->can('create', User::class),
            'userTypeItems' => fn (): ?array => $this->userTypeItems($actor),
            'typePresets' => fn (): array => $this->typePresets(),
            'filters' => DataTableFilters::dataTableState($request, 'name'),
            'filterOptions' => $this->filterOptions($actor),
            ...BranchFormOptions::userBranchOptions(),
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): InertiaResponse
    {
        $this->authorize('create', User::class);

        return Inertia::render('Users/Create', [
            'typePresets' => fn (): array => $this->typePresets(),
            ...BranchFormOptions::userBranchOptions(),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreUserRequest $request, PlanFeatures $plan): RedirectResponse
    {
        $actor = auth()->user();
        $data = $request->validated();
        $companyWide = $actor->isSuperAdmin() && $request->boolean('company_wide');
        unset($data['company_wide'], $data['apply_preset']);
        // A Super Admin works over every branch, with no branch of their own.
        $data['role'] = $companyWide ? UserRole::SuperAdmin : UserRole::Collector;
        $data['branch_id'] = $companyWide ? null : ($actor->isSuperAdmin() ? $data['branch_id'] : $actor->workBranchId());

        $data['password'] = Hash::make($data['password']);

        $user = $plan->withRoomFor(PlanLimit::Users, fn (): User => User::create($data));
        // An employee of a known type (محصل, قارئ…) starts with that type's permissions, as far as the creator may hand them on; only someone who manages permissions gives them, and the form can leave it out.
        if (! $companyWide && $request->boolean('apply_preset', true) && $actor->can('manage', Permission::class)) {
            PermissionPreset::forType($user->userType)?->applyTo($user, $actor);
        }
        $request->user()->notify(new ActionCompleted('user-created', $user->name));

        return DashboardReturn::redirectAfterSave($request, 'users.index', 'user-created');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(User $user): InertiaResponse
    {
        $this->authorize('update', $user);

        return Inertia::render('Users/Edit', [
            'user' => $this->editableFields($user),
            'presetOptions' => fn (): array => auth()->user()->can('manage', Permission::class) && ! $user->isSuperAdmin() ? PermissionPreset::options() : [],
            'typePreset' => fn (): ?string => PermissionPreset::forType($user->userType)?->value,
            // What «استبدال» would take from this employee, per preset: shown before it is confirmed.
            'presetRemovals' => fn (): array => auth()->user()->can('manage', Permission::class) && ! $user->isSuperAdmin()
                ? collect(PermissionPreset::cases())->mapWithKeys(fn (PermissionPreset $preset): array => [$preset->value => Permission::query()->whereIn('id', $preset->removedByReplacing($user, auth()->user()))->pluck('key')->map(fn (string $key): string => __(PermissionKey::tryFrom($key)?->label() ?? $key))->values()->all()])->all()
                : [],
            ...BranchFormOptions::userBranchOptions(),
        ]);
    }

    /**
     * Gives the employee a built-in permission set (the one their type stands
     * for, or the one chosen). It adds to what they hold; `mode=replace` also
     * takes back what the set lacks (never managing permissions or audit
     * access). Editable afterwards in Settings → Permissions.
     */
    public function applyPreset(Request $request, User $user): RedirectResponse
    {
        $this->authorize('manage', Permission::class);
        $this->authorize('update', $user);

        $actor = $request->user();
        $chosen = $request->input('preset');
        // A named preset must exist; with none named, the one the user's type stands for.
        $preset = $chosen === null || $chosen === '' ? PermissionPreset::forType($user->userType) : PermissionPreset::tryFrom((string) $chosen);

        abort_if($preset === null, 422, 'اختر مجموعة صلاحيات.');
        abort_unless(PermissionPage::manageableUsers($actor)->whereKey($user->id)->exists(), 403);

        $preset->applyTo($user, $actor, replace: $request->input('mode') === 'replace');
        $actor->notify(new ActionCompleted('permissions-updated', $user->name));

        return redirect()->back(fallback: route('users.edit', $user))->with('status', 'permissions-updated');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $data = $request->validated();
        $resetDevices = (bool) ($data['reset_devices'] ?? false);
        unset($data['company_wide'], $data['reset_devices']);

        if ($request->user()->isSuperAdmin() && $request->companyWide() !== $user->isSuperAdmin()) {
            // Made a Super Admin over every branch, or sent to one branch as an employee.
            $data['role'] = $request->companyWide() ? UserRole::SuperAdmin : UserRole::Collector;
        }
        if ($request->user()->isSuperAdmin() && $request->companyWide()) {
            $data['branch_id'] = null;
        }

        if (! empty($data['password'])) {
            $data['password'] = Hash::make($data['password']);
        } else {
            unset($data['password']);
        }

        DB::transaction(function () use ($user, $data, $resetDevices): void {
            $user->update($data);
            if ($resetDevices || array_key_exists('password', $data) || (array_key_exists('is_active', $data) && ! $data['is_active'])) {
                app(UserDeviceAccess::class)->revokeAll($user);
            }
        });
        $request->user()->notify(new ActionCompleted('user-updated', $user->name));

        return redirect()->route('users.index')->with('status', 'user-updated');
    }

    /**
     * Delete the user account, once nothing uses it any more.
     */
    public function destroy(Request $request, User $user): RedirectResponse
    {
        return RecordDeletion::deleteRecord($request, $user, 'user-deleted', $user->name, fn () => $user->deleteAccount());
    }

    /**
     * A user's editable fields — used both for the dedicated edit page and
     * for the edit modal's initial form data on the index page.
     *
     * @return array<string, mixed>
     */
    private function editableFields(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'username' => $user->username,
            'max_devices' => $user->max_devices,
            'user_type_id' => $user->user_type_id,
            'role' => $user->role->value,
            'branch_id' => $user->branch_id,
            'is_active' => $user->is_active,
            'canUpdatePassword' => auth()->user()->can('updatePassword', $user),
            'isSuperAdmin' => $user->isSuperAdmin(),
        ];
    }

    /**
     * The preset each user type's name stands for, shown on the new-user form
     * (only to whoever may give permissions).
     *
     * @return array<int, array{value: string, label: string, permissions: int}>
     */
    private function typePresets(): array
    {
        if (! auth()->user()->can('manage', Permission::class)) {
            return [];
        }

        return UserType::query()->get()->mapWithKeys(fn (UserType $type): array => [$type->id => PermissionPreset::forType($type)])->filter()
            ->map(fn (PermissionPreset $preset): array => ['value' => $preset->value, 'label' => $preset->label(), 'permissions' => count($preset->permissions())])->all();
    }

    /** @return list<array{id: int, name: string, count: int, canUpdate: bool, canDelete: bool}>|null */
    private function userTypeItems(User $actor): ?array
    {
        if (! $actor->can('viewAny', UserType::class)) {
            return null;
        }

        $canEditSharedTypes = BranchDomainContext::id() === null;

        return UserType::query()
            ->withCount(['users as visible_users_count' => fn (Builder $users): Builder => $users->visibleTo($actor)])
            ->withExists('users')->orderBy('name')->get()
            ->map(fn (UserType $type): array => [
                'id' => $type->id, 'name' => $type->name, 'count' => (int) $type->visible_users_count,
                'canUpdate' => $canEditSharedTypes && $actor->can('update', $type),
                'canDelete' => $canEditSharedTypes && ! $type->users_exists && $actor->can('delete', $type),
            ])->all();
    }

    /**
     * The Filter menu's dropdown groups for the index page. The branch
     * filter only makes sense for a Super Admin — everyone else's list is
     * already scoped to their own single branch.
     *
     * @return array<int, array{key: string, label: string, options: array<int, array{value: string, label: string}>}>
     */
    private function filterOptions(User $actor): array
    {
        $groups = [
            DataTableFilters::filterGroup('user_type_id', 'نوع المستخدم', UserType::query()->orderBy('name')->get()->map(fn (UserType $type): array => ['value' => (string) $type->id, 'label' => $type->name])->all()),
            DataTableFilters::activeStatusFilterGroup(),
        ];

        if ($actor->isSuperAdmin()) {
            $groups[] = DataTableFilters::branchFilterGroup();
        }

        return $groups;
    }
}
