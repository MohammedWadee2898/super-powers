<?php

namespace App\Http\Controllers\Api\V2;

use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V2\BranchCashBoxActionRequest;
use App\Http\Requests\ApproveCashBoxAuditRequest;
use App\Http\Requests\ReplyToAuditNoteRequest;
use App\Http\Requests\StoreBankTransferAuditRequest;
use App\Http\Requests\StorePeriodAuditRequest;
use App\Http\Resources\Api\V2\BranchCashBoxResource;
use App\Http\Resources\Api\V2\CashBoxResource;
use App\Models\AuditNote;
use App\Models\CashBox;
use App\Models\CashBoxPayment;
use App\Models\ClosingSetting;
use App\Models\CollectorDebt;
use App\Models\Subscription;
use App\Models\SubscriptionTransaction;
use App\Support\Closing\BankTransferAuditing;
use App\Support\Closing\BranchBoxes;
use App\Support\Closing\BranchClosingAccess;
use App\Support\Closing\BranchClosingActions;
use App\Support\Closing\BranchClosingWorkflow;
use App\Support\Closing\BranchLock;
use App\Support\Closing\CashBoxPresenter;
use App\Support\Closing\CashBoxReceiving;
use App\Support\Closing\ClosingPeriods;
use App\Support\Closing\CollectorCashBoxes;
use App\Support\Ledger\LinePresenter;
use App\Support\Ledger\PaymentPage;
use App\Support\Reports\DailySeries;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CashBoxController extends Controller
{
    /**
     * The collector's own boxes, debts and audit notes in their work branch
     * (SubscriptionPolicy::viewOwnCashBoxes), as v1 lists them, with the
     * fields the app shows only.
     */
    public function mine(Request $request, BranchClosingWorkflow $workflow): JsonResponse
    {
        $this->authorize('viewOwnCashBoxes', Subscription::class);
        abort_unless($request->user()->workBranchId(), 403);
        $own = CollectorCashBoxes::for($request->user(), $workflow);

        return response()->json([
            'started' => $own['started'],
            'boxes' => CashBoxResource::collection($own['boxes'])->resolve($request),
            'debts' => $own['debts']->map(fn (CollectorDebt $debt): array => [
                'id' => $debt->id, 'cash_box_id' => $debt->cash_box_id, 'currency' => $debt->currency,
                'amount' => $debt->amount, 'remaining' => $debt->remaining, 'created_at' => $debt->created_at?->toIso8601String(),
            ])->values()->all(),
            'notes' => $own['notes']->map(fn (AuditNote $note): array => [
                'id' => $note->id, 'cash_box_id' => $note->cash_box_id, 'body' => $note->body, 'differences' => $note->differences,
                'status' => $note->status, 'can_reply' => true, 'created_at' => $note->created_at?->toIso8601String(),
            ])->values()->all(),
        ]);
    }

    /**
     * The branch's boxes for a week, for whoever receives, manages or
     * audits them (BranchClosingAccess::view, the website's
     * CashBoxPage::branchCashBoxes): closed boxes by default, open ones for
     * the branch's own staff.
     */
    public function branch(Request $request, BranchBoxes $boxes, BranchClosingWorkflow $workflow, int $branch): JsonResponse
    {
        $actor = $request->user();
        abort_unless(BranchClosingAccess::view($actor), 403);
        $validated = $request->validate(['week' => ['sometimes', 'date_format:Y-m-d'], 'place' => ['sometimes', Rule::in(BranchBoxes::PLACES)]]);
        $request->merge(['branch_id' => $branch]);
        $chosen = $boxes->branch($request, $actor)[1];
        abort_unless($chosen->id === $branch, 404);
        $started = ClosingSetting::forBranch($branch)->workflow_started_at !== null;
        if ($started) {
            $workflow->refresh($branch);
        }
        $place = BranchClosingAccess::closedOnly($actor, $branch) ? 'closed' : ($validated['place'] ?? 'closed');
        $periods = $boxes->periods($branch);
        $week = isset($validated['week']) ? $boxes->weekOf(ClosingPeriods::date($validated['week']), $branch) : ($periods->first()['start'] ?? $boxes->weekOf(now(), $branch));
        $rows = $boxes->rows($branch, $actor, $place, week: $week);
        $canApprovePeriod = $place === 'closed' && BankTransferAuditing::allowed($actor, AuditAction::ApprovePeriods) && BankTransferAuditing::allowed($actor, AuditAction::ApproveBoxes);
        $periodAudit = $canApprovePeriod ? $boxes->periodAudit($rows, $branch, $week) : null;

        return response()->json([
            'branch' => ['id' => $chosen->id, 'name' => $chosen->name],
            'started' => $started || $periods->contains(fn (array $period): bool => $period['count'] > 0),
            'place' => $place,
            'week' => $week,
            'periods' => $periods->values()->all(),
            'counts' => $boxes->counts($branch),
            'access' => [
                ...$boxes->access($actor, $branch),
                'audit' => BankTransferAuditing::allowed($actor, AuditAction::ApproveBoxes),
                'approve_period' => $canApprovePeriod,
                'review_transfers' => BankTransferAuditing::allowed($actor),
            ],
            'boxes' => BranchCashBoxResource::collection($rows)->resolve($request),
            'period_audit' => $periodAudit === null ? null : [
                'box_ids' => $periodAudit['box_ids'], 'snapshot' => $periodAudit['snapshot'], 'boxes' => $periodAudit['boxes'],
                'transfers' => $periodAudit['transfers'], 'exceptions' => $periodAudit['exceptions'],
                'automatic_matches' => $periodAudit['automaticMatches'], 'debit' => $periodAudit['debit'], 'credit' => $periodAudit['credit'],
            ],
        ]);
    }

    public function branchAction(BranchCashBoxActionRequest $request, BranchClosingActions $actions, int $branch, string $action): JsonResponse
    {
        $actions->run($request->user(), $action, $branch, $request->validated('record'), $request->validated());

        return response()->json(['status' => 'saved', 'message' => 'تم حفظ الإجراء بنجاح.']);
    }

    /**
     * The collector confirms their own box once the branch received it.
     */
    public function confirm(Request $request, BranchClosingActions $actions, int $box): JsonResponse
    {
        $actor = $request->user();
        $this->authorize('viewOwnCashBoxes', Subscription::class);
        abort_unless($actor->workBranchId(), 403);
        $own = CashBox::query()->where('branch_id', $actor->workBranchId())->where('user_id', $actor->id)->findOrFail($box);
        $actions->run($actor, 'confirm', $own->branch_id, $own->id, []);

        return response()->json(['status' => 'saved', 'message' => 'تم حفظ الإجراء بنجاح.']);
    }

    /**
     * The collector answers an audit note waiting on them (the website's CashBoxController@replyToAuditNote).
     */
    public function reply(ReplyToAuditNoteRequest $request, CashBoxReceiving $receiving, int $note): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor->workBranchId(), 403);
        $body = $request->validated('body');
        BranchLock::run($actor->workBranchId(), function () use ($actor, $note, $body, $receiving): void {
            $receiving->collectorReply(CashBoxPresenter::waitingAuditNotes($actor)->findOrFail($note), $actor, $body);
        });

        return response()->json(['status' => 'saved', 'message' => 'تم إرسال ردك على ملاحظة التدقيق.']);
    }

    public function audit(ApproveCashBoxAuditRequest $request, BankTransferAuditing $auditing, CashBox $cashBox): JsonResponse
    {
        $auditing->complete($cashBox, $request->user());

        return response()->json(['status' => 'saved', 'message' => 'تم اعتماد الصندوق وتثبيت نتيجة تدقيقه.']);
    }

    public function periodAudit(StorePeriodAuditRequest $request, BankTransferAuditing $auditing): JsonResponse
    {
        $data = $request->validated();
        $auditing->completePeriod((int) $data['branch_id'], $data['week'], $request->user(), array_map(intval(...), $data['box_ids']), $data['snapshot']);

        return response()->json(['status' => 'saved', 'message' => 'تم اعتماد جميع صناديق الفترة وتثبيت فروق التدقيق.']);
    }

    /**
     * A transfer's audit as it stands: what was recorded, what the bank
     * received, and for a split transfer every share (BankTransferAuditing::details,
     * which checks the auditor and their branches first).
     */
    public function bankAudit(Request $request, BankTransferAuditing $auditing, CashBoxPayment $entry): JsonResponse
    {
        $split = $auditing->details($entry, $request->user());
        $entry->load(['transaction.subscription', 'audit']);
        $transaction = $entry->transaction;

        return response()->json([
            'entry_id' => $entry->id,
            'recorded_amount' => $entry->amount,
            'currency' => $entry->currency,
            'bank_amount' => $entry->audit?->bank_amount,
            'difference' => $entry->audit?->difference,
            'reason' => $entry->audit?->reason,
            'posted' => $entry->audit?->posted_at !== null,
            'subscription' => ['id' => $transaction->subscription->id, 'full_name' => $transaction->subscription->displayName(), 'account_number' => $transaction->subscription->account_number],
            'voucher_number' => LinePresenter::displayVoucherNumber($transaction),
            'reference_number' => $transaction->reference_number,
            'bank_name' => $transaction->bank_name,
            'sender_name' => $transaction->sender_name,
            'split' => $split === null ? null : [
                'revision' => $split['revision'], 'total' => $split['total'], 'bank_amount' => $split['bank_amount'], 'reason' => $split['reason'],
                'parts' => array_map(fn (array $part): array => [
                    'transaction_id' => $part['transaction_id'], 'subscription' => $part['subscriptionName'], 'account_number' => $part['accountNumber'],
                    'box_number' => $part['boxNumber'], 'recorded' => $part['recorded'], 'bank_amount' => $part['bank_amount'],
                ], $split['parts']),
            ],
            'can_save' => $entry->box->status === 'received' && $entry->box->audit()->doesntExist() && $transaction->status === SubscriptionTransaction::STATUS_ACTIVE,
        ]);
    }

    public function storeBankAudit(StoreBankTransferAuditRequest $request, BankTransferAuditing $auditing, CashBoxPayment $entry): JsonResponse
    {
        $audit = $auditing->record($entry, $request->user(), (string) $request->validated('bank_amount'), $request->validated('reason'), $request->validated('parts', []), $request->validated('revision'));

        return response()->json(['entry_id' => $entry->id, 'bank_amount' => $audit->bank_amount, 'difference' => $audit->difference, 'reason' => $audit->reason, 'posted' => $audit->posted_at !== null]);
    }

    /**
     * The collector's day, last days and current boxes (the website's PaymentController@summary).
     */
    public function summary(Request $request, BranchClosingWorkflow $workflow): JsonResponse
    {
        $actor = $request->user();
        $this->authorize('viewOwnCashBoxes', Subscription::class);
        abort_unless($actor->workBranchId(), 403);
        $today = PaymentPage::todaysPayments($actor);
        $boxes = PaymentPage::ownCashBoxes($actor, $workflow, includeRecentHistory: false);

        return response()->json([
            'today' => [
                'date' => DailySeries::today()->toDateString(),
                'count' => $today['count'], 'total' => $today['total'], 'cash' => $today['cash'], 'transfers' => $today['transfers'],
                'payments' => array_map(fn (array $payment): array => [
                    'id' => $payment['id'], 'subscription_id' => $payment['subscriptionId'], 'full_name' => $payment['subscriptionName'], 'amount' => $payment['amount'], 'method_label' => $payment['methodLabel'],
                    'bank_name' => $payment['bankName'], 'voucher_number' => $payment['voucherNumber'], 'time' => $payment['time'],
                ], $today['payments']),
            ],
            'recent_days' => PaymentPage::recentDays($actor),
            'started' => $boxes['started'],
            'current_boxes' => array_values(array_map(fn (array $box): array => [
                'id' => $box['id'], 'number' => $box['number'], 'type' => $box['type'], 'totals' => $box['totals'], 'payment_count' => $box['paymentCount'],
            ], array_filter($boxes['current']))),
            'needs_action' => count($boxes['needsAction']),
            'pending_count' => CashBoxPresenter::collectionCounts($actor)['pendingCount'],
        ]);
    }
}
