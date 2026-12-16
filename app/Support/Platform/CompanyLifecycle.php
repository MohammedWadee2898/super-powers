<?php

namespace App\Support\Platform;

use App\Enums\TenantStatus;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Reports\DailySeries;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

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

    /**
     * The business day (config app.business_timezone, Gaza), as a date like
     * the stored ones: every lifecycle date is counted from it, so the day
     * turns at the companies' midnight, not the server's.
     */
    public static function today(): Carbon
    {
        return Carbon::parse(DailySeries::today()->toDateString());
    }

    /** Days from the business day to the last open day: 0 on it, negative after it. */
    public static function daysLeft(CarbonInterface $endsOn): int
    {
        return (int) self::today()->diffInDays(Carbon::parse($endsOn->toDateString()), false);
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

    /**
     * Companies closed (suspended or cancelled) before the lifecycle kept
     * since when: their archive clock starts now, at the deploy, never from
     * an older date, which would archive them all on the first night.
     *
     * @return int how many clocks were started
     */
    public static function startArchiveClocks(): int
    {
        $started = 0;

        Tenant::query()->whereIn('status', TenantStatus::closed())->each(function (Tenant $tenant) use (&$started): void {
            if ($tenant->getAttribute('suspended_at') === null) {
                $tenant->forceFill(['suspended_at' => now()->toIso8601String()])->save();
                $started++;
            }
        });

        return $started;
    }

    /** Whether an open company's end and grace are both behind it: it is to be suspended. */
    public function isPastGrace(Tenant $tenant): bool
    {
        $endsOn = $tenant->isActive() ? $tenant->endsOn() : null;

        return $endsOn !== null && self::daysLeft($endsOn) < -self::graceDays();
    }

    /**
     * The current company's subscription as its Super Admins see it (the
     * web banner, API v2 `/me`); null for anyone else or outside a company.
     *
     * @return array{ends_on: string, days_left: int, state: string, on_trial: bool, grace_ends_on: string}|null
     */
    public function forUser(?User $user): ?array
    {
        return $user?->isSuperAdmin() && tenancy()->initialized ? $this->subscription(tenant()) : null;
    }
}
