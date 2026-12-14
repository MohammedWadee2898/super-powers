<?php

namespace App\Http\Resources\Api\V2;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A branch box as the website's boxes page lists it (BranchBoxes::rows),
 * with the fields the app shows and what the user may do with it.
 *
 * @property-read array<string, mixed> $resource
 */
class BranchCashBoxResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $box = $this->resource;

        return [
            'id' => $box['id'],
            'number' => $box['number'],
            'type' => $box['type'],
            'status' => $box['status'],
            'stage' => $box['stage'],
            'person' => $box['user']['name'] ?? null,
            'opened_at' => $box['opened_at'],
            'closed_at' => $box['closed_at'],
            'received_at' => $box['received_at'],
            'confirmed_at' => $box['confirmed_at'],
            'closed_by' => $box['closedBy'],
            'totals' => $box['totals'],
            'audited' => $box['audit'] !== null,
            'audit_summary' => $box['auditSummary'],
            'can_receive' => $box['canCount'],
            'is_own' => $box['isOwn'],
            'can_audit' => $box['canCompleteAudit'],
            'can_review_transfers' => $box['canReviewTransfers'],
            'payments' => array_map(fn (array $entry): array => [
                'id' => $entry['id'],
                'transaction_id' => $entry['subscription_transaction_id'],
                'amount' => $entry['amount'],
                'currency' => $entry['currency'],
                'method' => $entry['method'],
                'status' => $entry['status'],
                'occurred_at' => $entry['occurred_at'],
                'is_late' => (bool) $entry['is_late'],
                'transaction_status' => $entry['transaction']['status'] ?? null,
                'subscription' => isset($entry['transaction']['subscription']) ? [
                    'id' => $entry['transaction']['subscription']['id'],
                    'full_name' => $entry['transaction']['subscription']['subscription_name'] ?: $entry['transaction']['subscription']['full_name'],
                    'account_number' => $entry['transaction']['subscription']['account_number'],
                ] : null,
                'voucher_number' => isset($entry['transaction']) ? ((string) ($entry['transaction']['manual_voucher_number'] ?: $entry['transaction']['voucher_number']) ?: null) : null,
                'reference_number' => $entry['transaction']['reference_number'] ?? null,
                'bank_name' => $entry['transaction']['bank_name'] ?? null,
                'sender_name' => $entry['transaction']['sender_name'] ?? null,
                'audit' => isset($entry['audit']) ? [
                    'bank_amount' => $entry['audit']['bank_amount'],
                    'difference' => $entry['audit']['difference'],
                    'reason' => $entry['audit']['reason'],
                    'posted' => $entry['audit']['posted_at'] !== null,
                ] : null,
            ], $box['payments']),
        ];
    }
}
