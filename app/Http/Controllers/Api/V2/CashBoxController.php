<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V2\CashBoxResource;
use App\Models\AuditNote;
use App\Models\CollectorDebt;
use App\Models\Subscription;
use App\Support\Closing\BranchClosingWorkflow;
use App\Support\Closing\CollectorCashBoxes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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
}
