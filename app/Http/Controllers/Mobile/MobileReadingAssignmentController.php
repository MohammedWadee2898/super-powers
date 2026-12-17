<?php

namespace App\Http\Controllers\Mobile;

use App\Enums\PermissionKey;
use App\Enums\ReadingAssignmentChannel;
use App\Enums\ReadingAssignmentStatus;
use App\Enums\ReadingSubmissionStatus;
use App\Enums\SubscriptionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\SyncMobileReadingsRequest;
use App\Http\Resources\Mobile\ReadingAssignmentResource;
use App\Models\Branch;
use App\Models\MeterBox;
use App\Models\ReadingAssignment;
use App\Models\ReadingCycle;
use App\Models\ReadingDistribution;
use App\Models\ReadingEntrySetting;
use App\Models\ReadingSubmission;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Api\ApiError;
use App\Support\Readings\FieldReadingSync;
use App\Support\Readings\RecurringReadingDistribution;
use App\Support\Reports\DailySeries;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The field reader's assignments for the app to keep offline, and the
 * readings it uploads for them. Assignments can be downloaded ahead of the
 * reading day and viewed, but readings are entered on the reading day only
 * (`entry_open`); each comes with a signed work authorisation that its
 * readings carry back.
 */
class MobileReadingAssignmentController extends Controller
{
    /** The most readings one upload may carry. */
    public const MAX_READINGS = 200;

    public function __construct(private FieldReadingSync $sync) {}

    /**
     * The reader's approved assignments of open cycles whose readings can
     * still be uploaded, with each box's active subscriptions. Downloading
     * marks each one downloaded at its version.
     */
    public function index(Request $request, RecurringReadingDistribution $distribution): JsonResponse
    {
        $reader = $request->user();
        abort_unless($reader->hasPermission(PermissionKey::RecordMeterReadings), 403);

        $today = DailySeries::today();
        $branch = Branch::query()->find($reader->workBranchId());
        // Only when the week is missing something: preparing takes the branch's lock, which payments wait on.
        if ($branch !== null && $distribution->needsPreparing($branch)) {
            $distribution->prepare($branch);
        }
        $leadDays = ReadingEntrySetting::forBranch($reader->workBranchId())->assignment_lead_days ?? 1;
        $assignments = ReadingAssignment::query()
            ->forMobileReader($reader)
            ->whereHas('cycle', fn (Builder $cycles) => $cycles->whereDate('reading_date', '>=', $today->copy()->subDays(ReadingCycle::SYNC_GRACE_DAYS)->toDateString()))
            ->with(['cycle', 'meterBox.subArea'])
            ->orderBy('reading_cycle_id')
            ->get()
            ->filter(fn (ReadingAssignment $assignment): bool => $today->toDateString() >= $assignment->cycle->reading_date->copy()
                ->subDays($leadDays)->toDateString())
            ->values();

        $newlyDownloaded = $assignments->reject(fn (ReadingAssignment $assignment): bool => $assignment->isDownloaded());
        if ($newlyDownloaded->isNotEmpty()) {
            DB::transaction(function () use ($newlyDownloaded, $reader): void {
                foreach ($newlyDownloaded as $assignment) {
                    $assignment->update(['downloaded_at' => now(), 'downloaded_version' => $assignment->version]);
                    $assignment->recordEvent('downloaded', $reader, $assignment->channel, $assignment->user_id);
                }
            });
        }

        return response()->json([
            'server_time' => now()->toIso8601String(),
            'business_date' => $today->toDateString(),
            'next_reading' => $branch === null ? null : $this->nextReading($reader, $branch, $distribution),
            'assignments' => $this->resources($assignments, $today->toDateString()),
        ]);
    }

    /**
     * Each assignment with its box's active subscriptions (and their last
     * readings up to the cycle's week) and its readings held for review,
     * loaded once per cycle rather than once per box.
     *
     * @param  Collection<int, ReadingAssignment>  $assignments
     * @return Collection<int, ReadingAssignmentResource>
     */
    private function resources(Collection $assignments, string $today): Collection
    {
        $held = ReadingSubmission::query()->whereIn('reading_assignment_id', $assignments->modelKeys())
            ->where('status', ReadingSubmissionStatus::NeedsReview)->latest('id')->get()->groupBy('reading_assignment_id');
        $cycleKey = fn (ReadingAssignment $assignment): string => $assignment->reading_cycle_id.':'.$assignment->branch_id;
        $subscriptions = $assignments->groupBy($cycleKey)
            ->map(function (Collection $sameCycle): Collection {
                $first = $sameCycle->first();
                $weekStart = $first->cycle->week_start->toDateString();

                return Subscription::query()
                    ->where('branch_id', $first->branch_id)
                    ->whereIn('meter_box_id', $sameCycle->pluck('meter_box_id')->unique())
                    ->where('status', SubscriptionStatus::Active)
                    ->whereNull('archived_at')
                    ->with(['meterReadings' => fn ($query) => $query->whereDate('week_start', '<=', $weekStart)->orderByDesc('week_start')->limit(4)])
                    ->orderBy('account_number')
                    ->get()
                    ->groupBy('meter_box_id');
            });

        return $assignments->map(fn (ReadingAssignment $assignment): ReadingAssignmentResource => new ReadingAssignmentResource(
            $assignment,
            $today,
            $subscriptions->get($cycleKey($assignment))?->get($assignment->meter_box_id) ?? collect(),
            $held->get($assignment->id) ?? collect(),
        ))->values();
    }

    /**
     * Upload readings taken offline. Each is answered on its own — accepted,
     * held for review or refused — and an upload retried with the same
     * operation ids is answered the same way without saving anything twice.
     */
    public function sync(SyncMobileReadingsRequest $request): JsonResponse
    {
        $reader = $request->user();

        $validated = $request->validated();

        try {
            $results = $this->sync->submit($reader, $validated['readings']);
        } catch (ApiError $error) {
            // API v2 renders it; the legacy v1 endpoint answers the same status with a plain message.
            if ($request->is('api/v2/*')) {
                throw $error;
            }

            return response()->json(['message' => $error->getMessage()], $error->status);
        }

        return response()->json(['results' => $results]);
    }

    /**
     * Preview the effective upcoming distribution without issuing work authorisations
     * or marking boxes downloaded before the configured download window.
     *
     * @return array<string, mixed>
     */
    private function nextReading(User $reader, Branch $branch, RecurringReadingDistribution $distribution): array
    {
        $upcoming = $distribution->upcoming($branch);
        $overrides = $upcoming['cycle']?->assignments()->get()->keyBy('meter_box_id') ?? collect();
        $boxIds = ReadingDistribution::query()->where('branch_id', $branch->id)
            ->where('channel', ReadingAssignmentChannel::Mobile)->where('user_id', $reader->id)
            ->whereNotIn('meter_box_id', $overrides->keys())->pluck('meter_box_id')
            ->merge($overrides->filter(fn (ReadingAssignment $assignment): bool => $assignment->status === ReadingAssignmentStatus::Approved
                && $assignment->channel === ReadingAssignmentChannel::Mobile && $assignment->user_id === $reader->id)->keys());
        $active = fn (Builder $subscriptions) => $subscriptions->where('branch_id', $branch->id)
            ->where('status', SubscriptionStatus::Active)->whereNull('archived_at');
        $boxes = MeterBox::query()->where('branch_id', $branch->id)->whereIn('id', $boxIds)
            ->whereHas('subscriptions', $active)->withCount(['subscriptions as subscribers' => $active])
            ->with(['subArea', 'subscriptions' => fn (HasMany $subscriptions): Builder => $active($subscriptions->getQuery())->orderBy('account_number')])
            ->orderBy('name')->orderBy('name_suffix')->orderBy('box_number')->get();

        return [
            'reading_date' => $upcoming['readingDate']->toDateString(),
            'boxes' => $boxes->map(fn (MeterBox $box): array => [
                'id' => $box->id, 'name' => $box->displayName(), 'number' => $box->box_number,
                'location' => $box->location, 'sub_area_id' => $box->sub_area_id,
                'sub_area_name' => $box->subArea?->name, 'subscribers' => (int) $box->subscribers,
                'subscriptions' => $box->subscriptions->map(fn (Subscription $subscription): array => [
                    'id' => $subscription->id, 'name' => $subscription->displayName(),
                    'account_number' => $subscription->account_number, 'phone' => $subscription->contactPhone(),
                ])->values(),
            ])->values(),
        ];
    }
}
