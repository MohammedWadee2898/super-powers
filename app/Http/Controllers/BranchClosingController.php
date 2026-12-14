<?php

namespace App\Http\Controllers;

use App\Http\Requests\BranchClosingActionRequest;
use App\Support\Closing\BranchClosingActions;
use Illuminate\Http\RedirectResponse;

class BranchClosingController extends Controller
{
    /**
     * What the branch does with its boxes: start using them, confirm a box
     * closed (one, or several of a type at once), mark a transfer or
     * clearing, and let a collector confirm their own box.
     */
    public function action(BranchClosingActionRequest $request, BranchClosingActions $actions, string $action, ?int $record = null): RedirectResponse
    {
        $actor = $request->user();
        $branchId = $request->integer('branch_id');
        abort_unless($actor->isSuperAdmin() || $actor->workBranchId() === $branchId, 404);
        abort_unless(BranchClosingActions::allowed($actor, $action, $branchId), 403);
        $actions->run($actor, $action, $branchId, $record, $request->validated());

        return back()->with('status', 'تم حفظ الإجراء بنجاح.');
    }
}
