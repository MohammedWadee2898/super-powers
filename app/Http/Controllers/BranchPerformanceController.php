<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\SubscriptionTransaction;
use App\Support\Reports\BranchPerformancePage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * How each branch is doing: what it charged its subscriptions (the lines
 * on their accounts, عليه), its subscriptions, and its staff's entries —
 * subscriptions registered and weekly readings entered — and when. The
 * Super Admin compares every branch; a branch's own staff go straight to
 * their branch. Read-only.
 */
class BranchPerformanceController extends Controller
{
    /**
     * The sort buttons, and the figure each one ranks branches by.
     */
    public const SORTS = [
        'revenue' => 'chargesTotal',
        'subscriptions' => 'activeSubscriptions',
        'activity' => 'weekEntries',
        'collection' => 'collectionRate',
        'debts' => 'owed',
    ];

    public const SPARKLINE_DAYS = 14;

    public const CHART_DAYS = 30;

    public const LATEST_REGISTRATIONS = 8;

    public function index(Request $request): InertiaResponse|RedirectResponse
    {
        $this->authorize('viewBranchPerformance', SubscriptionTransaction::class);

        $actor = $request->user();

        if (! $actor->isSuperAdmin()) {
            abort_unless($actor->workBranchId(), 403);

            return redirect()->route('branch-performance.show', $actor->workBranchId());
        }

        $sort = $request->query('sort');
        $sort = is_string($sort) && array_key_exists($sort, self::SORTS) ? $sort : 'revenue';

        return Inertia::render('BranchPerformance/Index', ['sort' => $sort, ...BranchPerformancePage::ranking(self::SORTS[$sort], self::SPARKLINE_DAYS)]);
    }

    public function show(Request $request, Branch $branch): InertiaResponse
    {
        $this->authorize('viewForBranch', [SubscriptionTransaction::class, $branch]);

        return Inertia::render('BranchPerformance/Show', [
            ...BranchPerformancePage::detail($branch, self::CHART_DAYS, self::LATEST_REGISTRATIONS),
            'canCompareBranches' => $request->user()->isSuperAdmin(),
        ]);
    }
}
