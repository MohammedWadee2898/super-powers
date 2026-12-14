<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\BranchPerformanceController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\TransactionAuditController;
use App\Http\Requests\Api\V2\ListReceivablesRequest;
use App\Http\Requests\Api\V2\ListTransactionAuditRequest;
use App\Http\Requests\Api\V2\ViewLedgerRequest;
use App\Http\Requests\ViewFinancialReportRequest;
use App\Models\Branch;
use App\Models\Closing;
use App\Models\SubscriptionTransaction;
use App\Support\Api\Paginated;
use App\Support\Api\SnakeKeys;
use App\Support\Ledger\LedgerPage;
use App\Support\Ledger\TransactionAuditPage;
use App\Support\Reports\BranchPerformancePage;
use App\Support\Reports\BranchReport;
use App\Support\Reports\DailySeries;
use App\Support\Reports\DebtAging;
use App\Support\Reports\FinancialReportAccess;
use App\Support\Reports\FinancialReportPage;
use App\Support\Reports\ReceivablesPage;
use App\Support\Reports\ReportPeriod;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;

/**
 * The management reports, for reading on the phone: the same Form
 * Requests, Policies and report builders as the website's pages, in API
 * v2's shapes. Exports and printing stay on the website.
 */
class ReportController extends Controller
{
    public function ledger(ViewLedgerRequest $request): JsonResponse
    {
        $actor = $request->user();
        $validated = $request->validated();
        $dateBasis = $validated['date_basis'] ?? 'recorded';
        [$from, $until] = LedgerPage::dateWindow($request, LedgerPage::period($request));
        $ledger = LedgerPage::filteredLedger($request, $actor);
        $inPeriod = fn () => LedgerPage::dateFiltered(clone $ledger, $from, $until, $dateBasis);
        $page = LedgerPage::sortEntries($inPeriod()->with(['subscription.branch', 'recordedBy', 'splitPayment']), $request)->paginate(Paginated::perPage($validated));

        return response()->json(Paginated::body($page, SnakeKeys::of($page->getCollection()->map(fn (SubscriptionTransaction $line): array => LedgerPage::row($line))->all()), [
            'period' => LedgerPage::period($request),
            'date_basis' => $dateBasis,
            'date_range' => [
                'from' => $from?->setTimezone(config('app.business_timezone'))->toDateString(),
                'to' => $until->setTimezone(config('app.business_timezone'))->subDay()->toDateString(),
            ],
            'totals' => SnakeKeys::of(LedgerPage::ledgerTotals($inPeriod())),
            'opening_balance' => LedgerPage::openingBalance(clone $ledger, $from, $dateBasis),
        ]));
    }

    public function receivables(ListReceivablesRequest $request): JsonResponse
    {
        $actor = $request->user();
        $validated = $request->validated();
        $subscriptions = ReceivablesPage::filteredSubscriptions($request, $actor);
        $debtors = ReceivablesPage::withAgeFilter((new DebtAging(DailySeries::today()))->debtors(clone $subscriptions), $request);
        $sorted = ReceivablesPage::sortDebtors($debtors, $request);
        $perPage = Paginated::perPage($validated);
        $current = (int) ($validated['page'] ?? 1);
        $page = new LengthAwarePaginator($sorted->forPage($current, $perPage)->values(), $sorted->count(), $perPage, $current);
        $summary = ReceivablesPage::summary($debtors);
        $collection = ReceivablesPage::collection($subscriptions, (int) $debtors->sum('balance'));
        $money = fn (float|int $shekels): string => Closing::money((int) round($shekels * 100));

        return response()->json(Paginated::body($page, $page->getCollection()->map(fn (array $debtor): array => [
            'subscription_id' => $debtor['subscription']->id,
            'full_name' => $debtor['subscription']->displayName(),
            'account_number' => $debtor['subscription']->account_number,
            'phone' => $debtor['subscription']->contactPhone(),
            'status' => $debtor['subscription']->status->value,
            'status_label' => __($debtor['subscription']->status->label()),
            'branch_name' => $debtor['subscription']->branch->name,
            'balance' => Closing::money($debtor['balance']),
            'buckets' => array_map(fn (int $cents): string => Closing::money($cents), $debtor['buckets']),
            'oldest_unpaid_on' => $debtor['oldestDate'],
            'oldest_days' => $debtor['oldestDays'],
            'last_payment_on' => $debtor['lastPaymentDate'],
            'last_payment_days' => $debtor['lastPaymentDays'],
        ])->all(), [
            'summary' => [
                'total' => $money($summary['total']), 'count' => $summary['count'], 'average' => $money($summary['average']), 'largest' => $money($summary['largest']),
            ],
            'buckets' => collect(DebtAging::BUCKET_LABELS)->map(fn (string $label, string $key): array => [
                'key' => $key, 'label' => __($label), 'amount' => $money($summary['buckets'][$key]['amount']),
                'count' => $summary['buckets'][$key]['count'], 'share' => $summary['buckets'][$key]['share'],
            ])->values()->all(),
            'collection' => [
                'charged_30' => $money($collection['charged30']), 'collected_30' => $money($collection['collected30']),
                'collection_rate' => $collection['collectionRate'], 'dso' => $collection['dso'],
            ],
        ]));
    }

    public function transactionAudit(ListTransactionAuditRequest $request): JsonResponse
    {
        $actor = $request->user();
        $validated = $request->validated();
        $days = TransactionAuditController::PERIODS[TransactionAuditPage::period($request)];
        $from = $days ? DailySeries::startOfDay($days - 1) : null;
        $inPeriod = fn (): QueryBuilder => TransactionAuditPage::filteredEvents($request, $actor)
            ->when($from, fn (QueryBuilder $query) => $query->where('happened_at', '>=', $from));
        $page = $inPeriod()
            ->when($validated['kind'] ?? null, fn (QueryBuilder $query, string $kind) => $query->where('kind', $kind))
            ->orderByDesc('happened_at')->orderByDesc('event_id')
            ->paginate(Paginated::perPage($validated));

        return response()->json(Paginated::body($page, SnakeKeys::of(TransactionAuditPage::rows(collect($page->items()))->all()), [
            'period' => TransactionAuditPage::period($request),
            'counts' => TransactionAuditPage::counts($inPeriod()),
            'kinds' => collect(TransactionAuditController::KINDS)->map(fn (string $label, string $key): array => ['key' => $key, 'label' => $label])->values()->all(),
            'impact_summary' => TransactionAuditPage::impactSummary(TransactionAuditPage::rows($inPeriod()->get())),
        ]));
    }

    /**
     * The financial report's overview (FinancialReportAccess::view): the
     * period's flow and collections against the period before, and each
     * branch's when it covers several.
     */
    public function summary(ViewFinancialReportRequest $request): JsonResponse
    {
        $branches = FinancialReportAccess::branches($request->user());
        ['chosen' => $chosen, 'branch' => $branch, 'from' => $from, 'to' => $to, 'today' => $today] = FinancialReportPage::filters($request, $branches);
        $report = new BranchReport($chosen, $from, $to);
        $period = ReportPeriod::describe($from, $to, null, $today, $chosen->count() === 1 ? $chosen->first() : null);
        $collections = $chosen->isEmpty() ? null : $report->collections(includeReceipts: false);

        return response()->json([
            'filters' => ['branch' => $branch, 'from' => $from->toDateString(), 'to' => $to->toDateString()],
            'branches' => $branches->map(fn (Branch $item): array => ['id' => $item->id, 'name' => $item->name])->values()->all(),
            'scope_label' => $chosen->count() === 1 ? $chosen->first()->name : 'كل الفروع',
            'period' => SnakeKeys::of($period),
            'flow' => $chosen->isEmpty() ? null : SnakeKeys::of($report->flow()),
            'collections' => SnakeKeys::of($collections),
            'comparison' => $collections === null ? null : SnakeKeys::of(FinancialReportPage::comparison($chosen, $collections, $period['comparison'])),
            'branch_summary' => $chosen->count() > 1 ? SnakeKeys::of(FinancialReportPage::branchSummary($chosen, $from, $to)) : [],
            'can_export' => FinancialReportAccess::export($request->user()),
        ]);
    }

    /**
     * Every branch ranked (the Super Admin), or `303` to the user's own branch.
     */
    public function branchPerformance(Request $request): JsonResponse
    {
        $this->authorize('viewBranchPerformance', SubscriptionTransaction::class);
        $actor = $request->user();
        if (! $actor->isSuperAdmin()) {
            abort_unless($actor->workBranchId(), 403);

            return response()->json(['branch_id' => $actor->workBranchId()], 303, ['Location' => url("/api/v2/branch-performance/{$actor->workBranchId()}")]);
        }
        $sort = $request->validate(['sort' => ['sometimes', Rule::in(array_keys(BranchPerformanceController::SORTS))]])['sort'] ?? 'revenue';

        return response()->json(['sort' => $sort, ...SnakeKeys::of(BranchPerformancePage::ranking(BranchPerformanceController::SORTS[$sort], BranchPerformanceController::SPARKLINE_DAYS))]);
    }

    public function branchPerformanceDetail(Request $request, Branch $branch): JsonResponse
    {
        $this->authorize('viewForBranch', [SubscriptionTransaction::class, $branch]);

        return response()->json([
            ...SnakeKeys::of(BranchPerformancePage::detail($branch, BranchPerformanceController::CHART_DAYS, BranchPerformanceController::LATEST_REGISTRATIONS)),
            'can_compare_branches' => $request->user()->isSuperAdmin(),
        ]);
    }
}
