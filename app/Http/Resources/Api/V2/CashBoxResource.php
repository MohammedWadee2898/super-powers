<?php

namespace App\Http\Resources\Api\V2;

use App\Models\CashBox;
use App\Models\CashBoxPayment;
use App\Support\Closing\CashBoxReceiving;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One of the collector's cash boxes, with the fields the app shows only
 * (v1 sends the whole model, its counts and decisions included: GAPS S7).
 *
 * @property-read CashBox $resource
 */
class CashBoxResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $box = $this->resource;
        $editable = $box->isEditable();

        return [
            'id' => $box->id,
            'number' => $box->number,
            'type' => $box->type->value,
            'status' => $editable ? 'open' : $box->status,
            'stage' => $box->stage(),
            'opened_at' => $box->opened_at?->toIso8601String(),
            'closed_at' => $editable ? null : $box->closed_at?->toIso8601String(),
            'totals' => $box->totals(),
            'can_confirm' => CashBoxReceiving::mayConfirm($box, $request->user()),
            'payments' => $box->payments->map(fn (CashBoxPayment $entry): array => [
                'id' => $entry->id,
                'amount' => $entry->amount,
                'currency' => $entry->currency,
                'method' => $entry->method,
                'status' => $entry->status,
                'occurred_at' => $entry->occurred_at?->toIso8601String(),
                'is_late' => (bool) $entry->is_late,
                'subscription' => $entry->transaction?->subscription === null ? null : [
                    'id' => $entry->transaction->subscription->id,
                    'full_name' => $entry->transaction->subscription->displayName(),
                    'account_number' => $entry->transaction->subscription->account_number,
                ],
                'voucher_number' => $entry->transaction?->voucher_number === null ? null : (string) $entry->transaction->voucher_number,
                'reference_number' => $entry->transaction?->reference_number,
            ])->values()->all(),
        ];
    }
}
