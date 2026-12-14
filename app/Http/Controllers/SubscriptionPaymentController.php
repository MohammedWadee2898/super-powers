<?php

namespace App\Http\Controllers;

use App\Enums\Currency;
use App\Http\Requests\CheckPaymentReferenceRequest;
use App\Http\Requests\StoreSubscriptionPaymentRequest;
use App\Models\Subscription;
use App\Models\SubscriptionTransaction;
use App\Notifications\ActionCompleted;
use App\Support\Closing\ClosingPeriods;
use App\Support\Ledger\LedgerAmounts;
use App\Support\Ledger\LinePresenter;
use App\Support\Ledger\PaymentReferences;
use App\Support\Ledger\WebPaymentOperation;
use App\Support\Reports\DailySeries;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class SubscriptionPaymentController extends Controller
{
    /** Check a transfer reference while the collector is still filling the form. */
    public function referenceStatus(CheckPaymentReferenceRequest $request, Subscription $subscription): JsonResponse
    {

        $validated = $request->validated();
        $ignoreId = isset($validated['ignore_transaction_id']) ? (int) $validated['ignore_transaction_id'] : null;
        $conflict = PaymentReferences::activeReferenceConflict($validated['reference_number'], $ignoreId);
        $warning = null;

        if (! $conflict && isset($validated['amount'], $validated['currency'], $validated['sender_name'])) {
            // "The same day" is the business day of the subscription's branch, not the UTC date.
            $periods = ClosingPeriods::for($subscription->branch_id);
            $day = $periods->dayOf(now());
            [$from, $until] = $periods->utcRange($day, $day);
            $possibleDuplicate = SubscriptionTransaction::query()
                ->where('type', SubscriptionTransaction::TYPE_PAYMENT)
                ->whereNull('cancelled_at')
                ->where('created_at', '>=', $from)
                ->where('created_at', '<', $until)
                ->where('currency_amount', $validated['amount'])
                ->where('currency', $validated['currency'])
                ->where('sender_name', trim($validated['sender_name']))
                ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
                ->latest('id')
                ->first();

            if ($possibleDuplicate) {
                $warning = $this->referenceTransactionData($possibleDuplicate);
            }
        }

        return response()->json([
            'available' => $conflict === null,
            'conflict' => $conflict ? $this->referenceTransactionData($conflict) : null,
            'warning' => $warning,
        ]);
    }

    /**
     * Record a payment on the subscription's account; it lowers the balance
     * straight away. The payment form's receipt gets the voucher number
     * it was given and the balance it left.
     */
    public function store(StoreSubscriptionPaymentRequest $request, Subscription $subscription, WebPaymentOperation $operation): RedirectResponse
    {
        $payment = $operation->record($subscription, $request->user(), $request->validated());

        if ($payment->wasRecentlyCreated) {
            $request->user()->notify(new ActionCompleted(
                'payment-recorded',
                sprintf('%s — %s شيكل', $subscription->displayName(), LedgerAmounts::formatAmount(ltrim($payment->amount, '-'))),
            ));
        }

        Inertia::flash('recordedPayment', [
            'amount' => $payment->currency_amount,
            'currency' => $payment->currency->value,
            'inShekels' => ltrim($payment->amount, '-'),
            'voucherNumber' => LinePresenter::printedVoucherNumber($payment),
            'balance' => $subscription->balance(),
            'receiptUrl' => route('subscriptions.payments.receipt', [$subscription, $payment]),
        ]);

        return back()->with('status', 'payment-recorded');
    }

    /**
     * A payment's receipt (سند قبض), laid out to be printed and handed to
     * the subscription: the voucher, who paid and how much, how it was paid
     * and the balance it left. A cancelled or refunded payment still prints,
     * marked as cancelled, so a copy can be reprinted for the records. A
     * clearing prints its voucher the same way.
     */
    public function receipt(Request $request, Subscription $subscription, SubscriptionTransaction $transaction): InertiaResponse
    {
        $this->authorize('viewReceipt', [$subscription, $transaction]);
        abort_unless($transaction->isPayment() || $transaction->isClearing(), 404);

        $subscription->loadMissing(['profile', 'branch', 'meterBox']);
        $transaction->loadMissing(['recordedBy', 'cancelledBy', 'boxEntry.box']);

        return Inertia::render('Subscriptions/PaymentReceipt', [
            'subscription' => [
                'id' => $subscription->id,
                'fullName' => $subscription->displayName(),
                'accountNumber' => $subscription->account_number,
                'subscriberNumber' => $subscription->profile?->subscriber_number,
                'phone' => $subscription->contactPhone(),
                'branchName' => $subscription->branch->name,
                'meterBoxNumber' => $subscription->meterBox?->box_number,
            ],
            'receipt' => [
                'id' => $transaction->id,
                'isClearing' => $transaction->isClearing(),
                'voucherNumber' => LinePresenter::displayVoucherNumber($transaction),
                'systemVoucherNumber' => LinePresenter::printedVoucherNumber($transaction),
                'manualVoucherNumber' => $transaction->manual_voucher_number,
                'date' => DailySeries::localDate($transaction->created_at),
                'time' => DailySeries::localTime($transaction->created_at),
                'paidOn' => $transaction->paid_on?->toDateString(),
                'bankReceivedOn' => $transaction->bank_received_on?->toDateString(),
                'lateReason' => $transaction->late_reason,
                'amount' => LedgerAmounts::formatAmount($transaction->currency_amount ?? ltrim($transaction->amount, '-')),
                'currencyLabel' => __($transaction->currency->label()),
                'isShekel' => $transaction->currency === Currency::Shekel,
                'inShekels' => LedgerAmounts::formatAmount(ltrim($transaction->amount, '-')),
                'exchangeRate' => rtrim(rtrim($transaction->exchange_rate, '0'), '.'),
                'paymentMethodLabel' => $transaction->payment_method ? __($transaction->payment_method->label()) : null,
                'bankName' => $transaction->bank_name,
                'senderBankName' => $transaction->sender_bank_name,
                'senderName' => $transaction->sender_name,
                'referenceNumber' => $transaction->reference_number,
                'splitPayment' => $transaction->splitPayment ? [...$transaction->splitPayment->badge(), 'partsCount' => $transaction->splitPayment->payments()->count()] : null,
                'cashBox' => LinePresenter::cashBoxNumber($transaction),
                'notes' => $transaction->notes,
                'recordedByName' => $transaction->recordedBy?->name,
                'balanceAfter' => $transaction->balance_after,
                'cancellation' => $transaction->isCancelled() ? [
                    'reasonLabel' => $transaction->cancellation_reason ? __($transaction->cancellation_reason->label()) : null,
                    'byName' => $transaction->cancelledBy?->name,
                    'date' => $transaction->cancelled_at ? DailySeries::localDate($transaction->cancelled_at) : null,
                ] : null,
            ],
            'printedBy' => $request->user()->name,
        ]);
    }

    /** @return array{id: ?int, voucherNumber: ?string, subscriptionName: string, url: ?string} */
    private function referenceTransactionData(SubscriptionTransaction $transaction): array
    {
        $transaction->loadMissing('subscription');

        if (! PaymentReferences::mayDiscloseReferenceTo($transaction, request()->user())) {
            return ['id' => null, 'voucherNumber' => null, 'subscriptionName' => 'دفعة أخرى مسجّلة مسبقًا', 'url' => null];
        }

        return [
            'id' => $transaction->id,
            'voucherNumber' => LinePresenter::displayVoucherNumber($transaction),
            'subscriptionName' => $transaction->subscription->displayName(),
            'url' => route('subscriptions.statement', [$transaction->subscription, 'transaction' => $transaction->id]),
        ];
    }
}
