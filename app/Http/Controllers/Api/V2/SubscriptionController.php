<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V2\ListSubscriptionsRequest;
use App\Http\Requests\Api\V2\ListTransactionsRequest;
use App\Http\Requests\Api\V2\UpdateSubscriptionPhoneRequest;
use App\Http\Resources\Api\V2\MeResource;
use App\Http\Resources\Api\V2\ReceiptResource;
use App\Http\Resources\Api\V2\StatementResource;
use App\Models\Closing;
use App\Models\Subscription;
use App\Models\SubscriptionTransaction;
use App\Support\Api\Paginated;
use App\Support\Ledger\MobileCollectionData;
use App\Support\Ledger\StatementBuilder;
use App\Support\Subscriptions\SubscriptionPhone;
use Illuminate\Database\Eloquent\Builder;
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
        $balance = SubscriptionTransaction::query()->selectRaw('COALESCE(SUM(amount), 0)')->whereColumn('subscription_id', 'subscriptions.id');
        $page = MobileCollectionData::subscriptionSearch($request->user(), trim($validated['search'] ?? ''))
            ->when($validated['status'] ?? null, fn (Builder $query, string $status) => $query->where('subscriptions.status', $status))
            ->when($validated['meter_box_id'] ?? null, fn (Builder $query, int $box) => $query->where('subscriptions.meter_box_id', $box))
            ->when($validated['balance'] ?? null, fn (Builder $query, string $filter) => $query->where($balance, match ($filter) {
                'owing' => '>', 'credit' => '<', 'zero' => '=',
            }, 0))
            ->paginate(Paginated::perPage($validated));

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
        $account['charge_types'] = MeResource::chargeTypes($account['charge_types']);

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

    /**
     * The full statement (the website's, SubscriptionPolicy::view). One
     * outside the user's branches is not found.
     */
    public function statement(Request $request, string $subscription): JsonResponse
    {
        $model = Subscription::query()->readableTo($request->user())->findOrFail($subscription);
        $this->authorize('view', $model);

        return response()->json(new StatementResource(StatementBuilder::subscriptionStatement($request->user(), $model)));
    }

    /**
     * A payment's or clearing's receipt (SubscriptionPolicy::viewReceipt, as on the website).
     */
    public function receipt(Request $request, string $subscription, string $transaction): JsonResponse
    {
        $model = Subscription::query()->readableTo($request->user(), auditLog: true)->findOrFail($subscription);
        $line = $model->transactions()->with(['recordedBy', 'cancelledBy', 'boxEntry.box', 'splitPayment'])->findOrFail($transaction);
        $this->authorize('viewReceipt', [$model, $line]);
        abort_unless($line->isPayment() || $line->isClearing(), 404);

        return response()->json(new ReceiptResource($line->setRelation('subscription', $model->load(['profile', 'branch', 'meterBox']))));
    }

    public function updatePhone(UpdateSubscriptionPhoneRequest $request): JsonResponse
    {
        $subscription = $request->route('subscription');
        SubscriptionPhone::update($subscription, $request->validated('phone'), $request->user());

        return response()->json(['id' => $subscription->id, 'phone' => $subscription->contactPhone()]);
    }
}
