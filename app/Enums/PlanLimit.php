<?php

namespace App\Enums;

use App\Models\Branch;
use App\Models\Subscription;
use App\Models\User;

/**
 * A plan's numeric limits, checked when a company adds one more.
 */
enum PlanLimit: string
{
    case Subscriptions = 'max_subscriptions';
    case Branches = 'max_branches';
    case Users = 'max_users';

    public function label(): string
    {
        return match ($this) {
            self::Subscriptions => 'Plan limit: subscriptions',
            self::Branches => 'Plan limit: branches',
            self::Users => 'Plan limit: users',
        };
    }

    /**
     * How many the company has now, in every branch (a limit is the whole
     * company's, whatever address it is opened on). Archived subscriptions
     * keep no place.
     */
    public function used(): int
    {
        return match ($this) {
            self::Subscriptions => Subscription::query()->acrossBranches()->whereNull('archived_at')->count(),
            self::Branches => Branch::query()->acrossBranches()->count(),
            self::Users => User::query()->acrossBranches()->count(),
        };
    }
}
