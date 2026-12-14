<?php

namespace App\Support\Subscriptions;

use App\Models\Subscription;
use App\Models\User;
use App\Notifications\ActionCompleted;
use Illuminate\Support\Facades\DB;

/**
 * Changing a subscription's mobile number, from the website's list or the
 * app: the number the list shows is changed, the subscription's own
 * number when it has one, otherwise the personal number (which every
 * subscription of the same person shares).
 */
class SubscriptionPhone
{
    public static function update(Subscription $subscription, string $phone, User $actor): void
    {
        $field = filled($subscription->subscription_phone) ? 'subscription_phone' : 'phone';

        DB::transaction(function () use ($subscription, $field, $phone): void {
            $subscription->profile()->lockForUpdate()->first();
            $subscription->update([$field => $phone]);
        });

        // After the save committed: a failing bell line is reported, never a 5xx that the app would send again.
        rescue(fn () => $actor->notify(new ActionCompleted('subscription-phone-updated', $subscription->displayName())));
    }
}
