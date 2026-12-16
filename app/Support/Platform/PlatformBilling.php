<?php

namespace App\Support\Platform;

use App\Enums\PlatformPaymentMethod;
use App\Enums\TenantStatus;
use App\Models\Plan;
use App\Models\PlatformAdmin;
use App\Models\PlatformAuditLog;
use App\Models\Tenant;
use App\Models\TenantPayment;
use App\Models\TenantPlan;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A company's payments to the platform, recorded by hand in the panel. A
 * payment extends the company's plan by its months from the later of today
 * and the plan's current end, ends a trial, opens a closed company at once,
 * and is audited; undone (within the allowed hours, the latest one only), it
 * puts the plan and status back as they were.
 */
class PlatformBilling
{
    /**
     * @param  array{plan_id: int, months: int, amount: string|float, currency: string, method: string, paid_on: string, reference?: ?string}  $data
     */
    public function record(Tenant $tenant, array $data, PlatformAdmin $admin): TenantPayment
    {
        return DB::connection($tenant->getConnectionName())->transaction(function () use ($tenant, $data, $admin): TenantPayment {
            // One payment at a time per company: the second waits and extends from the first's end.
            $tenant = Tenant::query()->whereKey($tenant->getKey())->lockForUpdate()->firstOrFail();
            $current = TenantPlan::query()->where('tenant_id', $tenant->id)->first();
            $plan = Plan::query()->findOrFail($data['plan_id']);
            $months = (int) $data['months'];

            // Paid up to the later of the plan's end and the trial's: a trial with a paid end already set loses none of it.
            $paidUntil = collect([$current?->ends_at, $current?->trial_ends_at])->filter()->max();
            $startsOn = $paidUntil !== null && $paidUntil->gt(today()) ? Carbon::parse($paidUntil) : today();
            $newEnd = $startsOn->copy()->addMonthsNoOverflow($months);

            $payment = TenantPayment::query()->create([
                'tenant_id' => $tenant->id,
                'company_name' => $tenant->name,
                'plan_id' => $plan->id,
                'plan_name' => $plan->name,
                'amount' => $data['amount'],
                'currency' => $data['currency'],
                'method' => PlatformPaymentMethod::from($data['method']),
                'paid_on' => $data['paid_on'],
                'reference' => $data['reference'] ?? null,
                'months' => $months,
                'period_starts_on' => $startsOn,
                'period_ends_on' => $newEnd,
                'previous' => ['status' => $tenant->status->value, 'suspended_at' => $tenant->suspendedAt()?->toIso8601String(), 'plan' => $current === null ? null : self::planDates($current)],
                'platform_admin_id' => $admin->id,
            ]);

            TenantPlan::query()->updateOrCreate(['tenant_id' => $tenant->id], [
                'plan_id' => $plan->id,
                'starts_at' => $current?->starts_at ?? today(),
                'ends_at' => $newEnd,
                // Paid: the trial is over.
                'trial_ends_at' => null,
            ]);

            $from = $tenant->status;
            if ($from !== TenantStatus::Active) {
                $tenant->forceFill(['status' => TenantStatus::Active])->save();
            }

            PlatformAuditLog::record('payment.recorded', $tenant->id, [
                'number' => $payment->number(),
                'amount' => $payment->amount.' '.$payment->currency,
                'plan' => $plan->name,
                'months' => $months,
                'ends_at' => $newEnd->toDateString(),
                'from' => $from->value,
                'to' => TenantStatus::Active->value,
            ], $admin);

            return $payment;
        });
    }

    /**
     * Undo a payment recorded by mistake: its company's plan and status as
     * they were before it, the payment kept and marked undone.
     *
     * @throws ValidationException when it can no longer be undone
     */
    public function undo(TenantPayment $payment, PlatformAdmin $admin): void
    {
        DB::connection($payment->getConnectionName())->transaction(function () use ($payment, $admin): void {
            $payment = TenantPayment::query()->whereKey($payment->getKey())->lockForUpdate()->firstOrFail();
            $tenant = $payment->tenant_id === null ? null : Tenant::query()->whereKey($payment->tenant_id)->lockForUpdate()->first();

            if ($tenant === null || ! $payment->canBeUndone()) {
                throw ValidationException::withMessages(['payment' => __('This payment can no longer be undone: only a company\'s latest payment, within :hours hours of recording it, while its plan is as the payment left it.', ['hours' => (int) config('platform.payment_undo_hours')])]);
            }

            $previous = $payment->previous;

            if ($previous['plan'] === null) {
                TenantPlan::query()->where('tenant_id', $tenant->id)->delete();
            } else {
                TenantPlan::query()->updateOrCreate(['tenant_id' => $tenant->id], $previous['plan']);
            }

            $status = TenantStatus::from($previous['status']);
            if ($tenant->status !== $status) {
                $tenant->forceFill(['status' => $status])->save();
                // Suspended again since it was, not since now: the archive's count goes on.
                $tenant->forceFill(['suspended_at' => $previous['suspended_at'] ?? null])->save();
            }

            $payment->forceFill(['voided_at' => now(), 'voided_by' => $admin->id])->save();

            PlatformAuditLog::record('payment.voided', $tenant->id, ['number' => $payment->number(), 'amount' => $payment->amount.' '.$payment->currency, 'to' => $status->value], $admin);
        });
    }

    /**
     * What the counted payments of a month add up to, by currency.
     *
     * @return array<string, string>
     */
    public function monthlyRevenue(CarbonInterface $month): array
    {
        return TenantPayment::query()->counted()
            ->whereBetween('paid_on', [$month->copy()->startOfMonth()->toDateString(), $month->copy()->endOfMonth()->toDateString()])
            ->toBase()->selectRaw('currency, sum(amount) as total')->groupBy('currency')->orderBy('currency')
            ->pluck('total', 'currency')->map(fn (mixed $total): string => number_format((float) $total, 2, '.', ''))->all();
    }

    /**
     * @return array{plan_id: int, starts_at: string, ends_at: ?string, trial_ends_at: ?string}
     */
    private static function planDates(TenantPlan $plan): array
    {
        return [
            'plan_id' => $plan->plan_id,
            'starts_at' => $plan->starts_at->toDateString(),
            'ends_at' => $plan->ends_at?->toDateString(),
            'trial_ends_at' => $plan->trial_ends_at?->toDateString(),
        ];
    }
}
