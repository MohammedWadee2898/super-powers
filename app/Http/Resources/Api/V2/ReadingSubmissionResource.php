<?php

namespace App\Http\Resources\Api\V2;

use App\Models\ReadingSubmission;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A field reading a reader uploaded, and what became of it (the website's
 * ReadingCycles/Submissions row).
 *
 * @property-read ReadingSubmission $resource
 */
class ReadingSubmissionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $submission = $this->resource;

        return [
            'id' => $submission->id,
            'subscription_id' => $submission->subscription_id,
            'full_name' => $submission->subscription->displayName(),
            'account_number' => $submission->subscription->account_number,
            'reader' => $submission->user->name,
            'current_reading' => $submission->current_reading,
            'captured_at' => $submission->captured_at->toIso8601String(),
            'received_at' => $submission->received_at->toIso8601String(),
            'status' => $submission->status->value,
            'status_label' => __($submission->status->label()),
            'issue' => $submission->issueMessage(),
            'reviewed_by' => $submission->reviewedBy?->name,
            'review_note' => $submission->review_note,
        ];
    }
}
