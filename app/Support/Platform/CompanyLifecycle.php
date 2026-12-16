<?php

namespace App\Support\Platform;

use App\Enums\TenantStatus;
use App\Models\Tenant;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Where a company stands in its subscription to the platform, from the end
 * of its trial or plan (Tenant::endsOn) and the lifecycle settings
 * (config/platform.php): working, ending soon (within the first reminder),
 * in its grace after the end (still working, warned), then suspended by
 * platform:expire-companies, archived by platform:archive-companies.
 */
class CompanyLifecycle
{
    public const ACTIVE = 'active';

    public const ENDING_SOON = 'ending_soon';

    public const GRACE = 'grace';

    public static function graceDays(): int
    {
        return max(0, (int) config('platform.grace_days'));
    }

    /**
     * The reminder thresholds, the earliest first (7, 3, 1).
     *
     * @return list<int>
     */
    public static function reminderDays(): array
    {
        $days = array_map('intval', (array) config('platform.reminder_days'));
        rsort($days);

        return array_values(array_filter($days, fn (int $day): bool => $day > 0));
    }

    /** How many days ahead counts as ending soon: the earliest reminder (7 by default). */
    public static function endingSoonDays(): int
    {
        return self::reminderDays()[0] ?? 7;
    }

    /**
     * The company's subscription as its admins see it (web banner, API v2
     * `/me`): its last open day, the days left (negative in grace) and its
     * state; null for a company without an end (no plan, an open-ended plan,
     * the adopted install) or one that is closed.
     *
     * @return array{ends_on: string, days_left: int, state: string, on_trial: bool, grace_ends_on: string}|null
     */
    public function subscription(Tenant $tenant): ?array
    {
        $endsOn = $tenant->isActive() ? $tenant->endsOn() : null;

        if ($endsOn === null) {
            return null;
        }

        $daysLeft = self::daysLeft($endsOn);

        return [
            'ends_on' => $endsOn->toDateString(),
            'days_left' => $daysLeft,
            'state' => match (true) {
                $daysLeft < 0 => self::GRACE,
                $daysLeft <= self::endingSoonDays() => self::ENDING_SOON,
                default => self::ACTIVE,
            },
            'on_trial' => $tenant->status === TenantStatus::Trial,
            'grace_ends_on' => $endsOn->copy()->addDays(self::graceDays())->toDateString(),
        ];
    }

    /** Days from today to the last open day: 0 on it, negative after it. */
    public static function daysLeft(CarbonInterface $endsOn): int
    {
        return (int) today()->diffInDays($endsOn->copy()->startOfDay(), false);
    }

    /** The days left in Arabic words: «اليوم», «غداً», «بعد 3 أيام». */
    public static function inDays(int $days): string
    {
        return match (true) {
            $days <= 0 => __('Ends today'),
            $days === 1 => __('Ends tomorrow'),
            $days === 2 => __('Ends in two days'),
            $days <= 10 => __('Ends in :count days (3 to 10)', ['count' => $days]),
            default => __('Ends in :count days', ['count' => $days]),
        };
    }

    /** Whether an open company's end and grace are both behind it: it is to be suspended. */
    public function isPastGrace(Tenant $tenant): bool
    {
        $endsOn = $tenant->isActive() ? $tenant->endsOn() : null;

        return $endsOn !== null && self::daysLeft($endsOn) < -self::graceDays();
    }

    /**
     * The open companies that end within the first reminder or are in their
     * grace, soonest first, as the panel's «تنتهي قريبًا» list.
     *
     * @param  Collection<int, Tenant>  $companies  with their plans
     * @return Collection<int, Tenant>
     */
    public function endingSoon(Collection $companies): Collection
    {
        return $companies
            ->filter(fn (Tenant $tenant): bool => in_array($this->subscription($tenant)['state'] ?? null, [self::ENDING_SOON, self::GRACE], true))
            ->sortBy(fn (Tenant $tenant): string => $tenant->endsOn()->toDateString())
            ->values();
    }
}
