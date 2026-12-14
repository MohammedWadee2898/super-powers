<?php

namespace App\Http\Controllers\Api\V2;

use App\Enums\ReadingAssignmentChannel;
use App\Http\Controllers\Controller;
use App\Http\Requests\AllocateReadingBoxesRequest;
use App\Http\Requests\ApproveReadingAssignmentRequest;
use App\Models\ReadingCycle;
use App\Models\User;
use App\Support\Api\ApiError;
use App\Support\Readings\ReadingAllocation;
use Illuminate\Http\JsonResponse;

/**
 * Moving meter boxes between readers and approving the distribution: the
 * website's Form Requests and ReadingAllocation, as v1 does.
 */
class ReadingDistributionController extends Controller
{
    public function assign(AllocateReadingBoxesRequest $request, ReadingCycle $readingCycle, ReadingAllocation $allocation): JsonResponse
    {
        $target = $request->validated('target');
        $channel = $target === 'available' ? null : ReadingAssignmentChannel::from($target);
        $reader = $channel === ReadingAssignmentChannel::Mobile ? User::find($request->integer('user_id')) : null;
        $result = $allocation->allocate($readingCycle, array_map('intval', $request->validated('box_ids')), $channel, $reader,
            array_map('intval', $request->validated('versions') ?? []), $request->boolean('confirm_downloaded'), $request->user(),
            $request->boolean('recurring'), $request->boolean('publish') || $request->boolean('recurring'));
        $downloaded = __(ReadingAllocation::CONFLICTS['downloaded']);

        return response()->json([
            'moved' => $result['moved'],
            'conflicts' => array_map(fn (array $conflict): array => ['box_id' => $conflict['boxId'], 'label' => $conflict['label'], 'reason' => $conflict['reason']], $result['conflicts']),
            'confirmation_box_ids' => array_values(array_map(fn (array $conflict): int => $conflict['boxId'], array_filter($result['conflicts'], fn (array $conflict): bool => $conflict['reason'] === $downloaded))),
        ]);
    }

    public function approve(ApproveReadingAssignmentRequest $request, ReadingCycle $readingCycle, ReadingAllocation $allocation): JsonResponse
    {
        if ($readingCycle->isClosed()) {
            throw new ApiError(422, 'cycle_closed', __('The reading cycle is closed.'));
        }
        $reader = $request->filled('user_id') ? User::query()->findOrFail($request->integer('user_id')) : null;

        return response()->json($allocation->approve($readingCycle, $reader, $request->boolean('paper'), $request->user()));
    }
}
