<?php

namespace App\Http\Resources\Api\V2;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A subscription's statement (StatementBuilder::subscriptionStatement, the
 * website's own) as data for the app: the figures and labels only, without
 * the website's links, forms and correction menus (GAPS G5).
 *
 * @property-read array<string, mixed> $resource
 */
class StatementResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $statement = $this->resource;
        $subscription = $statement['subscription'];
        $discount = $subscription['standingDiscount'];

        return [
            'subscription' => [
                'id' => $subscription['id'],
                'full_name' => $subscription['fullName'],
                'account_number' => $subscription['accountNumber'],
                'subscriber_number' => $subscription['subscriberNumber'] === null ? null : (string) $subscription['subscriberNumber'],
                'phone' => $subscription['phone'],
                'branch_name' => $subscription['branchName'],
                'tariff_category_label' => $subscription['tariffCategoryLabel'],
                'tariff_segment_name' => $subscription['tariffSegmentName'],
                'meter_box_number' => $subscription['meterBoxNumber'],
                'kilo_price' => $subscription['kiloPrice'],
                'minimum_payment' => $subscription['minimumPayment'],
                'status' => $subscription['status'],
                'status_label' => $subscription['statusLabel'],
                'archived_at' => $subscription['archivedAt'],
                'standing_discount' => $discount === null ? null : [
                    'method' => $discount['method'], 'value' => $discount['value'], 'terms' => $discount['terms'],
                    'segment' => $discount['segment'], 'notes' => $discount['notes'],
                    'granted_by' => $discount['grantedByName'], 'granted_on' => $discount['grantedAt'],
                ],
            ],
            'related_subscriptions' => array_map(fn (array $sibling): array => [
                'id' => $sibling['id'],
                'account_number' => $sibling['accountNumber'],
                'status' => $sibling['status'],
                'status_label' => $sibling['statusLabel'],
                'balance' => $sibling['balance'],
            ], $statement['subscriptions']),
            'summary' => [
                'balance' => $statement['summary']['balance'],
                'charged' => $statement['summary']['charged'],
                'paid' => $statement['summary']['paid'],
                'payments_count' => $statement['summary']['paymentsCount'],
                'discounted' => $statement['summary']['discounted'],
                'discounts_count' => $statement['summary']['discountsCount'],
                'cleared' => $statement['summary']['cleared'],
                'clearings_count' => $statement['summary']['clearingsCount'],
            ],
            'entries' => collect($statement['entries'])->map(fn (array $entry): array => [
                'id' => $entry['id'],
                'line_number' => $entry['lineNumber'],
                'group_id' => $entry['groupId'],
                'date' => $entry['date'],
                'type' => $entry['type'],
                'type_label' => $entry['typeLabel'],
                'description' => $entry['description'],
                'details' => $entry['details'],
                'amount' => (string) $entry['amount'],
                'is_credit' => $entry['isCredit'],
                'balance' => $entry['balance'],
                'status' => (string) $entry['status'],
                'is_reversal' => $entry['isReversal'],
                'is_cancelled' => $entry['cancellation'] !== null,
                'payment_method' => $entry['paymentMethod'],
                'payment_method_label' => $entry['paymentMethodLabel'],
                'currency_label' => $entry['currencyLabel'],
                'exchange_rate' => $entry['exchangeRate'],
                'bank_name' => $entry['bankName'],
                'sender_bank_name' => $entry['senderBankName'],
                'sender_name' => $entry['senderName'],
                'bank_received_on' => $entry['bankReceivedOn'],
                'reference_number' => $entry['referenceNumber'],
                'voucher_number' => $entry['voucherNumber'],
                'manual_voucher_number' => $entry['manualVoucherNumber'],
                'cash_box' => $entry['cashBox'],
                'recorded_by_name' => $entry['recordedByName'],
                'meter_reading_id' => $entry['meterReadingId'],
                'reading_discount' => $entry['readingDiscount'],
                'split_payment_id' => $entry['splitPayment']['id'] ?? null,
                'has_receipt' => $entry['receiptUrl'] !== null,
            ])->all(),
            'abilities' => [
                'record_payment' => $statement['canRecordPayment'],
                'record_split_payment' => $statement['canRecordSplitPayment'],
                'add_charge' => $statement['canAddCharge'],
                'add_discount' => $statement['canAddDiscount'],
                'add_clearing' => $statement['canAddClearing'],
                'update' => $statement['canUpdate'],
                'print' => $subscription['canPrint'],
            ],
        ];
    }
}
