<?php

namespace App\Http\Controllers\Mobile;

use App\Enums\PaymentMethod;
use App\Enums\PermissionKey;
use App\Http\Controllers\Controller;
use App\Http\Requests\CheckMobileReferenceRequest;
use App\Http\Requests\ListMobileSubscriptionsRequest;
use App\Http\Requests\ListMobileTransactionsRequest;
use App\Http\Requests\StoreMobileCollectionRequest;
use App\Http\Resources\Mobile\CollectionResource;
use App\Http\Resources\Mobile\RecordedCollectionResource;
use App\Models\Closing;
use App\Models\Subscription;
use App\Models\SubscriptionTransaction;
use App\Support\Closing\ClosingPeriods;
use App\Support\Ledger\LinePresenter;
use App\Support\Ledger\MobileCollectionData;
use App\Support\Ledger\Money;
use App\Support\Ledger\PaymentReferences;
use App\Support\Ledger\RecordMobilePayment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MobileCollectionController extends Controller
{
    /** How many of the latest statement lines the subscription page shows. */
    public const RECENT_TRANSACTIONS = 10;

    public function subscriptions(ListMobileSubscriptionsRequest $request): JsonResponse
    {
        $subscriptions = MobileCollectionData::subscriptionSearch($request->user(), trim($request->validated('search') ?? ''))->paginate(25);

        return response()->json([
            'data' => $subscriptions->getCollection()->map(fn (Subscription $subscription): array => MobileCollectionData::subscriptionListItem($subscription))->all(),
            'current_page' => $subscriptions->currentPage(),
            'last_page' => $subscriptions->lastPage(),
        ]);
    }

    /**
     * One subscription's account as the collector sees it before taking a
     * payment: who they are, what they owe, their last payment and the
     * latest lines of their statement, newest first.
     */
    public function show(Request $request, string $subscription): JsonResponse
    {
        return MobileCollectionData::show($request, $subscription);
    }

    public function transactions(ListMobileTransactionsRequest $request, string $subscription): JsonResponse
    {
        $subscription = Subscription::query()->visibleTo($request->user())->findOrFail($subscription);
        $this->authorize('view', $subscription);
        $transactions = $subscription->transactions()
            ->with(['meterReading', 'referenceTransaction', 'bankTransferAudit'])
            ->latest()->latest('id')->paginate(25);
        $lines = MobileCollectionData::statementLines($subscription, $transactions->getCollection());

        return response()->json([
            'data' => $lines,
            'balance' => Closing::money(Closing::cents($subscription->balance())),
            'current_page' => $transactions->currentPage(),
            'last_page' => $transactions->lastPage(),
            'total' => $transactions->total(),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission(PermissionKey::RecordCollections), 403);

        // Today is the business day of the branch the user works in (in the business's time zone, up to its closing cut-off), not the UTC date.
        $periods = ClosingPeriods::for($request->user()->workBranchId());
        $day = $periods->dayOf(now());
        [$from, $until] = $periods->utcRange($day, $day);

        $collections = SubscriptionTransaction::query()
            ->where('recorded_by', $request->user()->id)
            ->where('type', SubscriptionTransaction::TYPE_PAYMENT)
            ->whereNull('cancelled_at')
            ->where('created_at', '>=', $from)
            ->where('created_at', '<', $until)
            ->with('subscription:id,full_name,subscription_name,account_number')
            ->latest()
            ->latest('id')
            ->get();

        // Totals are in shekels, as the account is, whatever currency each payment came in.
        $methods = $request->user()->allowedPaymentMethods();

        return response()->json([
            'total' => Money::negate(Money::sum($collections->pluck('amount'))),
            'payment_methods' => array_map(fn (PaymentMethod $method): string => $method->value, $methods),
            ...(in_array(PaymentMethod::Cash, $methods, true) ? ['cash_total' => Money::negate(Money::sum($collections->filter(fn (SubscriptionTransaction $transaction): bool => $transaction->payment_method === PaymentMethod::Cash)->pluck('amount')))] : []),
            ...(in_array(PaymentMethod::BankTransfer, $methods, true) ? ['bank_transfer_total' => Money::negate(Money::sum($collections->filter(fn (SubscriptionTransaction $transaction): bool => $transaction->payment_method === PaymentMethod::BankTransfer)->pluck('amount')))] : []),
            'data' => $collections->map(fn (SubscriptionTransaction $transaction): CollectionResource => new CollectionResource($transaction))->all(),
        ]);
    }

    /**
     * Whether a transfer's reference is free or already on a payment, for the
     * app to say as it is typed. A repeated one is still recorded once the
     * collector confirms it (`confirm_duplicate_reference`).
     */
    public function referenceStatus(CheckMobileReferenceRequest $request): JsonResponse
    {

        $validated = $request->validated();
        $conflict = PaymentReferences::activeReferenceConflict($validated['reference_number']);
        $mayDiscloseConflict = $conflict !== null && PaymentReferences::mayDiscloseReferenceTo($conflict, $request->user());

        return response()->json([
            'available' => $conflict === null,
            'message' => $conflict === null ? 'الرقم المرجعي متاح.' : 'الرقم المرجعي مكرر: مسجَّل مسبقًا على دفعة أخرى.',
            'conflict' => $conflict ? [
                'voucher_number' => $mayDiscloseConflict ? LinePresenter::displayVoucherNumber($conflict) : null,
                'subscription_name' => $mayDiscloseConflict ? $conflict->subscription->displayName() : null,
            ] : null,
        ]);
    }

    public function store(StoreMobileCollectionRequest $request): JsonResponse
    {
        return response()->json(new RecordedCollectionResource(RecordMobilePayment::handle($request)), 201);
    }
}
