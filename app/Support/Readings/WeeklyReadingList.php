<?php

namespace App\Support\Readings;

use App\Enums\PermissionKey;
use App\Enums\SubscriptionStatus;
use App\Models\MeterReading;
use App\Models\ReadingAssignment;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;

/**
 * The field app's weekly readings: one week's reading (or its absence) for
 * each subscription the user may see. Someone who may not browse earlier
 * weeks always gets the latest one; a reader without the readings view
 * sees only the boxes assigned to them that week.
 */
class WeeklyReadingList
{
    /**
     * @param  array{week?: ?string, search?: ?string, subscription_status?: ?string}  $filters
     * @return array{week_start: string, week_end: string, week_options: array<int, mixed>, subscriptions: LengthAwarePaginator<int, Subscription>, rows: list<array<string, mixed>>}
     */
    public static function page(User $user, array $filters, int $perPage): array
    {
        $branchId = $user->branch_id;
        $canBrowseWeeks = $user->can('browseWeeks', MeterReading::class);
        $weekStart = isset($filters['week']) && $canBrowseWeeks
            ? ReadingWeeks::weekStartFor(Carbon::parse($filters['week']), $branchId)
            : ReadingWeeks::latestEndedWeekStart($branchId);
        $week = $weekStart->toDateString();
        $search = trim($filters['search'] ?? '');
        $subscriptions = Subscription::query()
            ->visibleTo($user)
            ->when(! $user->hasPermission(PermissionKey::ViewMeterReadings), fn ($query) => $query->whereIn('meter_box_id',
                ReadingAssignment::query()->forMobileReader($user)->whereHas('cycle', fn ($cycles) => $cycles->whereDate('week_start', $week))->select('meter_box_id')))
            ->when(($filters['subscription_status'] ?? 'active') !== 'all', fn ($query) => $query->where('status', $filters['subscription_status'] ?? SubscriptionStatus::Active))
            ->with([
                'meterBox:id,box_number',
                'meterReadings' => fn ($query) => $query->visibleTo($user)
                    ->whereDate('week_start', '<=', $week)->orderByDesc('week_start')->limit(1),
            ])
            ->matchingSearch($search)
            ->orderBy('full_name')->orderBy('id')->paginate($perPage);

        return [
            'week_start' => $week,
            'week_end' => ReadingWeeks::weekEndFor($weekStart, $branchId)->toDateString(),
            'week_options' => ReadingWeeks::recentWeekOptions($branchId, $canBrowseWeeks ? 8 : 1),
            'subscriptions' => $subscriptions,
            'rows' => $subscriptions->getCollection()->map(function (Subscription $subscription) use ($week): array {
                $latest = $subscription->meterReadings->first();
                $reading = $latest?->week_start->toDateString() === $week ? $latest : null;

                return [
                    'id' => $subscription->id,
                    'full_name' => $subscription->displayName(),
                    'subscription_status' => $subscription->status->value,
                    'subscription_status_label' => __($subscription->status->label()),
                    'account_number' => $subscription->account_number,
                    'meter_box_number' => $subscription->meterBox?->box_number,
                    'previous_reading' => $reading?->previous_reading ?? $latest?->nextPreviousReading() ?? $subscription->initial_reading,
                    'current_reading' => $reading?->current_reading,
                    'consumption' => $reading?->consumption,
                    'amount_due' => $reading?->amount_due,
                    'status' => $reading?->status->value,
                ];
            })->values()->all(),
        ];
    }
}
