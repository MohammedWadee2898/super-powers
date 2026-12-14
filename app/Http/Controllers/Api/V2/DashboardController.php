<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Http\Requests\ViewDashboardRequest;
use App\Models\Branch;
use App\Models\Governorate;
use App\Models\Subscription;
use App\Models\SubscriptionTransaction;
use App\Support\Api\ApiError;
use App\Support\Api\Paginated;
use App\Support\Api\SnakeKeys;
use App\Support\Reports\DailySeries;
use App\Support\Reports\DashboardOverview;
use Illuminate\Http\JsonResponse;

/**
 * The dashboard (the website's DashboardOverview): each section only for
 * someone who may open the page it summarizes, so a section missing from
 * `sections` is one the user does not see. The debts and the latest
 * payments, which the website loads after the page, have their own routes.
 */
class DashboardController extends Controller
{
    public function index(ViewDashboardRequest $request): JsonResponse
    {
        $actor = $request->user();
        $validated = $request->validated();
        $days = (int) ($validated['days'] ?? 30);
        $scope = DashboardOverview::scope($actor, $validated['governorate'] ?? null, $validated['branch'] ?? null);
        $overview = new DashboardOverview($actor, $scope['branches'], $days);
        $company = $scope['company'];

        return response()->json([
            'scope' => [
                'company' => $company,
                'label' => $scope['label'],
                'branches' => $scope['branches']->count(),
                'governorates' => $scope['branches']->pluck('governorate_id')->filter()->unique()->count(),
                'today' => DailySeries::today()->toDateString(),
            ],
            'filters' => ['days' => $days, 'branch' => $scope['branch'] === null ? null : (int) $scope['branch'], 'governorate' => $scope['governorate'] === null ? null : (int) $scope['governorate']],
            'periods' => DashboardOverview::PERIODS,
            'branch_options' => $company ? $scope['allBranches']->map(fn (Branch $branch): array => ['id' => $branch->id, 'name' => $branch->name, 'governorate_id' => $branch->governorate_id])->values()->all() : null,
            'governorate_options' => $company ? $scope['allBranches']->pluck('governorate')->filter()->unique('id')->sortBy('name')->map(fn (Governorate $governorate): array => ['id' => $governorate->id, 'name' => $governorate->name])->values()->all() : null,
            'sections' => (object) SnakeKeys::of(array_filter([
                'collections' => $overview->collections(),
                'subscriptions' => $overview->subscriptions(),
                'meter_boxes' => $overview->meterBoxes(),
                'readings' => $overview->readings(),
                'disconnections' => $overview->disconnections(),
                'boxes' => $overview->boxes(),
            ], fn (?array $section): bool => $section !== null)),
            'has_debts' => $actor->can('viewDebtAging', SubscriptionTransaction::class),
            'has_latest_payments' => $actor->can('viewAny', SubscriptionTransaction::class),
            'abilities' => ['create_subscription' => $actor->can('create', Subscription::class)],
        ]);
    }

    /**
     * What the subscriptions in the scope owe, aged (SubscriptionTransactionPolicy::viewDebtAging).
     */
    public function debts(ViewDashboardRequest $request): JsonResponse
    {
        $this->authorize('viewDebtAging', SubscriptionTransaction::class);

        return response()->json(SnakeKeys::of($this->overview($request)->debts()));
    }

    /**
     * The period's payments, newest first, eight a page as on the website (SubscriptionTransactionPolicy::viewAny).
     */
    public function latestPayments(ViewDashboardRequest $request): JsonResponse
    {
        $this->authorize('viewAny', SubscriptionTransaction::class);
        $validated = $request->validated();
        $payments = $this->overview($request)->latestPayments($validated['method'] ?? null, trim((string) ($validated['search'] ?? '')), (int) ($validated['page'] ?? 1))
            ?? throw ApiError::forbidden();

        return response()->json(Paginated::body($payments['rows'], SnakeKeys::of($payments['rows']->items()), ['sum' => $payments['sum']]));
    }

    private function overview(ViewDashboardRequest $request): DashboardOverview
    {
        $validated = $request->validated();
        $scope = DashboardOverview::scope($request->user(), $validated['governorate'] ?? null, $validated['branch'] ?? null);

        return new DashboardOverview($request->user(), $scope['branches'], (int) ($validated['days'] ?? 30));
    }
}
