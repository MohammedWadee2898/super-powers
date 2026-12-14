<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V2\ListSubscriptionsRequest;
use App\Http\Requests\Api\V2\ListTransactionsRequest;
use App\Models\Closing;
use App\Models\Subscription;
use App\Support\Api\Paginated;
use App\Support\Ledger\MobileCollectionData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Finding a subscription and reading its account, as the field app's v1
 * collection screens do (MobileCollectionData), in API v2's shapes.
 */
class SubscriptionController extends Controller
{
    public function index(ListSubscriptionsRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $page = MobileCollectionData::subscriptionSearch($request->user(), trim($validated['search'] ?? ''))->paginate(Paginated::perPage($validated));

        return response()->json(Paginated::body($page, $page->getCollection()->map(fn (Subscription $subscription): array => [
            ...MobileCollectionData::subscriptionListItem($subscription),
            // Always two decimals, whatever the database's sum gives.
            'balance' => Closing::money(Closing::cents($subscription->balance ?? 0)),
            'phone' => $subscription->contactPhone(),
        ])->all()));
    }

    public function show(Request $request, string $subscription): JsonResponse
    {
        $account = MobileCollectionData::data($request, $subscription);
        $model = Subscription::query()->findOrFail($account['subscription']['id']);
        $account['permissions'] += [
            'update_phone' => $request->user()->can('update', $model),
            'view_statement' => $request->user()->can('view', $model),
        ];
        $account['charge_types'] = array_map(fn (array $type): array => [
            'value' => $type['value'], 'label' => $type['label'],
            'usual_amount' => $type['usualAmount'] === null ? null : number_format((float) $type['usualAmount'], 2, '.', ''),
            'needs_reason' => $type['needsReason'],
        ], $account['charge_types']);

        return response()->json($account);
    }

    public function transactions(ListTransactionsRequest $request): JsonResponse
    {
        $subscription = $request->subscription();
        $page = $subscription->transactions()
            ->with(['meterReading', 'referenceTransaction', 'bankTransferAudit'])
            ->latest()->latest('id')->paginate(Paginated::perPage($request->validated()));

        return response()->json(Paginated::body($page, MobileCollectionData::statementLines($subscription, $page->getCollection()), [
            'balance' => Closing::money(Closing::cents($subscription->balance())),
        ]));
    }
}
