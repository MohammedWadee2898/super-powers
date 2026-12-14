<?php

namespace App\Http\Controllers\Api\V2;

use App\Enums\MeterReadingStatus;
use App\Enums\ReadingSubmissionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V2\ApproveMeterReadingsRequest;
use App\Http\Requests\Api\V2\ListMeterReadingsRequest;
use App\Http\Requests\Api\V2\ListReadingSubmissionsRequest;
use App\Http\Requests\Api\V2\ShowCurrentReadingCycleRequest;
use App\Http\Requests\ReviewReadingSubmissionRequest;
use App\Http\Resources\Api\V2\ReadingSubmissionResource;
use App\Models\MeterReading;
use App\Models\ReadingCycle;
use App\Models\ReadingSubmission;
use App\Models\Subscription;
use App\Support\Api\Paginated;
use App\Support\Queries\ReadingSheetQuery;
use App\Support\Readings\ApproveMeterReadings;
use App\Support\Readings\MeterReadingPage;
use App\Support\Readings\ReviewReadingSubmission;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/**
 * Approving the week's readings and reviewing held field readings: the
 * website's sheet query (ReadingSheetQuery), Form Requests and services.
 */
class MeterReadingController extends Controller
{
    public function index(ListMeterReadingsRequest $request): JsonResponse
    {
        $actor = $request->user();
        $validated = $request->validated();
        $branchId = ReadingSheetQuery::sheetBranchId($request, $actor);
        $week = ReadingSheetQuery::selectedWeek($request, $branchId, $actor->can('browseWeeks', MeterReading::class))->toDateString();
        $thisWeek = fn (Builder $readings) => $readings->whereWeek('=', $week);

        $scope = ReadingSheetQuery::appSheet($request, $actor);
        $summary = MeterReadingPage::statusSummary(clone $scope, $week);
        $pending = fn (Builder $readings) => $thisWeek($readings)->where('status', MeterReadingStatus::Pending);
        $page = (clone $scope)
            ->when($validated['status'] ?? 'pending', fn (Builder $query, string $status) => match ($status) {
                'pending', 'approved' => $query->whereHas('meterReadings', fn (Builder $readings) => $thisWeek($readings)->where('status', $status)),
                'missing' => $query->whereDoesntHave('meterReadings', $thisWeek),
                'unusual' => $query->whereHas('meterReadings', fn (Builder $readings) => $pending($readings)->whereNotNull('usual_consumption')),
                default => $query,
            })
            ->with([
                'meterBox:id,box_number',
                'meterReadings' => fn ($readings) => $readings->whereWeek('<=', $week)->orderByDesc('week_start')->limit(2)->with(['recordedBy:id,name', 'approvedBy:id,name']),
            ])
            ->orderBy('subscriptions.full_name')->orderBy('subscriptions.id')
            ->paginate(Paginated::perPage($validated));
        $canApprove = $actor->can('approveAny', MeterReading::class);
        $seesWhoRecorded = MeterReadingPage::seesWhoRecorded($actor);

        return response()->json(Paginated::body($page, $page->getCollection()->map(function (Subscription $subscription) use ($week, $canApprove, $seesWhoRecorded): array {
            $latest = $subscription->meterReadings->first();
            $reading = $latest?->week_start->toDateString() === $week ? $latest : null;
            $before = $reading ? $subscription->meterReadings->get(1) : $latest;

            return [
                'id' => $subscription->id,
                'subscription_id' => $subscription->id,
                'reading_id' => $reading?->id,
                'full_name' => $subscription->displayName(),
                'subscription_status' => $subscription->status->value,
                'subscription_status_label' => __($subscription->status->label()),
                'account_number' => $subscription->account_number,
                'meter_box_number' => $subscription->meterBox?->box_number,
                'previous_reading' => $reading?->previous_reading ?? $before?->nextPreviousReading() ?? $subscription->initial_reading,
                'current_reading' => $reading?->current_reading,
                'consumption' => $reading?->consumption,
                'usual_consumption' => $reading?->usual_consumption,
                'unusual_consumption' => $reading?->usual_consumption !== null,
                'amount_due' => $reading?->amount_due,
                'status' => $reading?->status->value,
                'requires_reentry' => (bool) $reading?->requires_reentry,
                'recorded_by' => $seesWhoRecorded ? $reading?->recordedBy?->name : null,
                'approved_by' => $seesWhoRecorded ? $reading?->approvedBy?->name : null,
                'can_approve' => $canApprove && $reading !== null && $reading->isPending() && ! $reading->requires_reentry,
            ];
        })->all(), [
            'week_start' => $week,
            'summary' => [...$summary, 'unusual' => MeterReading::query()->whereIn('subscription_id', (clone $scope)->reorder()->select('subscriptions.id'))
                ->where(fn (Builder $readings) => $pending($readings))->whereNotNull('usual_consumption')->count()],
            'abilities' => ['approve' => $canApprove],
        ]));
    }

    public function approve(ApproveMeterReadingsRequest $request): JsonResponse
    {
        return response()->json(ApproveMeterReadings::handle($request, $request->user(), ReadingSheetQuery::appSheet($request, $request->user())));
    }

    /**
     * The field readings a cycle's readers uploaded (ReadingCyclePolicy::view), held ones first by default.
     */
    /**
     * The branch's most recent round whose reading day has come: the one its
     * field readings arrive for and are held in. Unlike the distribution's
     * upcoming round it never looks ahead and never prepares a cycle.
     */
    public function currentCycle(ShowCurrentReadingCycleRequest $request): JsonResponse
    {
        $branchId = $request->branchId();
        $today = now(config('app.business_timezone'))->toDateString();
        $cycle = $branchId === null ? null : ReadingCycle::query()
            ->where('branch_id', $branchId)
            ->whereDate('reading_date', '<=', $today)
            ->orderByDesc('reading_date')->orderByDesc('id')
            ->first();

        return response()->json(['cycle' => $cycle === null ? null : [
            'id' => $cycle->id,
            'week_start' => $cycle->week_start->toDateString(),
            'week_end' => $cycle->week_end->toDateString(),
            'reading_date' => $cycle->reading_date->toDateString(),
            'closed' => $cycle->isClosed(),
            'needs_review' => $cycle->submissions()->where('status', ReadingSubmissionStatus::NeedsReview)->count(),
        ]]);
    }

    public function submissions(ListReadingSubmissionsRequest $request, ReadingCycle $readingCycle): JsonResponse
    {
        $validated = $request->validated();
        $page = $readingCycle->submissions()->with(['subscription', 'user', 'reviewedBy'])
            ->when(($validated['status'] ?? 'needs_review') !== 'all', fn ($query) => $query->where('status', $validated['status'] ?? 'needs_review'))
            ->latest('received_at')->latest('id')
            ->paginate(Paginated::perPage($validated));

        return response()->json(Paginated::body($page, ReadingSubmissionResource::collection($page->getCollection())->resolve($request), [
            'can_review' => $request->user()->can('review', $readingCycle),
        ]));
    }

    public function review(ReviewReadingSubmissionRequest $request, ReadingSubmission $readingSubmission, ReviewReadingSubmission $review): JsonResponse
    {
        $validated = $request->validated();
        $review->handle($readingSubmission, $request->user(), $validated['decision'], $validated['note'] ?? null);

        return response()->json(new ReadingSubmissionResource($readingSubmission->refresh()->load(['subscription', 'user', 'reviewedBy'])));
    }
}
