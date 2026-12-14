<?php

namespace App\Support\Readings;

use App\Models\ReadingSubmission;
use App\Models\User;
use App\Notifications\ActionCompleted;
use Illuminate\Validation\ValidationException;

/**
 * A supervisor's decision on a held field reading, on the website or in
 * the app (ReviewReadingSubmissionRequest): save it as the week's reading,
 * or refuse it.
 */
class ReviewReadingSubmission
{
    public function __construct(private FieldReadingSync $sync) {}

    /**
     * @return string the status message key of what was done
     *
     * @throws ValidationException when the reading cannot be saved or was reviewed already
     */
    public function handle(ReadingSubmission $submission, User $reviewer, string $decision, ?string $note): string
    {
        if ($decision === 'accept') {
            $why = $this->sync->accept($submission, $reviewer, $note);
            if ($why !== null) {
                throw ValidationException::withMessages(['decision' => $why]);
            }
        } elseif (! $this->sync->reject($submission, $reviewer, $note)) {
            throw ValidationException::withMessages(['decision' => __('This reading was already reviewed.')]);
        }

        $status = $decision === 'accept' ? 'reading-submission-accepted' : 'reading-submission-rejected';
        // After the save committed: a failing bell line is reported, never a 5xx that the app would send again.
        rescue(fn () => $reviewer->notify(new ActionCompleted($status, $submission->subscription->displayName())));

        return $status;
    }
}
