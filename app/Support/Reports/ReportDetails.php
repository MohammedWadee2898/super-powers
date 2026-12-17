<?php

namespace App\Support\Reports;

use App\Enums\CashBoxType;
use App\Models\Branch;
use App\Models\CashBox;
use App\Models\CashBoxPayment;
use App\Models\Closing;
use App\Models\Subscription;
use App\Models\SubscriptionTransaction;
use App\Support\Closing\ClosingPeriods;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class ReportDetails
{
    /** @param Collection<int, Branch> $branches */
    /**
     * How many days old a debt of each day is by the period's end, worked
     * out once per day while the debts are aged.
     *
     * @var array<string, int>
     */
    private array $daysOld = [];

    public function __construct(private Collection $branches, private CarbonImmutable $from, private CarbonImmutable $to) {}

    /**
     * Historical balances use every signed line; payments settle the oldest
     * charges first. Balances are summed in the database, and lines are
     * loaded only for the subscriptions that owe, the only ones aged.
     *
     * @return array<string, mixed>
     */
    public function debts(): array
    {
        $rows = [];
        $credit = 0;
        $creditCount = 0;
        foreach ($this->branches as $branch) {
            $periods = ClosingPeriods::for($branch);
            $end = $periods->dayEnd($this->to)->utc();
            $standing = fn (Builder $lines): Builder => $lines->where('created_at', '<', $end)
                ->where(fn (Builder $kept): Builder => $kept->whereNull('cancelled_at')->orWhere('cancelled_at', '>=', $end));
            Subscription::query()->where('branch_id', $branch->id)->orderBy('id')->chunkById(500, function (Collection $subscriptions) use (&$rows, &$credit, &$creditCount, $branch, $periods, $end, $standing): void {
                $balances = SubscriptionTransaction::query()->whereIn('subscription_id', $subscriptions->pluck('id')->all())
                    ->where('created_at', '<', $end)->groupBy('subscription_id')
                    ->selectRaw('subscription_id, SUM(amount) as balance')->pluck('balance', 'subscription_id')
                    ->map(fn (mixed $sum): int => (int) round((float) $sum * 100));
                $owing = $balances->filter(fn (int $balance): bool => $balance > 0)->keys()->all();
                // Only what the aging reads, as plain rows: the standing charges, newest first, and each debtor's last standing payment.
                $charges = $standing(SubscriptionTransaction::query()->whereIn('subscription_id', $owing))
                    ->whereNull('reverses_id')->whereNotIn('type', SubscriptionTransaction::REVERSAL_TYPES)->where('amount', '>', 0)
                    ->orderByDesc('created_at')->orderByDesc('id')->toBase()
                    ->get(['subscription_id', 'amount', 'created_at'])->groupBy('subscription_id');
                $lastPayments = $standing(SubscriptionTransaction::query()->whereIn('subscription_id', $owing))
                    ->where('type', SubscriptionTransaction::TYPE_PAYMENT)->groupBy('subscription_id')->toBase()
                    ->selectRaw('subscription_id, max(created_at) as paid_at')->pluck('paid_at', 'subscription_id');
                foreach ($subscriptions as $subscription) {
                    $balance = $balances->get($subscription->id, 0);
                    if ($balance <= 0) {
                        $credit += $balance;
                        $creditCount += $balance < 0 ? 1 : 0;

                        continue;
                    }
                    ['buckets' => $buckets, 'oldestDays' => $oldestDays] = DebtAging::split(
                        $balance,
                        (function () use ($charges, $subscription, $periods): Generator {
                            foreach ($charges->get($subscription->id, []) as $line) {
                                yield ['day' => $periods->dayOf($line->created_at), 'cents' => (int) round((float) $line->amount * 100)];
                            }
                        })(),
                        fn (string $day): int => $this->daysOld[$day] ??= max(0, (int) ClosingPeriods::date($day)->diffInDays($this->to)),
                    );
                    $paidAt = $lastPayments->get($subscription->id);
                    $rows[] = [
                        'id' => $subscription->id, 'name' => $subscription->displayName(), 'accountNumber' => $subscription->account_number,
                        'branchName' => $branch->name, 'balance' => $balance, 'buckets' => $buckets,
                        'oldestDays' => $oldestDays, 'lastPaymentDate' => $paidAt ? $periods->dayOf($paidAt) : null,
                    ];
                }
            });
        }
        // Summed as whole cents, then written as money once.
        usort($rows, fn (array $first, array $second): int => $second['balance'] <=> $first['balance']);
        $owed = array_sum(array_column($rows, 'balance'));
        $bucketTotals = array_map(fn (string $key): int => array_sum(array_column(array_column($rows, 'buckets'), $key)), array_combine(array_keys(DebtAging::BUCKET_LABELS), array_keys(DebtAging::BUCKET_LABELS)));
        $topTen = array_sum(array_column(array_slice($rows, 0, 10), 'balance'));
        $rows = collect($rows)->map(fn (array $row): array => [...$row, 'balance' => Closing::money($row['balance']), 'buckets' => array_map(fn (int $amount): string => Closing::money($amount), $row['buckets'])]);

        return [
            'rows' => $rows, 'asOf' => $this->to->toDateString(), 'count' => $rows->count(), 'bucketLabels' => array_map(fn (string $label): string => __($label), DebtAging::BUCKET_LABELS),
            'total' => Closing::money($owed),
            'credit' => Closing::money($credit), 'creditCount' => $creditCount,
            // How much of what is owed sits with the ten largest debtors.
            'topTenShare' => $owed > 0 ? (int) round($topTen / $owed * 100) : 0,
            'buckets' => collect(DebtAging::BUCKET_LABELS)->map(fn (string $label, string $key): array => ['key' => $key, 'label' => __($label), 'total' => Closing::money($bucketTotals[$key])])->values(),
        ];
    }

    /**
     * Recorded box entries by currency, without treating a handover as fresh
     * income. Only boxes open at some point in the period are listed: one
     * closed and received before the period began belongs to an earlier one.
     * `byStatus` totals them by where the box stands at the period's end:
     * still open, closed without the branch confirming it, or confirmed.
     *
     * @return array<string, mixed>
     */
    public function boxes(): array
    {
        $rows = collect();
        foreach ($this->branches as $branch) {
            [$start, $end] = ClosingPeriods::for($branch)->utcRange($this->from, $this->to);
            $boxes = CashBox::query()->where('branch_id', $branch->id)->where('opened_at', '<', $end)
                ->where(fn (Builder $query) => $query->whereNull('closed_at')->orWhere('closed_at', '>=', $start)->orWhere('received_at', '>=', $start))
                ->with(['user:id,name', 'payments' => function (HasMany $query) use ($end): void {
                    $query->where('occurred_at', '<', $end);
                }, 'payments.transaction:id,cancelled_at'])
                ->orderByDesc('opened_at')->orderByDesc('id')->get();
            foreach ($boxes as $box) {
                $payments = $box->payments->filter(fn (CashBoxPayment $entry): bool => $entry->transaction !== null && ($entry->transaction->cancelled_at === null || $entry->transaction->cancelled_at->greaterThanOrEqualTo($end)));
                $closed = $box->closed_at !== null && $box->closed_at->lessThan($end);
                $received = $box->received_at !== null && $box->received_at->lessThan($end);
                foreach ($payments->groupBy('currency') as $currency => $entries) {
                    $rows->push([
                        'id' => $box->id.'-'.$currency, 'boxId' => $box->id, 'number' => $box->number, 'collector' => $box->user?->name,
                        'branchName' => $branch->name, 'type' => __($box->type->label()), 'typeKey' => $box->type->value, 'currency' => $currency, 'count' => $entries->count(),
                        'amount' => Closing::money($entries->sum(fn (CashBoxPayment $entry): int => Closing::cents($entry->amount))),
                        'status' => $received ? __('Received box') : ($closed ? __('Closed') : __('Open')), 'openedAt' => DailySeries::localDate($box->opened_at),
                    ]);
                }
            }
        }

        $shekels = $rows->where('currency', 'ILS');

        return [
            'asOf' => $this->to->toDateString(),
            'rows' => $rows->values(),
            // The shekel entries by type of box and where the box stands, for the report's pivot.
            'byType' => collect(CashBoxType::cases())->map(fn (CashBoxType $type): array => [
                'type' => $type->value, 'label' => __($type->label()),
                'stages' => collect([__('Open'), __('Closed'), __('Received box')])->map(fn (string $status): array => [
                    'status' => $status,
                    'boxes' => $shekels->where('typeKey', $type->value)->where('status', $status)->unique('boxId')->count(),
                    'amount' => Closing::money($shekels->where('typeKey', $type->value)->where('status', $status)->sum(fn (array $row): int => Closing::cents($row['amount']))),
                ])->all(),
            ])->all(),
            'byStatus' => collect([__('Open'), __('Closed'), __('Received box')])->map(fn (string $status): array => [
                'status' => $status,
                'boxes' => $rows->where('status', $status)->unique('boxId')->count(),
                'currencies' => $rows->where('status', $status)->groupBy('currency')
                    ->map(fn (Collection $entries, string $currency): array => ['currency' => $currency, 'amount' => Closing::money($entries->sum(fn (array $row): int => Closing::cents($row['amount'])))])
                    ->sortByDesc(fn (array $total): bool => $total['currency'] === 'ILS')->values()->all(),
            ])->all(),
        ];
    }
}
