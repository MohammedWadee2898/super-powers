<?php

namespace App\Support\Closing;

use App\Enums\CashBoxType;
use App\Models\CashBox;
use App\Models\CashBoxPayment;
use App\Models\ClosingSetting;
use App\Models\Subscription;
use App\Models\User;

/**
 * What a branch does with its boxes, on the website and in the app: start
 * using them, receive a box (one, or several of a type at once), mark a
 * transfer or clearing, and let a collector confirm their own box. Who may
 * do each is decided here once (GAPS G6), before anything runs.
 */
class BranchClosingActions
{
    public const ACTIONS = ['confirm', 'receive', 'receive-type', 'electronic', 'start'];

    public function __construct(private BranchClosingWorkflow $workflow, private CashBoxReceiving $receiving) {}

    public static function allowed(User $actor, string $action, int $branchId): bool
    {
        return match ($action) {
            'confirm' => $actor->is_active && $actor->can('viewOwnCashBoxes', Subscription::class),
            'receive', 'receive-type', 'electronic' => BranchClosingAccess::receive($actor, $branchId),
            'start' => BranchClosingAccess::manage($actor, $branchId),
            default => false,
        };
    }

    /**
     * @param  array{type?: string, box_ids?: list<int|string>, status?: string}  $data
     */
    public function run(User $actor, string $action, int $branchId, ?int $record, array $data): void
    {
        BranchLock::run($branchId, function () use ($action, $record, $actor, $branchId, $data): void {
            if ($action === 'start') {
                $this->workflow->start($branchId, $actor);

                return;
            }
            $this->workflow->refresh($branchId);
            abort_unless(ClosingSetting::ownFor($branchId)?->workflow_started_at, 404);
            if (in_array($action, ['receive', 'confirm'], true)) {
                $box = CashBox::query()->where('branch_id', $branchId)->findOrFail($record);
                match ($action) {
                    'receive' => $this->receiving->receive($box, $actor),
                    'confirm' => $this->receiving->confirmBox($box, $actor),
                };
            } elseif ($action === 'receive-type') {
                $this->receiving->receiveType($branchId, $actor, CashBoxType::from($data['type']), array_map('intval', $data['box_ids']));
            } else {
                $payment = CashBoxPayment::query()->whereHas('box', fn ($query) => $query->where('branch_id', $branchId))->findOrFail($record);
                $this->receiving->reviewEntry($payment, $actor, $data['status']);
            }
        });
    }
}
