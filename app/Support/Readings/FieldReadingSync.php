<?php

namespace App\Support\Readings;

use App\Enums\ReadingAssignmentChannel;
use App\Enums\ReadingAssignmentStatus;
use App\Enums\ReadingSubmissionStatus;
use App\Enums\SubscriptionStatus;
use App\Models\CircuitBreaker;
use App\Models\ReadingAssignment;
use App\Models\ReadingCycle;
use App\Models\ReadingSubmission;
use App\Models\StandingDiscount;
use App\Models\Subscription;
use App\Models\Tariff;
use App\Models\User;
use App\Support\Api\ApiError;
use App\Support\Reports\ReportCache;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Readings the field app uploads for its assignments, one at a time. Each is
 * kept as a submission, whatever becomes of it: saved as the week's reading
 * (pending the usual approval) when everything checks out; held for a
 * supervisor when it was taken outside the reading day, after the box was
 * reassigned, on an untrusted clock, after the upload deadline or when the
 * subscription already has a reading; refused when it cannot belong to the
 * assignment at all. An upload retried with the same operation id is
 * answered with what was decided the first time.
 */
class FieldReadingSync
{
    /** How far ahead of the server the phone's clock may be, in minutes. */
    public const CLOCK_TOLERANCE_MINUTES = 10;

    /**
     * What every reading of one upload shares, looked up once for the
     * upload: its cycles, tariffs and circuit breakers by id, and the
     * standing discounts of its subscribers (none of them is locked).
     *
     * @var array{cycles: array<int, ?ReadingCycle>, tariffs: array<int, ?Tariff>, breakers: array<int, ?CircuitBreaker>, discounts: Collection<int, StandingDiscount>}|null
     */
    private ?array $shared = null;

    /**
     * What became of each reading of an upload, in its order: `status`
     * (accepted, needs_review or rejected), the `issue` and its `message`
     * when it was not accepted, and the week's reading it became. The
     * uploads already kept are found in one query; each reading still has
     * its own short transaction (one that fails leaves the others saved,
     * and no lock is held longer than one reading); the report figures are
     * marked out of date once for the whole upload.
     *
     * @param  list<array{operation_id: string, assignment_id: int, authorization: string, subscription_id: int, current_reading: float|string, captured_at: string, device_id?: ?string, notes?: ?string}>  $readings
     * @return list<array{operation_id: string, status: string, issue: ?string, message: ?string, meter_reading_id: ?int}>
     */
    public function submit(User $reader, array $readings): array
    {
        $kept = ReadingSubmission::query()->whereIn('operation_id', array_column($readings, 'operation_id'))->get()->keyBy('operation_id');
        $this->shared = [
            'cycles' => [], 'tariffs' => [], 'breakers' => [],
            'discounts' => StandingDiscount::query()->whereIn('subscription_id', array_column($readings, 'subscription_id'))->get()->keyBy('subscription_id'),
        ];

        try {
            return ReportCache::touchOnceAfter(fn (): array => array_map(
                fn (array $reading): array => $this->submitOne($reader, $reading, $kept->get($reading['operation_id'])),
                $readings,
            ));
        } finally {
            $this->shared = null;
        }
    }

    /**
     * @param  array<string, mixed>  $reading
     * @return array{operation_id: string, status: string, issue: ?string, message: ?string, meter_reading_id: ?int}
     */
    private function submitOne(User $reader, array $reading, ?ReadingSubmission $existing): array
    {
        if ($existing !== null) {
            if ($existing->user_id === $reader->id) {
                $this->ensureSameReading($existing, $reading);
            }

            return $existing->user_id === $reader->id ? $this->result($existing)
                : ['operation_id' => $reading['operation_id'], 'status' => ReadingSubmissionStatus::Rejected->value, 'issue' => 'not_your_assignment', 'message' => __(ReadingSubmission::ISSUES['not_your_assignment']), 'meter_reading_id' => null];
        }

        try {
            $submission = DB::transaction(fn (): ?ReadingSubmission => $this->record($reader, $reading));
        } catch (UniqueConstraintViolationException) {
            // The same upload arrived twice at once: answer with what the other one decided.
            $submission = ReadingSubmission::query()->where('operation_id', $reading['operation_id'])->firstOrFail();
            if ($submission->user_id === $reader->id) {
                $this->ensureSameReading($submission, $reading);
            }
            if ($submission->user_id !== $reader->id) {
                return ['operation_id' => $reading['operation_id'], 'status' => ReadingSubmissionStatus::Rejected->value, 'issue' => 'not_your_assignment', 'message' => __(ReadingSubmission::ISSUES['not_your_assignment']), 'meter_reading_id' => null];
            }
        }

        // One that names no assignment of the reader's branch or no subscription is refused without being kept.
        return $submission === null
            ? ['operation_id' => $reading['operation_id'], 'status' => ReadingSubmissionStatus::Rejected->value, 'issue' => 'not_your_assignment', 'message' => __(ReadingSubmission::ISSUES['not_your_assignment']), 'meter_reading_id' => null]
            : $this->result($submission);
    }

    /**
     * The same operation id may only be retried with the same reading: other
     * content under a known id is refused (409 `operation_conflict`), as for
     * payments, instead of being answered as the first one.
     *
     * @param  array<string, mixed>  $reading
     *
     * @throws ApiError
     */
    private function ensureSameReading(ReadingSubmission $existing, array $reading): void
    {
        $same = $existing->subscription_id === (int) $reading['subscription_id']
            && $existing->reading_assignment_id === (int) $reading['assignment_id']
            && round((float) $existing->current_reading, 2) === round((float) $reading['current_reading'], 2);

        if (! $same) {
            throw new ApiError(409, 'operation_conflict', __('This operation was already sent with different data. Start a new one.'));
        }
    }

    /**
     * @return array{operation_id: string, status: string, issue: ?string, message: ?string, meter_reading_id: ?int}
     */
    private function result(ReadingSubmission $submission): array
    {
        return [
            'operation_id' => $submission->operation_id,
            'status' => $submission->status->value,
            'issue' => $submission->issue,
            'message' => $submission->issueMessage(),
            'meter_reading_id' => $submission->meter_reading_id,
        ];
    }

    /**
     * @param  array<string, mixed>  $reading
     */
    private function record(User $reader, array $reading): ?ReadingSubmission
    {
        $assignment = ReadingAssignment::query()->lockForUpdate()->find($reading['assignment_id']);
        $subscription = Subscription::query()->lockForUpdate()->find($reading['subscription_id']);

        if ($assignment === null || $assignment->branch_id !== $reader->workBranchId() || $subscription === null) {
            return null;
        }

        // The rows the upload's readings share, each read once (the locked rows above are read every time).
        $shared = &$this->shared;
        $assignment->setRelation('cycle', $shared['cycles'][$assignment->reading_cycle_id] ??= ReadingCycle::query()->find($assignment->reading_cycle_id));
        $subscription->setRelation('tariff', $subscription->tariff_id === null ? null : ($shared['tariffs'][$subscription->tariff_id] ??= Tariff::query()->find($subscription->tariff_id)));
        $subscription->setRelation('circuitBreaker', $subscription->circuit_breaker_id === null ? null : ($shared['breakers'][$subscription->circuit_breaker_id] ??= CircuitBreaker::query()->find($subscription->circuit_breaker_id)));
        $subscription->setRelation('standingDiscount', $shared['discounts']->get($subscription->id));

        $cycle = $assignment->cycle;
        $capturedAt = Carbon::parse($reading['captured_at']);
        $claims = FieldReadingAuthorization::verify((string) $reading['authorization'], $assignment, $reader);
        $currentReading = round((float) $reading['current_reading'], 2);

        $issue = match (true) {
            $claims === null => 'invalid_authorization',
            $subscription->branch_id !== $assignment->branch_id || $subscription->archived_at !== null
                || $subscription->meter_box_id !== $assignment->meter_box_id || $subscription->status !== SubscriptionStatus::Active => 'not_on_box',
            default => null,
        };
        $status = $issue === null ? null : ReadingSubmissionStatus::Rejected;

        $previousReading = null;
        if ($issue === null) {
            $issue = $this->reviewIssue($assignment, $reader, (int) $claims['version'], $subscription, $capturedAt, $currentReading, $previousReading);
            $status = $issue === null ? ReadingSubmissionStatus::Accepted : ReadingSubmissionStatus::NeedsReview;
        }

        // Saved as the week's reading first, so the submission is written once, naming it.
        $meterReading = $status === ReadingSubmissionStatus::Accepted
            ? RecordReading::handle($subscription, $cycle->week_start, $currentReading, $reader, $reading['notes'] ?? null, $reading['operation_id'], $previousReading)
            : null;

        return ReadingSubmission::create([
            'reading_cycle_id' => $cycle->id,
            'reading_assignment_id' => $assignment->id,
            'subscription_id' => $subscription->id,
            'user_id' => $reader->id,
            'operation_id' => $reading['operation_id'],
            'assignment_version' => (int) ($claims['version'] ?? 0),
            'current_reading' => $currentReading,
            'notes' => $reading['notes'] ?? null,
            'captured_at' => $capturedAt,
            'received_at' => now(),
            'device_id' => $reading['device_id'] ?? null,
            'status' => $status,
            'issue' => $issue,
            'meter_reading_id' => $meterReading?->id,
        ]);
    }

    /**
     * Why an upload that belongs to the assignment must wait for a
     * supervisor, or null when it can be saved as the week's reading. The
     * reading the week starts from is left in `$previousReading` once it
     * was looked up, for the week's reading to be saved from.
     */
    private function reviewIssue(ReadingAssignment $assignment, User $reader, int $version, Subscription $subscription, Carbon $capturedAt, float $currentReading, ?float &$previousReading): ?string
    {
        $cycle = $assignment->cycle;
        $capturedDay = $capturedAt->copy()->setTimezone(config('app.business_timezone'));
        $weekStart = $cycle->week_start->toDateString();
        // The subscription's reading of this week or the first after it, in one look.
        $readWeek = function () use ($subscription, $weekStart, &$found): ?string {
            return ($found ??= [$subscription->meterReadings()->whereDate('week_start', '>=', $weekStart)
                ->orderBy('week_start')->value('week_start')?->toDateString()])[0];
        };
        $previous = function () use ($subscription, $cycle, &$previousReading): float {
            return $previousReading ??= $subscription->previousReadingBefore($cycle->week_start);
        };

        return match (true) {
            $cycle->isClosed() => 'cycle_closed',
            $assignment->status !== ReadingAssignmentStatus::Approved
                || $assignment->channel !== ReadingAssignmentChannel::Mobile
                || $assignment->user_id !== $reader->id
                || $version !== $assignment->version => 'assignment_changed',
            $capturedAt->gt(now()->addMinutes(self::CLOCK_TOLERANCE_MINUTES)) => 'untrusted_clock',
            $capturedDay->toDateString() !== $cycle->reading_date->toDateString() => 'outside_reading_day',
            now()->gt($cycle->syncDeadline()) => 'late_sync',
            $readWeek() === $weekStart => 'already_read',
            $readWeek() !== null => 'later_week_read',
            ! $cycle->week_start->equalTo(ReadingWeeks::latestEndedWeekStart($subscription->branch_id)) => 'week_locked',
            $this->awaitsReentry($subscription, $cycle->week_start) => 'reentry_pending',
            $currentReading < $previous() => 'below_previous',
            ReadingConsumption::isImpossibleConsumption(ReadingConsumption::consumptionBetween($previous(), $currentReading)) => 'impossible_consumption',
            default => null,
        };
    }

    /** An earlier week's reading was cleared and must be entered again first (RecordReading refuses until then). */
    private function awaitsReentry(Subscription $subscription, CarbonInterface $weekStart): bool
    {
        return $subscription->meterReadings()->where('week_start', '<', $weekStart)->where('requires_reentry', true)->exists();
    }

    /**
     * A supervisor's decision to save a held reading as the week's reading,
     * after checking again that the week is still open, the subscription has
     * no reading for that week or a later one, and the value fits. Returns why it cannot be
     * saved, or null once it is.
     */
    public function accept(ReadingSubmission $submission, User $reviewer, ?string $note): ?string
    {
        return DB::transaction(function () use ($submission, $reviewer, $note): ?string {
            $held = ReadingSubmission::query()->with('cycle')->lockForUpdate()->findOrFail($submission->id);

            if ($held->status !== ReadingSubmissionStatus::NeedsReview) {
                return __('This reading was already reviewed.');
            }

            $subscription = Subscription::query()->with(['tariff', 'circuitBreaker', 'standingDiscount'])->lockForUpdate()->findOrFail($held->subscription_id);
            $weekStart = $held->cycle->week_start;
            $previous = $subscription->previousReadingBefore($weekStart);
            $why = match (true) {
                ! $weekStart->equalTo(ReadingWeeks::latestEndedWeekStart($subscription->branch_id)) => __(ReadingSubmission::ISSUES['week_locked']),
                $subscription->status !== SubscriptionStatus::Active => __(ReadingSubmission::ISSUES['not_on_box']),
                $subscription->meterReadings()->whereDate('week_start', '>=', $weekStart->toDateString())->exists() => __(ReadingSubmission::ISSUES['already_read']),
                $this->awaitsReentry($subscription, $weekStart) => __(ReadingSubmission::ISSUES['reentry_pending']),
                $held->current_reading < $previous => __(ReadingSubmission::ISSUES['below_previous']),
                ReadingConsumption::isImpossibleConsumption(ReadingConsumption::consumptionBetween($previous, $held->current_reading)) => __(ReadingSubmission::ISSUES['impossible_consumption']),
                default => null,
            };

            if ($why !== null) {
                return $why;
            }

            $meterReading = RecordReading::handle($subscription, $weekStart, $held->current_reading, $held->user, $held->notes, $held->operation_id);
            $held->update([
                'status' => ReadingSubmissionStatus::Accepted,
                'meter_reading_id' => $meterReading->id,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
                'review_note' => $note,
            ]);

            return null;
        });
    }

    /**
     * A supervisor's decision not to use a held reading. It stays on record.
     */
    public function reject(ReadingSubmission $submission, User $reviewer, ?string $note): bool
    {
        return DB::transaction(function () use ($submission, $reviewer, $note): bool {
            $held = ReadingSubmission::query()->lockForUpdate()->findOrFail($submission->id);

            if ($held->status !== ReadingSubmissionStatus::NeedsReview) {
                return false;
            }

            $held->update(['status' => ReadingSubmissionStatus::Rejected, 'reviewed_by' => $reviewer->id, 'reviewed_at' => now(), 'review_note' => $note]);

            return true;
        });
    }
}
