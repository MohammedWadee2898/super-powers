<?php

namespace App\Support\Ledger;

use App\Http\Requests\StoreMobileSplitPaymentRequest;
use App\Models\Branch;
use App\Models\SplitPayment;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * A bank transfer shared between subscriptions, sent from the field app and
 * recorded once per `mobile_operation_id` (kept on its first payment): a
 * retry, or one that lost a race with its own retry, returns the transfer
 * already recorded.
 */
class RecordMobileSplitPayment
{
    public static function handle(StoreMobileSplitPaymentRequest $request): SplitPayment
    {
        try {
            return DB::transaction(function () use ($request): SplitPayment {
                $existing = $request->existingPayment();
                if ($existing !== null) {
                    return $existing->splitPayment;
                }

                $parts = $request->parts();
                $branchIds = collect($parts)->pluck('subscription.branch_id')->unique()->sort()->values();
                Branch::query()->whereIn('id', $branchIds)->orderBy('id')->lockForUpdate()->get();
                $existing = $request->existingPayment(latest: true);
                if ($existing !== null) {
                    abort_unless($existing->recorded_by === $request->user()->id && $existing->split_payment_id !== null, 403);

                    // Recorded by the same upload while this one waited: read it past the snapshot too.
                    return $existing->splitPayment()->sharedLock()->firstOrFail();
                }

                $split = SplitPayment::record($request->user(), $request->safe()->except(['parts', 'mobile_operation_id', 'collector_confirmed']), $parts);
                $split->payments()->firstOrFail()->forceFill(['mobile_operation_id' => $request->validated('mobile_operation_id')])->save();

                return $split;
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            $payment = $request->existingPayment();
            if ($payment === null) {
                throw $exception;
            }
            abort_unless($payment->recorded_by === $request->user()->id && $payment->split_payment_id !== null, 403);

            return $payment->splitPayment;
        }
    }
}
