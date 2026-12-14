<?php

namespace App\Http\Controllers;

use App\Enums\ReadingSubmissionStatus;
use App\Http\Requests\ReviewReadingSubmissionRequest;
use App\Models\ReadingCycle;
use App\Models\ReadingSubmission;
use App\Support\Queries\DataTableFilters;
use App\Support\Readings\ReviewReadingSubmission;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * The readings a cycle's field readers uploaded, with what became of each:
 * a supervisor saves or refuses the ones held for review.
 */
class ReadingSubmissionController extends Controller
{
    public function index(Request $request, ReadingCycle $readingCycle): InertiaResponse
    {
        $this->authorize('view', $readingCycle);

        $cycle = $readingCycle->load('branch');
        $query = $cycle->submissions()->getQuery()->with(['subscription', 'user', 'assignment.meterBox', 'reviewedBy']);
        DataTableFilters::applyDataTableFilters($query, $request, [], ['received_at', 'captured_at'], 'received_at', 'desc');
        DataTableFilters::applyDataTableFilterSelects($query, $request, ['status']);
        $timezone = config('app.business_timezone');

        $submissions = $query->paginate(DataTableFilters::dataTablePerPage($request, 25))
            ->withQueryString()
            ->through(fn (ReadingSubmission $submission) => [
                'id' => $submission->id,
                'name' => $submission->subscription->displayName(),
                'accountNumber' => $submission->subscription->account_number,
                'boxLabel' => $submission->assignment->meterBox->label(),
                'readerName' => $submission->user->name,
                'currentReading' => $submission->current_reading,
                'capturedAt' => $submission->captured_at->timezone($timezone)->format('Y-m-d H:i'),
                'receivedAt' => $submission->received_at->timezone($timezone)->format('Y-m-d H:i'),
                'status' => $submission->status->value,
                'statusLabel' => __($submission->status->label()),
                'issue' => $submission->issueMessage(),
                'reviewedBy' => $submission->reviewedBy?->name,
                'reviewNote' => $submission->review_note,
            ]);

        return Inertia::render('ReadingCycles/Submissions', [
            'cycle' => ['id' => $cycle->id, 'branchName' => $cycle->branch->name, 'readingDate' => $cycle->reading_date->toDateString(), 'weekEnd' => $cycle->week_end->toDateString()],
            'submissions' => $submissions,
            'canReview' => $request->user()->can('review', $cycle),
            'filters' => DataTableFilters::dataTableState($request, 'received_at', 'desc', 25),
            'filterOptions' => [DataTableFilters::filterGroup('status', 'الحالة', ReadingSubmissionStatus::options())],
        ]);
    }

    /**
     * Save a held reading as the week's reading, or refuse it.
     */
    public function review(ReviewReadingSubmissionRequest $request, ReadingSubmission $readingSubmission, ReviewReadingSubmission $review): RedirectResponse
    {
        $validated = $request->validated();

        return back()->with('status', $review->handle($readingSubmission, $request->user(), $validated['decision'], $validated['note'] ?? null));
    }
}
