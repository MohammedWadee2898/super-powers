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
        $rows = collect();
        $credit = 0;
        $creditCount = 0;
        foreach ($this->branches as $branch) {
            $periods = ClosingPeriods::for($branch);
            $end = $periods->dayEnd($this->to)->utc();
            $endText = $end->format('Y-m-d H:i:s');
            Subscription::query()->where('branch_id', $branch->id)->orderBy('id')->chunkById(500, function (Collection $subscriptions) use (&$rows, &$credit, &$creditCount, $branch, $periods, $end, $endText): void {
                $balances = SubscriptionTransaction::query()->whereIn('subscription_id', $subscriptions->pluck('id')->all())
                    ->where('created_at', '<', $end)->groupBy('subscription_id')
                    ->selectRaw('subscription_id, SUM(amount) as balance')->pluck('balance', 'subscription_id')
                    ->map(fn (mixed $sum): int => Closing::cents((string) $sum));
                // Plain rows, not models: a quarter's lines of every debtor are read here.
                $lines = SubscriptionTransaction::query()->whereIn('subscription_id', $balances->filter(fn (int $balance): bool => $balance > 0)->keys()->all())
                    ->where('created_at', '<', $end)->orderByDesc('created_at')->orderByDesc('id')->toBase()
                    ->get(['subscription_id', 'type', 'amount', 'created_at', 'cancelled_at', 'reverses_id'])->groupBy('subscription_id');
                foreach ($subscriptions as $subscription) {
                    $balance = $balances->get($subscription->id, 0);
                    if ($balance <= 0) {
                        $credit += $balance;
                        $creditCount += $balance < 0 ? 1 : 0;

                        continue;
                    }
                    $standing = $lines->get($subscription->id, collect())
                        ->filter(fn (object $line): bool => $line->cancelled_at === null || substr($line->cancelled_at, 0, 19) >= $endText);
                    $lastPayment = $standing->first(fn (object $line): bool => $line->type === SubscriptionTransaction::TYPE_PAYMENT);
                    $lastPayment = $lastPayment ? $periods->dayOf($lastPayment->created_at) : null;
                    ['buckets' => $buckets, 'oldestDays' => $oldestDays] = DebtAging::split(
                        $balance,
                        $standing->lazy()
                            ->filter(fn (object $line): bool => $line->reverses_id === null && ! in_array($line->type, SubscriptionTransaction::REVERSAL_TYPES, true) && (float) $line->amount > 0)
                            ->map(fn (object $line): array => ['day' => $periods->dayOf($line->created_at), 'cents' => (int) round((float) $line->amount * 100)]),
                        fn (string $day): int => $this->daysOld[$day] ??= max(0, (int) ClosingPeriods::date($day)->diffInDays($this->to)),
                    );
                    $rows->push([
                        'id' => $subscription->id, 'name' => $subscription->displayName(), 'accountNumber' => $subscription->account_number,
                        'branchName' => $branch->name, 'balance' => Closing::money($balance),
                        'buckets' => array_map(fn (int $amount): string => Closing::money($amount), $buckets),
                        'oldestDays' => $oldestDays, 'lastPaymentDate' => $lastPayment,
                    ]);
                }
            });
        }
        $rows = $rows->sortByDesc(fn (array $row): int => Closing::cents($row['balance']))->values();
        $owed = $rows->sum(fn (array $row): int => Closing::cents($row['balance']));

        return [
            'rows' => $rows, 'asOf' => $this->to->toDateString(), 'count' => $rows->count(), 'bucketLabels' => array_map(fn (string $label): string => __($label), DebtAging::BUCKET_LABELS),
            'total' => Closing::money($rows->sum(fn (array $row): int => Closing::cents($row['balance']))),
            'credit' => Closing::money($credit), 'creditCount' => $creditCount,
            // How much of what is owed sits with the ten largest debtors.
            'topTenShare' => $owed > 0 ? (int) round($rows->take(10)->sum(fn (array $row): int => Closing::cents($row['balance'])) / $owed * 100) : 0,
            'buckets' => collect(DebtAging::BUCKET_LABELS)->map(fn (string $label, string $key): array => ['key' => $key, 'label' => __($label), 'total' => Closing::money($rows->sum(fn (array $row): int => Closing::cents($row['buckets'][$key])))])->values(),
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
