<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Http\Requests\BranchClosingActionRequest;
use App\Http\Requests\ReplyToMobileAuditNoteRequest;
use App\Http\Requests\SyncMobileCashBoxRequest;
use App\Http\Resources\Mobile\AuditNoteResource;
use App\Http\Resources\Mobile\CashBoxResource;
use App\Http\Resources\Mobile\CollectorDebtResource;
use App\Models\AuditNote;
use App\Models\CashBox;
use App\Models\CashBoxSync;
use App\Models\Subscription;
use App\Support\Closing\BranchClosingWorkflow;
use App\Support\Closing\BranchLock;
use App\Support\Closing\CashBoxReceiving;
use App\Support\Closing\CollectorCashBoxes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MobileCashBoxController extends Controller
{
    public function __construct(private BranchClosingWorkflow $workflow, private CashBoxReceiving $receiving) {}

    public function index(Request $request): JsonResponse
    {
        $actor = $request->user();
        $this->authorize('viewOwnCashBoxes', Subscription::class);
        abort_unless($actor->workBranchId(), 403);
        $own = CollectorCashBoxes::for($actor, $this->workflow);

        return response()->json(['started' => $own['started'], 'branch_id' => $actor->workBranchId(), 'boxes' => CashBoxResource::collection($own['boxes']), 'debts' => CollectorDebtResource::collection($own['debts']), 'notes' => AuditNoteResource::collection($own['notes'])]);
    }

    public function action(BranchClosingActionRequest $request, string $action, int $record): JsonResponse
    {
        $actor = $request->user();
        abort_unless($request->integer('branch_id') === $actor->workBranchId(), 404);
        $this->authorize('viewOwnCashBoxes', Subscription::class);
        abort_unless($action === 'confirm', 403);
        BranchLock::run($actor->workBranchId(), function () use ($record, $actor): void {
            $this->workflow->refresh($actor->workBranchId());
            $box = CashBox::query()->where('branch_id', $actor->workBranchId())->where('user_id', $actor->id)->findOrFail($record);
            $this->receiving->confirmBox($box, $actor);
        });

        return response()->json(['status' => 'saved']);
    }

    public function reply(ReplyToMobileAuditNoteRequest $request, int $note): JsonResponse
    {
        $data = $request->validated();
        $actor = $request->user();
        BranchLock::run($actor->workBranchId(), function () use ($actor, $note, $data): void {
            $item = AuditNote::query()->where('assigned_to', $actor->id)->where('status', 'with_collector')->whereHas('closing', fn ($query) => $query->where('branch_id', $actor->workBranchId()))->findOrFail($note);
            $this->receiving->collectorReply($item, $actor, $data['body']);
        });

        return response()->json(['status' => 'saved']);
    }

    public function sync(SyncMobileCashBoxRequest $request): JsonResponse
    {
        $data = $request->validated();
        $actor = $request->user();
        abort_unless($actor->workBranchId(), 403);
        CashBoxSync::query()->updateOrCreate(['branch_id' => $actor->workBranchId(), 'user_id' => $actor->id], ['synced_at' => now(), 'pending_payments' => $data['pending_payments']]);

        return response()->json(['status' => 'synced']);
    }
}
