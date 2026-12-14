<?php

namespace App\Http\Controllers;

use App\Enums\PermissionKey;
use App\Http\Requests\ViewDashboardRequest;
use App\Models\Branch;
use App\Models\Governorate;
use App\Models\Subscription;
use App\Models\SubscriptionTransaction;
use App\Models\User;
use App\Support\Branches\BranchFormOptions;
use App\Support\Branches\BranchScope;
use App\Support\Ledger\StatementBuilder;
use App\Support\Reports\DailySeries;
use App\Support\Reports\DashboardOverview;
use App\Support\Subscriptions\SubscriptionForm;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class DashboardController extends Controller
{
    /**
     * The home page: the figures of the branches the user looks after —
     * their own branch, or for the Super Admin the whole company, narrowed
     * by governorate or branch — over the last 7, 30 or 90 days. Each part
     * appears only for someone who may open the page it summarizes, so the
     * dashboard differs per user without any role name hardcoded here.
     */
    public function index(ViewDashboardRequest $request): InertiaResponse
    {
        $actor = $request->user();
        $validated = $request->validated();
        $days = (int) ($validated['days'] ?? 30);
        ['company' => $company, 'allBranches' => $allBranches, 'branches' => $branches, 'governorate' => $governorateId, 'branch' => $branchId, 'label' => $label]
            = DashboardOverview::scope($actor, $validated['governorate'] ?? null, $validated['branch'] ?? null);
        $overview = new DashboardOverview($actor, $branches, $days);

        $sections = fn (): array => once(fn (): array => array_filter([
            'collections' => $overview->collections(),
            'subscriptions' => $overview->subscriptions(),
            'meterBoxes' => $overview->meterBoxes(),
            'readings' => $overview->readings(),
            'disconnections' => $overview->disconnections(),
            'boxes' => $overview->boxes(),
        ], fn (?array $section): bool => $section !== null));

        $hour = now(config('app.business_timezone'))->hour;

        return Inertia::render('Dashboard', [
            'greeting' => match (true) {
                $hour < 12 => __('Good morning'),
                $hour < 18 => __('Good afternoon'),
                default => __('Good evening'),
            },
            'scope' => [
                'company' => $company,
                'label' => $label,
                'branches' => $branches->count(),
                'governorates' => $branches->pluck('governorate_id')->filter()->unique()->count(),
                'today' => DailySeries::today()->toDateString(),
            ],
            // The head of the company reads, large at the top, whose figures these are: the company, a governorate or a branch.
            'branchScope' => fn (): ?array => $company
                ? BranchScope::describe($branches, $governorateId && ! $branchId ? Governorate::query()->whereKey($governorateId)->value('name') : null)
                : null,
            'filters' => [
                'days' => $days,
                'branch' => $branchId,
                'governorate' => $governorateId,
                'method' => $validated['method'] ?? null,
                'search' => $validated['search'] ?? '',
            ],
            'periods' => DashboardOverview::PERIODS,
            'branchOptions' => $company ? $allBranches->map(fn (Branch $branch): array => ['value' => $branch->id, 'label' => $branch->name, 'governorate' => $branch->governorate_id])->values() : null,
            'governorateOptions' => $company ? $allBranches->pluck('governorate')->filter()->unique('id')->sortBy('name')->map(fn (Governorate $governorate): array => ['value' => $governorate->id, 'label' => $governorate->name])->values() : null,
            'sections' => $sections,
            // Aged one debtor at a time, so it follows the page instead of holding it up.
            'debts' => Inertia::defer(fn () => $overview->debts()),
            'latestPayments' => fn () => $overview->latestPayments($validated['method'] ?? null, trim((string) ($validated['search'] ?? '')), (int) ($validated['page'] ?? 1)),
            // Someone whose work is in the field app and who has nothing to see here is told so.
            'fieldApp' => fn () => $sections() === [] && ! $actor->can('viewDebtAging', SubscriptionTransaction::class) && ($actor->hasPermission(PermissionKey::RecordCollections) || $actor->hasPermission(PermissionKey::RecordMeterReadings))
                ? ['url' => config('powercollect.mobile_app_url')]
                : null,
            'canCreateSubscription' => $actor->can('create', Subscription::class),
            'canCreateBranch' => $actor->can('create', Branch::class),
            'canCreateUser' => $actor->can('create', User::class),
            // The "new branch/user" pop-up's dropdowns, loaded only when its button is clicked.
            'branchForm' => Inertia::optional(fn () => $actor->can('create', Branch::class) ? BranchFormOptions::branchFormOptions() : null),
            'userForm' => Inertia::optional(fn () => $actor->can('create', User::class)
                ? BranchFormOptions::userBranchOptions()
                : null),
            // A subscriber's statement — their account, with the payment, charge and discount forms — opened over the dashboard.
            'statement' => fn () => StatementBuilder::requestedStatement($request, $actor),
            // The "new subscriber" and "edit subscriber" windows: their dropdowns, and the subscriber being edited, loaded when opened.
            'subscriptionForm' => Inertia::optional(fn () => $actor->can('create', Subscription::class) || $actor->isSuperAdmin() || $actor->hasPermission(PermissionKey::UpdateSubscriptions)
                ? array_map(fn (mixed $option): mixed => $option instanceof Closure ? $option() : $option, SubscriptionForm::subscriptionFormOptions())
                : null),
            'subscriptionEdit' => Inertia::optional(fn () => $this->requestedSubscriptionEdit($request, $actor)),
        ]);
    }

    /**
     * The subscriber named by `?edit=`, in the shape the edit window starts
     * from, when the actor may edit them; null otherwise.
     *
     * @return array<string, mixed>|null
     */
    private function requestedSubscriptionEdit(Request $request, User $actor): ?array
    {
        $subscriptionId = $request->query('edit');

        if (! is_string($subscriptionId) || ! ctype_digit($subscriptionId)) {
            return null;
        }

        $subscription = Subscription::query()->readableTo($actor)->with(['profile', 'meterBox'])->find($subscriptionId);

        if (! $subscription || ! $actor->can('update', $subscription)) {
            return null;
        }

        return [
            ...SubscriptionForm::subscriptionEditableFields($subscription),
            'subscriptionCount' => $subscription->profile?->subscriptions()->readableTo($actor)->count() ?? 1,
        ];
    }
}
