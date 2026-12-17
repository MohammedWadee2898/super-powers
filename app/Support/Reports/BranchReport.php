<?php

namespace App\Support\Reports;

use App\Enums\Currency;
use App\Enums\MeterReadingStatus;
use App\Enums\PaymentMethod;
use App\Models\Branch;
use App\Models\Closing;
use App\Models\MeterReading;
use App\Models\SubscriptionTransaction;
use App\Models\User;
use App\Support\Closing\ClosingPeriods;
use App\Support\Ledger\LinePresenter;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What moved through one branch, or several, between two business days
 * (by each branch's stored business-day cut-off): what the subscriptions owed at the start, what
 * was charged, paid, discounted and cleared, what was cancelled, and what
 * they owe at the end — which always adds up, since it is the same lines
 * summed both ways. Also where the payments came in (cash drawer, bank,
 * currency, collector), the readings entered.
 *
 * A line counts under its own type on the business day it was recorded,
 * unless it was cancelled before that day ended: then it, like every
 * reversal, counts as a correction on its own day. So a period is always
 * the sum of its days, and a past day's figures never change when a line
 * is cancelled later — the cancellation shows on the day it was made.
 * Amounts are worked out in cents.
 *
 * Every line belongs to the branch it was recorded in
 * (`subscription_transactions.branch_id`), not to the subscription's current
 * branch: a subscriber moved to another branch leaves its past lines, its
 * opening balance and its box entries where they were, and the new branch
 * gets only what is recorded after the move. Who owes now (the debts and
 * receivables lists) follows the subscription's current branch instead.
 */
class BranchReport
{
    /**
     * The types that are neither a charge nor a payment: given off what a
     * subscription owes.
     */
    private const DISCOUNT_TYPES = [
        SubscriptionTransaction::TYPE_DISCOUNT,
        SubscriptionTransaction::TYPE_READING_DISCOUNT,
        SubscriptionTransaction::TYPE_CLEARING,
    ];

    /**
     * The lines of the period, read once.
     *
     * @var Collection<int, object>|null
     */
    private ?Collection $rows = null;

    /**
     * When each of the period's days ends, by branch (dayEnds()).
     *
     * @var array<int, array<string, string>>
     */
    private array $dayEnds = [];

    /**
     * The period's lines by branch, for only().
     *
     * @var Collection<int, Collection<int, object>>|null
     */
    private ?Collection $byBranch = null;

    /**
     * @param  Collection<int, Branch>  $branches
     */
    public function __construct(
        private Collection $branches,
        private CarbonImmutable $from,
        private CarbonImmutable $to,
    ) {}

    /**
     * The period's account lines of the branches' subscriptions, unordered,
     * narrowed to one kind: payments, charges, discounts (discounts and
     * clearings), corrections (cancelled lines and reversals), or all.
     *
     * @return Builder<SubscriptionTransaction>
     */
    public function lines(string $kind = 'all'): Builder
    {
        return $this->withinPeriod(
            SubscriptionTransaction::query(),
            'subscription_transactions.created_at',
            fn (Builder $query, array $branchIds): Builder => $query->whereIn('subscription_transactions.branch_id', $branchIds),
        )
            ->when($kind === 'payments', fn (Builder $query) => $query->where('subscription_transactions.type', SubscriptionTransaction::TYPE_PAYMENT))
            ->when($kind === 'charges', fn (Builder $query) => $query
                ->whereNotIn('subscription_transactions.type', [...SubscriptionTransaction::CREDIT_TYPES, ...SubscriptionTransaction::REVERSAL_TYPES])
                ->where(fn (Builder $side): Builder => $side->where('subscription_transactions.type', '!=', SubscriptionTransaction::TYPE_BANK_AUDIT_ADJUSTMENT)->orWhere('subscription_transactions.amount', '>=', 0)))
            ->when($kind === 'discounts', fn (Builder $query) => $query->whereIn('subscription_transactions.type', self::DISCOUNT_TYPES))
            ->when($kind === 'corrections', fn (Builder $query) => $query->where(fn (Builder $inner) => $inner->whereNotNull('subscription_transactions.cancelled_at')->orWhereNotNull('subscription_transactions.reverses_id')));
    }

    /**
     * The kinds of line the transactions list can be narrowed to.
     *
     * @return array<int, array{value: string, label: string}>
     */
    public static function kinds(): array
    {
        return [
            ['value' => 'all', 'label' => __('All transactions')],
            ['value' => 'payments', 'label' => __('Payments')],
            ['value' => 'charges', 'label' => __('Charges')],
            ['value' => 'discounts', 'label' => __('Discounts and clearings')],
            ['value' => 'corrections', 'label' => __('Cancellations')],
        ];
    }

    /**
     * The balance's flow through the period: what was owed at the start,
     * each kind of charge and credit, the corrections, and what is owed at
     * the end.
     *
     * @return array<string, mixed>
     */
    public function flow(): array
    {
        $labels = LinePresenter::typeLabels();
        $opening = $this->openingBalance();
        $charges = [];
        $credits = [];
        $corrections = ['count' => 0, 'total' => 0];

        foreach ($this->rows() as $row) {
            $cents = $row->cents;

            if ($this->isCorrection($row)) {
                // Counted once, by the line that takes another back: a cancellation, refund or reversal.
                $corrections['count'] += $row->reversals;
                $corrections['total'] += $cents;

                continue;
            }

            if (SubscriptionTransaction::isCreditLine($row->type, $row->sign)) {
                $credits[$row->type] = ['count' => ($credits[$row->type]['count'] ?? 0) + $row->lines, 'total' => ($credits[$row->type]['total'] ?? 0) - $cents];
            } else {
                $charges[$row->type] = ['count' => ($charges[$row->type]['count'] ?? 0) + $row->lines, 'total' => ($charges[$row->type]['total'] ?? 0) + $cents];
            }
        }

        $list = fn (array $totals, array $order): array => collect($totals)
            ->sortBy(fn (array $total, string $type): int => array_search($type, $order, true) === false ? PHP_INT_MAX : array_search($type, $order, true))
            ->map(fn (array $total, string $type): array => ['type' => $type, 'label' => $labels[$type] ?? $type, 'count' => $total['count'], 'total' => Closing::money($total['total'])])
            ->values()
            ->all();
        $chargesTotal = array_sum(array_column($charges, 'total'));
        $creditsTotal = array_sum(array_column($credits, 'total'));
        $closing = $opening + $chargesTotal - $creditsTotal + $corrections['total'];

        return [
            'opening' => Closing::money($opening),
            'charges' => $list($charges, array_keys($labels)),
            'chargesTotal' => Closing::money($chargesTotal),
            'credits' => $list($credits, SubscriptionTransaction::CREDIT_TYPES),
            'creditsTotal' => Closing::money($creditsTotal),
            'corrections' => ['count' => $corrections['count'], 'total' => Closing::money($corrections['total'])],
            'closing' => Closing::money($closing),
            'change' => Closing::money($closing - $opening),
        ];
    }

    /**
     * Where the period's standing payments came in: in all, by receiving
     * account (the cash drawer, each bank or wallet), by currency, and by
     * who collected them.
     *
     * @return array<string, mixed>
     */
    public function collections(bool $includeReceipts = true): array
    {
        $payments = $this->rows()
            ->filter(fn (object $row): bool => $row->type === SubscriptionTransaction::TYPE_PAYMENT && ! $row->isCorrection);
        $collectors = User::query()->whereKey($payments->pluck('recorded_by')->filter()->unique()->values())->pluck('name', 'id');
        $group = fn (Collection $rows): array => ['count' => $rows->sum('lines'), 'total' => Closing::money($rows->sum('paid'))];

        return [
            'count' => $payments->sum('lines'),
            ...($includeReceipts ? ['receipts' => $this->receipts()] : []),
            'total' => Closing::money($payments->sum('paid')),
            'cash' => Closing::money($payments->where('isCash', true)->sum('paid')),
            'nonCash' => Closing::money($payments->where('isCash', false)->sum('paid')),
            'accounts' => $payments
                ->groupBy(fn (object $payment): string => $payment->isCash ? 'cash' : ($payment->bank_name ?: $this->methodLabel($payment->payment_method)))
                ->map(fn (Collection $rows, string $account): array => ['key' => $account, 'label' => $account === 'cash' ? __('Cash box') : $account, ...$group($rows)])
                ->sortByDesc(fn (array $account): array => [$account['key'] === 'cash', Closing::cents($account['total'])])
                ->values()
                ->all(),
            'currencies' => $payments
                ->groupBy(fn (object $payment): string => $payment->currency ?: Currency::Shekel->value)
                ->map(fn (Collection $rows, string $currency): array => [
                    'currency' => $currency,
                    'label' => __(Currency::tryFrom($currency)?->label() ?? $currency),
                    ...$group($rows),
                    'amount' => Closing::money($rows->sum('currencyCents')),
                ])
                ->sortByDesc(fn (array $currency): int => Closing::cents($currency['total']))
                ->values()
                ->all(),
            'collectors' => $payments
                ->groupBy(fn (object $payment): string => (string) $payment->recorded_by)
                ->map(fn (Collection $rows, string $userId): array => [
                    'name' => $collectors[$userId] ?? __('Unknown'),
                    ...$group($rows),
                    'cash' => Closing::money($rows->where('isCash', true)->sum('paid')),
                ])
                ->sortByDesc(fn (array $collector): int => Closing::cents($collector['total']))
                ->values()
                ->all(),
        ];
    }

    /**
     * Latest settlement of the period's surviving payments, independent of the
     * historical ledger, summed in one query. Cash counts as confirmed only
     * once a person received its box (`received_at`), as the boxes section
     * reads it: a box sealed automatically at the end of its week is closed,
     * not received.
     *
     * @return array<string, mixed>
     */
    private function receipts(): array
    {
        $refunds = DB::table('subscription_transactions as refunds')
            ->where('refunds.status', SubscriptionTransaction::STATUS_ACTIVE)
            ->where('refunds.type', SubscriptionTransaction::TYPE_REFUND)
            ->whereNotNull('refunds.reference_transaction_id')
            ->groupBy('refunds.reference_transaction_id')
            ->selectRaw('refunds.reference_transaction_id as payment_id, sum(refunds.amount) as refunded');
        $net = '(-subscription_transactions.amount - coalesce(refunded.refunded, 0))';
        $kept = "(case when {$net} > 0 then {$net} else 0 end)";
        $cash = "coalesce(subscription_transactions.payment_method, '') = ?";
        $posted = '(audits.id is not null and (audits.posted_at is not null or audits.adjustment_transaction_id is not null))';
        $sums = [
            'cashConfirmed' => ["{$cash} and boxes.received_at is not null", $kept],
            'cashPending' => ["{$cash} and boxes.received_at is null", $kept],
            'bankRecorded' => ["not ({$cash})", $kept],
            'bankPending' => ["not ({$cash}) and not {$posted}", $kept],
            'bankVerified' => ["not ({$cash}) and {$posted}", "{$kept} - audits.difference"],
            'shortage' => ["not ({$cash}) and {$posted} and audits.difference > 0", 'audits.difference'],
            'excess' => ["not ({$cash}) and {$posted} and audits.difference < 0", '-audits.difference'],
        ];
        $query = $this->lines('payments')->where('subscription_transactions.status', SubscriptionTransaction::STATUS_ACTIVE)->toBase()
            ->leftJoin('cash_box_payments as entries', 'entries.subscription_transaction_id', '=', 'subscription_transactions.id')
            ->leftJoin('cash_boxes as boxes', 'boxes.id', '=', 'entries.cash_box_id')
            ->leftJoin('bank_transfer_audits as audits', 'audits.cash_box_payment_id', '=', 'entries.id')
            ->leftJoinSub($refunds, 'refunded', 'refunded.payment_id', '=', 'subscription_transactions.id');
        foreach ($sums as $key => [$when, $amount]) {
            $query->selectRaw("coalesce(sum(case when {$when} then {$amount} else 0 end), 0) as {$key}", array_fill(0, substr_count($when, '?'), PaymentMethod::Cash->value));
        }
        $row = (array) $query->first();
        $totals = array_fill_keys(['cashConfirmed', 'cashPending', 'bankRecorded', 'bankPending', 'bankVerified', 'shortage', 'excess', 'confirmed', 'adjusted'], 0);
        foreach (array_keys($sums) as $key) {
            $totals[$key] = Closing::cents((string) ($row[$key] ?? $row[strtolower($key)] ?? 0));
        }
        $totals['confirmed'] = $totals['cashConfirmed'] + $totals['bankVerified'];
        $totals['adjusted'] = $totals['confirmed'] + $totals['cashPending'] + $totals['bankPending'];
        $labels = [
            'cashConfirmed' => __('Confirmed cash receipts'),
            'cashPending' => __('Cash in boxes not yet received'),
            'bankRecorded' => __('Bank transfers recorded'),
            'bankPending' => __('Bank amounts under audit'),
            'shortage' => __('Approved bank shortfalls'),
            'excess' => __('Approved bank surpluses'),
            'bankVerified' => __('Confirmed bank amounts'),
            'confirmed' => __('Net confirmed receipts'),
            'adjusted' => __('Net recorded after corrections — includes unconfirmed'),
        ];

        return [
            ...array_map(fn (int $amount): string => Closing::money($amount), $totals),
            'rows' => collect($labels)->map(fn (string $label, string $key): array => ['key' => $key, 'label' => $label, 'amount' => Closing::money($totals[$key])])->values()->all(),
            'asOf' => now()->toIso8601String(),
            'basis' => __('The period\'s standing payments as of the latest audit results when the report was prepared; includes later corrections and excludes clearings. Historical account movement stays on the date each transaction was recorded.'),
        ];
    }

    /** @return array{entered: int, consumption: float, approved: int, billed: string, pending: int} */
    public function readings(): array
    {
        $inBranches = fn (Builder $query, array $branchIds): Builder => $query->whereIn('branch_id', $branchIds);
        $entered = $this->withinPeriod(MeterReading::query(), 'created_at', $inBranches);
        $approved = $this->withinPeriod(MeterReading::query(), 'approved_at', $inBranches);

        return [
            'entered' => (clone $entered)->count(),
            'consumption' => round((float) $entered->sum('consumption'), 2),
            'approved' => (clone $approved)->count(),
            'billed' => Closing::money(Closing::cents((string) $approved->sum('amount_due'))),
            'pending' => MeterReading::query()->whereIn('branch_id', $this->branchIds())->where('status', MeterReadingStatus::Pending)->count(),
        ];
    }

    /**
     * One row per day: what was charged, paid, discounted and corrected,
     * what the subscriptions owed at the end of it.
     *
     * @return array<int, array<string, mixed>>
     */
    public function days(): array
    {
        $byDay = $this->rows()->groupBy('day');
        $balance = $this->openingBalance();
        $days = [];

        foreach (ClosingPeriods::days($this->from, $this->to) as $day) {
            $totals = ['charges' => 0, 'payments' => 0, 'discounts' => 0, 'corrections' => 0];

            foreach ($byDay->get($day, collect()) as $row) {
                $cents = $row->cents;
                $key = match (true) {
                    $this->isCorrection($row) => 'corrections',
                    $row->type === SubscriptionTransaction::TYPE_PAYMENT
                        || ($row->type === SubscriptionTransaction::TYPE_BANK_AUDIT_ADJUSTMENT && SubscriptionTransaction::isCreditLine($row->type, $row->sign)) => 'payments',
                    // Any other credit, such as an opening balance in the subscription's favour, is given off what they owe as a discount is.
                    in_array($row->type, self::DISCOUNT_TYPES, true) || SubscriptionTransaction::isCreditLine($row->type, $row->sign) => 'discounts',
                    default => 'charges',
                };
                $totals[$key] += $key === 'payments' || $key === 'discounts' ? -$cents : $cents;
                $balance += $cents;
            }

            $days[] = [
                'day' => $day,
                ...array_map(fn (int $cents): string => Closing::money($cents), $totals),
                'lines' => $byDay->get($day, collect())->sum('lines'),
                'balance' => Closing::money($balance),
            ];
        }

        return $days;
    }

    /**
     * What the branches' subscriptions owed when the period started: every
     * line recorded before it, cancelled or not, since a cancellation's
     * reversal takes its amount back off when it is recorded. Kept in the
     * cache until a line before the period changes (ReportCache::HISTORY).
     */
    private function openingBalance(): int
    {
        return array_sum(array_map(
            fn (array $window): int => ReportCache::remember(
                ReportCache::HISTORY,
                // "by-recorded-branch": balances cached before lines followed their recorded branch are never read again.
                'opening-by-recorded-branch:'.implode(',', $window['branchIds']).':'.$window['start']->toIso8601String(),
                null,
                fn (): int => Closing::cents((string) SubscriptionTransaction::query()
                    ->whereIn('subscription_transactions.branch_id', $window['branchIds'])
                    ->where('subscription_transactions.created_at', '<', $window['start'])
                    ->sum('amount')),
            ),
            $this->windows(),
        ));
    }

    /**
     * Whether a line counts as a correction rather than under its type: a
     * reversal, or a line cancelled before the day it was recorded on ended.
     * Worked out once per line when the lines are read (rows()).
     */
    private function isCorrection(object $row): bool
    {
        return $row->isCorrection;
    }

    /**
     * The period's lines summed in the database by branch, business day (by
     * the branch's cut-off), type, whether they count as a correction, side,
     * payment method, bank, currency and who recorded them: a few thousand
     * groups for a quarter, however many lines it holds, so the report's
     * memory does not grow with the company. Each group carries how many
     * lines it sums (`lines`), their total in cents (`cents`; `paid` for a
     * payment, which is stored negative), the amount in their own currency
     * (`currencyCents`) and how many of them reverse another (`reversals`).
     *
     * @return Collection<int, object>
     */
    private function rows(): Collection
    {
        if ($this->rows !== null) {
            return $this->rows;
        }

        [$day, $dayBindings] = $this->byDayEnd('subscription_transactions.created_at', fn (string $day, string $end): string => $day);
        [$end, $endBindings] = $this->byDayEnd('subscription_transactions.created_at', fn (string $day, string $end): string => $end);
        $lines = $this->lines()->toBase()
            ->select(['subscription_transactions.branch_id', 'subscription_transactions.type', 'payment_method', 'bank_name', 'currency', 'recorded_by', 'subscription_transactions.amount', 'currency_amount', 'reverses_id'])
            ->selectRaw("{$day} as business_day", $dayBindings)
            ->selectRaw("case when reverses_id is not null then 1 when subscription_transactions.cancelled_at is not null and subscription_transactions.cancelled_at < {$end} then 1 else 0 end as is_correction", $endBindings)
            ->selectRaw('case when subscription_transactions.amount < 0 then 1 else 0 end as is_negative');
        $groups = ['branch_id', 'business_day', 'type', 'is_correction', 'is_negative', 'payment_method', 'bank_name', 'currency', 'recorded_by'];

        return $this->rows = DB::query()->fromSub($lines, 'period_lines')
            ->select($groups)
            ->selectRaw('count(*) as line_count, sum(amount) as total, sum(coalesce(currency_amount, -amount)) as currency_total, sum(case when reverses_id is not null then 1 else 0 end) as reversal_count')
            ->groupBy($groups)
            ->get()
            ->map(fn (object $group): object => (object) [
                'branch_id' => (int) $group->branch_id,
                'day' => $group->business_day,
                'type' => $group->type,
                'isCorrection' => (bool) $group->is_correction,
                // The sign the group's lines share, for the types whose side it decides.
                'sign' => $group->is_negative ? '-1' : '1',
                'payment_method' => $group->payment_method,
                'bank_name' => $group->bank_name,
                'currency' => $group->currency,
                'recorded_by' => $group->recorded_by,
                'lines' => (int) $group->line_count,
                'cents' => self::cents($group->total),
                // A payment's amount is stored negative (له); `paid` is what came in.
                'paid' => -self::cents($group->total),
                'currencyCents' => self::cents($group->currency_total),
                'reversals' => (int) $group->reversal_count,
                'isCash' => $group->payment_method === PaymentMethod::Cash->value,
            ]);
    }

    /**
     * A SQL expression that picks, for a stored UTC moment, the value of the
     * first day of the period that ends after it, by each branch's cut-off:
     * `$value` gives that day's value from the day and its end (UTC text).
     *
     * @param  Closure(string, string): string  $value
     * @return array{0: string, 1: array<int, mixed>}
     */
    private function byDayEnd(string $column, Closure $value): array
    {
        $sql = 'case';
        $bindings = [];
        foreach ($this->windows() as $window) {
            $ends = $this->dayEnds((int) $window['branchIds'][0]);
            [$search, $searchBindings] = self::firstEndAfter($column, array_keys($ends), array_values($ends), $value);
            $sql .= ' when subscription_transactions.branch_id in ('.implode(', ', array_fill(0, count($window['branchIds']), '?')).') then '.$search;
            array_push($bindings, ...$window['branchIds'], ...$searchBindings);
        }

        return [$sql.' end', $bindings];
    }

    /**
     * A binary search over the days' ends, as nested CASEs, so each line is
     * compared with about seven ends rather than with every day of a quarter.
     *
     * @param  array<int, string>  $days
     * @param  array<int, string>  $ends
     * @param  Closure(string, string): string  $value
     * @return array{0: string, 1: array<int, mixed>}
     */
    private static function firstEndAfter(string $column, array $days, array $ends, Closure $value): array
    {
        if (count($days) === 1) {
            return ['?', [$value($days[0], $ends[0])]];
        }
        $middle = intdiv(count($days) - 1, 2);
        [$before, $beforeBindings] = self::firstEndAfter($column, array_slice($days, 0, $middle + 1), array_slice($ends, 0, $middle + 1), $value);
        [$after, $afterBindings] = self::firstEndAfter($column, array_slice($days, $middle + 1), array_slice($ends, $middle + 1), $value);

        return ["(case when {$column} < ? then {$before} else {$after} end)", [$ends[$middle], ...$beforeBindings, ...$afterBindings]];
    }

    /**
     * The same report for one of its branches, from the lines already read.
     */
    public function only(Branch $branch): self
    {
        $report = new self(collect([$branch]), $this->from, $this->to);
        $this->byBranch ??= $this->rows()->groupBy(fn (object $row): int => (int) $row->branch_id);
        $report->rows = $this->byBranch->get($branch->id, collect())->values();
        $report->dayEnds = $this->dayEnds;

        return $report;
    }

    /**
     * When each day of the period ends for the branch, as UTC text
     * (Y-m-d H:i:s), by day, in order.
     *
     * @return array<string, string>
     */
    private function dayEnds(int $branchId): array
    {
        if (! isset($this->dayEnds[$branchId])) {
            $periods = ClosingPeriods::for($branchId);
            $this->dayEnds[$branchId] = [];
            foreach (ClosingPeriods::days($this->from, $this->to) as $day) {
                $this->dayEnds[$branchId][$day] = $periods->dayEnd($day)->utc()->format('Y-m-d H:i:s');
            }
        }

        return $this->dayEnds[$branchId];
    }

    /**
     * A stored amount (at most two decimals, well inside a float's exact
     * range) in cents, without the decimal library Closing::cents uses: the
     * report converts every line of the period.
     */
    private static function cents(string|int|float $amount): int
    {
        return (int) round((float) $amount * 100);
    }

    /**
     * @return array<int, int>
     */
    private function branchIds(): array
    {
        return $this->branches->pluck('id')->all();
    }

    /**
     * The period as UTC moments, for each group of the branches that close
     * their day at the same time: one, unless their cut-offs differ.
     *
     * @return array<int, array{branchIds: array<int, int>, start: CarbonImmutable, end: CarbonImmutable}>
     */
    private function windows(): array
    {
        return $this->branches
            ->groupBy(fn (Branch $branch): string => ClosingPeriods::for($branch)->cutoff())
            ->map(function (Collection $group): array {
                [$start, $end] = ClosingPeriods::for($group->first())->utcRange($this->from, $this->to);

                return ['branchIds' => $group->pluck('id')->all(), 'start' => $start, 'end' => $end];
            })
            ->values()
            ->all();
    }

    /**
     * Narrow the query to the rows dated within the period, each branch by
     * its own cut-off: `$inBranches` limits it to the branches of a window.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @param  Closure(Builder<TModel>, array<int, int>): Builder<TModel>  $inBranches
     * @return Builder<TModel>
     */
    private function withinPeriod(Builder $query, string $column, Closure $inBranches): Builder
    {
        $windows = $this->windows();

        if ($windows === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $query) use ($windows, $column, $inBranches): void {
            foreach ($windows as $window) {
                $query->orWhere(fn (Builder $inWindow): Builder => $inBranches($inWindow, $window['branchIds'])
                    ->where($column, '>=', $window['start'])
                    ->where($column, '<', $window['end']));
            }
        });
    }

    private function methodLabel(?string $method): string
    {
        $method = $method === null ? null : PaymentMethod::tryFrom($method);

        return $method === null ? __('Other') : __($method->label());
    }
}
