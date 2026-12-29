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
use App\Support\Ledger\Money;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A company's payments to the platform, recorded by hand in the panel. A
 * payment for the company's plan extends it by its months from the later of
 * the business day and the plan's current end; one for another plan starts
 * from the business day (the old plan's time is not carried over); one on a
 * plan with no end yet (the catalogue's plans are open-ended) starts counting
 * its months from the business day too, so a paid period always ends, unless
 * the owner explicitly asks for `open_ended` («بلا انتهاء»). It ends a trial, opens a closed company
 * at once, and is audited; undone (within the allowed hours, the latest one
 * only), it puts the plan and status back as they were. Recorded once per
 * form (`operation_id`), never while the company is being deleted.
 */
class PlatformBilling
{
    /**
     * @param  array{plan_id: int, months: int, amount: string|float, currency: string, method: string, paid_on: string, reference?: ?string, open_ended?: bool, operation_id?: ?string}  $data
     *
     * @throws ValidationException while the company is being deleted
     */
    public function record(Tenant $tenant, array $data, PlatformAdmin $admin): TenantPayment
    {
        // The same form sent twice (a double press) records it once.
        $operation = $data['operation_id'] ?? null;
        if ($operation !== null && ($recorded = TenantPayment::query()->where('operation_id', $operation)->first()) !== null) {
            return $recorded;
        }

        return DB::connection($tenant->getConnectionName())->transaction(function () use ($tenant, $data, $admin, $operation): TenantPayment {
            // One payment at a time per company: the second waits and extends from the first's end.
            $tenant = Tenant::query()->whereKey($tenant->getKey())->lockForUpdate()->firstOrFail();
            if ($tenant->isBeingDeleted()) {
                throw ValidationException::withMessages(['payment' => __('The company is being deleted for good: no payment can be recorded.')]);
            }

            $current = TenantPlan::query()->where('tenant_id', $tenant->id)->first();
            $plan = Plan::query()->findOrFail($data['plan_id']);
            $months = (int) $data['months'];
            $today = CompanyLifecycle::today();
            $openEnded = (bool) ($data['open_ended'] ?? false);

            // The same plan: from the later of the plan's end and the trial's (a trial with a paid end already set loses none of it).
            // Another plan, or one with no end yet: from the business day. The months always bring an end, unless it is asked to stay open.
            $paidUntil = $current?->plan_id === $plan->id ? collect([$current->ends_at, $current->trial_ends_at])->filter()->max() : null;
            $startsOn = $paidUntil !== null && $paidUntil->gt($today) ? Carbon::parse($paidUntil) : $today;
            $anchorDay = $this->anchorDay($tenant, $plan, $startsOn, $paidUntil !== null && $paidUntil->gt($today));
            $newEnd = $openEnded ? null : $this->periodEnd($startsOn, $months, $anchorDay);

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
                'anchor_day' => $anchorDay,
                'previous' => ['status' => $tenant->status->value, 'suspended_at' => $tenant->getAttribute('suspended_at'), 'plan' => $current === null ? null : self::planDates($current)],
                'operation_id' => $operation,
                'platform_admin_id' => $admin->id,
            ]);

            TenantPlan::query()->updateOrCreate(['tenant_id' => $tenant->id], [
                'plan_id' => $plan->id,
                'starts_at' => $current?->starts_at ?? $today,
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
                ...($openEnded ? ['open_ended' => true] : []),
                'ends_at' => $newEnd?->toDateString(),
                'from' => $from->value,
                'to' => TenantStatus::Active->value,
            ], $admin);

            return $payment;
        });
    }

    /**
     * The day of the month the periods are counted from. A period that
     * continues the last paid one keeps that one's day (so Jan 31 → Feb 28 →
     * Mar 31, not Mar 28); one that starts afresh (another plan, a lapse, a
     * first payment) counts from the day it starts.
     */
    private function anchorDay(Tenant $tenant, Plan $plan, CarbonInterface $startsOn, bool $continues): int
    {
        if ($continues) {
            $last = TenantPayment::query()->counted()->where('tenant_id', $tenant->id)->where('plan_id', $plan->id)->latest('id')->first();

            // A payment recorded before the anchor was kept counted from the day its period started.
            if ($last !== null && $last->period_ends_on?->isSameDay($startsOn)) {
                return (int) ($last->anchor_day ?? $last->period_starts_on->day);
            }
        }

        return $startsOn->day;
    }

    /** The end of a period of `months` from `startsOn`, on the anchor day or the last day of a shorter month. */
    private function periodEnd(CarbonInterface $startsOn, int $months, int $anchorDay): Carbon
    {
        $end = Carbon::parse($startsOn)->startOfDay()->day(1)->addMonthsNoOverflow($months);

        return $end->day(min($anchorDay, $end->daysInMonth));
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
                // Suspended again since it was, not since now: the archive's count goes on.
                $tenant->forceFill(['status' => $status, 'suspended_at' => $previous['suspended_at'] ?? null])->save();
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
            // Up to the next month's first day, not the last one: SQLite keeps a time with the date, which would drop the last day.
            ->where('paid_on', '>=', $month->copy()->startOfMonth()->toDateString())
            ->where('paid_on', '<', $month->copy()->startOfMonth()->addMonth()->toDateString())
            ->toBase()->selectRaw('currency, sum(amount) as total')->groupBy('currency')->orderBy('currency')
            ->pluck('total', 'currency')->map(fn (mixed $total): string => Money::amount((string) $total))->all();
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
