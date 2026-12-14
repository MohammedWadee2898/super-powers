<?php

namespace App\Support\Ledger;

use App\Http\Requests\StoreMobileCollectionRequest;
use App\Models\Subscription;
use App\Models\SubscriptionTransaction;
use App\Support\Closing\ClosingLedgerSync;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * A payment sent from the field app, recorded once per
 * `mobile_operation_id`: a retry of the same operation, or one that lost a
 * race with its own retry, returns the payment already recorded. A payment
 * collected earlier than it was sent keeps the time it was collected.
 */
class RecordMobilePayment
{
    public static function handle(StoreMobileCollectionRequest $request): SubscriptionTransaction
    {
        if ($existingTransaction = $request->existingTransaction()) {
            return $existingTransaction;
        }

        $subscription = Subscription::query()->visibleTo($request->user())->findOrFail($request->integer('subscription_id'));
        Gate::forUser($request->user())->authorize('recordPayment', $subscription);
        $validated = $request->validated();

        try {
            return DB::transaction(function () use ($subscription, $request, $validated): SubscriptionTransaction {
                $transaction = RecordPayment::handle($subscription, $request->user(), [
                    'mobile_operation_id' => $validated['mobile_operation_id'],
                    'amount' => $validated['amount'],
                    'currency' => $validated['currency'],
                    'exchange_rate' => $validated['exchange_rate'] ?? null,
                    'payment_method' => $validated['payment_method'],
                    'bank_name' => $validated['bank_name'] ?? null,
                    'bank_received_on' => $validated['bank_received_on'] ?? null,
                    'sender_bank_name' => $validated['sender_bank_name'] ?? null,
                    'sender_name' => $validated['sender_name'] ?? null,
                    'reference_number' => $validated['reference_number'] ?? null,
                    'confirm_duplicate_reference' => (bool) ($validated['confirm_duplicate_reference'] ?? false),
                    'manual_voucher_number' => $validated['manual_voucher_number'] ?? null,
                    'cash_box' => $validated['cash_box'] ?? null,
                    'notes' => $validated['notes'] ?? null,
                ]);
                if (filled($validated['collected_at'] ?? null)) {
                    app(ClosingLedgerSync::class)->syncOriginalTime($transaction, CarbonImmutable::parse($validated['collected_at']));
                }

                return $transaction;
            });
        } catch (UniqueConstraintViolationException $exception) {
            $transaction = $request->existingTransaction();

            if (! $transaction) {
                throw $exception;
            }

            abort_unless($transaction->recorded_by === $request->user()->id, 403);

            return $transaction;
        }
    }
}
