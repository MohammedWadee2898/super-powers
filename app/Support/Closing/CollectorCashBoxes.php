<?php

namespace App\Support\Closing;

use App\Models\AuditNote;
use App\Models\CashBox;
use App\Models\ClosingSetting;
use App\Models\CollectorDebt;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * A collector's own cash boxes in their work branch, as the field app
 * shows them: whether the branch works with boxes yet, the latest boxes
 * and their entries, what the collector still owes, and the audit notes
 * waiting for their answer. Brings the branch's boxes up to date first,
 * once it works with them.
 */
class CollectorCashBoxes
{
    /**
     * @return array{started: bool, boxes: Collection<int, CashBox>, debts: Collection<int, CollectorDebt>, notes: Collection<int, AuditNote>}
     */
    public static function for(User $collector, BranchClosingWorkflow $workflow): array
    {
        $branchId = $collector->workBranchId();
        $started = ClosingSetting::ownFor($branchId)?->workflow_started_at !== null;
        if ($started) {
            $workflow->refresh($branchId);
        }

        return [
            'started' => $started,
            'boxes' => CashBox::query()->where('branch_id', $branchId)->where('user_id', $collector->id)->with(['payments' => fn ($entries) => $entries->visibleInBox(), 'payments.transaction:id,subscription_id,reference_number,bank_name,sender_bank_name,voucher_number,notes,status', 'payments.transaction.subscription:id,full_name,subscription_name,account_number'])->latest('id')->limit(100)->get(),
            'debts' => CollectorDebt::query()->where('user_id', $collector->id)->where('branch_id', $branchId)->where('remaining', '>', 0)->get(),
            'notes' => AuditNote::query()->where('assigned_to', $collector->id)->where('status', 'with_collector')->whereHas('closing', fn ($query) => $query->where('branch_id', $branchId))->get(),
        ];
    }
}
