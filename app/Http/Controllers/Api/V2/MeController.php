<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V2\SetWorkBranchRequest;
use App\Http\Resources\Api\V2\MeResource;
use App\Models\Branch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MeController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json(new MeResource($request->user()));
    }

    /**
     * The Super Admin's work branch on this device: kept on the token (GAPS
     * G3), as the website keeps it in the session (BranchViewController).
     */
    public function updateWorkBranch(SetWorkBranchRequest $request): JsonResponse
    {
        $branchId = $request->validated('branch_id');
        $request->attributes->get('mobile_access_token')->update(['view_branch_id' => $branchId]);
        // On the request the branch helpers read (the Form Request is a copy of it).
        request()->attributes->set('view_branch', $branchId === null ? null : Branch::query()->acrossBranches()->find($branchId));

        return response()->json(new MeResource($request->user()));
    }
}
