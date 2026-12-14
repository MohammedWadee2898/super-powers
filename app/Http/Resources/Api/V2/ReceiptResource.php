<?php

namespace App\Http\Resources\Api\V2;

use App\Models\SubscriptionTransaction;
use App\Support\Ledger\LinePresenter;
use App\Support\Ledger\Money;
use App\Support\Reports\DailySeries;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A payment's or clearing's receipt, the data the website's printed
 * receipt shows (SubscriptionPaymentController@receipt), for the app to
 * draw and share.
 *
 * @property-read SubscriptionTransaction $resource
 */
class ReceiptResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $transaction = $this->resource;
        $subscription = $transaction->subscription;

        return [
            'subscription' => [
                'id' => $subscription->id,
                'full_name' => $subscription->displayName(),
                'account_number' => $subscription->account_number,
                'subscriber_number' => $subscription->profile?->subscriber_number === null ? null : (string) $subscription->profile->subscriber_number,
                'phone' => $subscription->contactPhone(),
                'branch_name' => $subscription->branch->name,
                'meter_box_number' => $subscription->meterBox?->box_number,
            ],
            'receipt' => [
                'id' => $transaction->id,
                'is_clearing' => $transaction->isClearing(),
                'voucher_number' => LinePresenter::displayVoucherNumber($transaction),
                'manual_voucher_number' => $transaction->manual_voucher_number,
                'date' => DailySeries::localDate($transaction->created_at),
                'time' => DailySeries::localTime($transaction->created_at),
                'paid_on' => $transaction->paid_on?->toDateString(),
                'bank_received_on' => $transaction->bank_received_on?->toDateString(),
                'late_reason' => $transaction->late_reason,
                'amount' => Money::amount($transaction->currency_amount ?? ltrim($transaction->amount, '-')),
                'currency' => $transaction->currency->value,
                'currency_label' => __($transaction->currency->label()),
                'amount_in_shekels' => Money::amount(ltrim($transaction->amount, '-')),
                'exchange_rate' => rtrim(rtrim($transaction->exchange_rate, '0'), '.'),
                'payment_method' => $transaction->payment_method?->value,
                'payment_method_label' => $transaction->payment_method ? __($transaction->payment_method->label()) : null,
                'bank_name' => $transaction->bank_name,
                'sender_bank_name' => $transaction->sender_bank_name,
                'sender_name' => $transaction->sender_name,
                'reference_number' => $transaction->reference_number,
                'split_payment' => $transaction->splitPayment ? ['id' => $transaction->splitPayment->id, 'total' => Money::amount($transaction->splitPayment->total_amount), 'parts_count' => $transaction->splitPayment->payments()->count()] : null,
                'cash_box' => LinePresenter::cashBoxNumber($transaction),
                'notes' => $transaction->notes,
                'recorded_by' => $transaction->recordedBy?->name,
                'balance_after' => $transaction->balance_after,
                'cancellation' => $transaction->isCancelled() ? [
                    'reason_label' => $transaction->cancellation_reason ? __($transaction->cancellation_reason->label()) : null,
                    'by' => $transaction->cancelledBy?->name,
                    'date' => $transaction->cancelled_at ? DailySeries::localDate($transaction->cancelled_at) : null,
                ] : null,
            ],
            'printed_by' => $request->user()->name,
        ];
    }
}
