<?php

namespace App\Support\Subscriptions;

use App\Enums\PlanLimit;
use App\Enums\SubscriptionStatus;
use App\Http\Requests\StoreSubscriptionRequest;
use App\Http\Requests\UpdateSubscriptionRequest;
use App\Models\Subscription;
use App\Notifications\ActionCompleted;
use App\Support\Platform\PlanFeatures;
use App\Support\Reports\DailySeries;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Registering a subscription and saving its changes, after the request's
 * own rules (StoreSubscriptionRequest, UpdateSubscriptionRequest): the
 * website's forms and API v2 both save through here, so the branch, the
 * dates, the permission-bound fields, the plan's limit and the fee are
 * handled once.
 */
class SubscriptionRegistration
{
    public function __construct(private PlanFeatures $plan) {}

    /**
     * A new subscription in the actor's work branch (a Super Admin's choice
     * of branch), on a source subscription's profile when one is given, and
     * charged the fee when asked, within the plan's limit.
     */
    public function register(StoreSubscriptionRequest $request): Subscription
    {
        $actor = $request->user();
        $data = $request->safe()->except(['charge_subscription_fee', 'source_subscription_id']);
        $chargeSubscriptionFee = $request->boolean('charge_subscription_fee');
        $sourceSubscription = $request->sourceSubscription();

        if (! $actor->isSuperAdmin()) {
            $data['branch_id'] = $actor->workBranchId();
        }

        $data['registered_by'] = $actor->id;
        // A subscription connected when registered starts today, unless a date was picked.
        if ($data['status'] === SubscriptionStatus::Active->value && blank($data['subscription_date'] ?? null)) {
            $data['subscription_date'] = DailySeries::today()->toDateString();
        }
        $data = SubscriptionPage::enforceMinimumChargePermission($actor, $data);
        $data = SubscriptionPage::enforceKilowattPricePermission($actor, $data);

        $subscription = $this->plan->withRoomFor(PlanLimit::Subscriptions, fn (): Subscription => DB::transaction(function () use ($data, $actor, $chargeSubscriptionFee, $sourceSubscription): Subscription {
            $subscription = new Subscription($data);

            if ($sourceSubscription !== null) {
                $profile = $sourceSubscription->profile()->lockForUpdate()->firstOrFail();
                $subscription->profile()->associate($profile);
            }

            $subscription->save();

            if ($chargeSubscriptionFee) {
                SubscriptionPage::chargeSubscriptionFee($subscription, $actor);
            }

            return $subscription;
        }));

        $actor->notify(new ActionCompleted('subscription-created', $subscription->displayName()));

        return $subscription;
    }

    /**
     * Saves the edit form, re-checking SubscriptionPolicy::update on the
     * locked row, and charges the fee when asked and not charged yet.
     */
    public function change(UpdateSubscriptionRequest $request, Subscription $subscription): Subscription
    {
        $actor = $request->user();
        $data = $request->safe()->except(['charge_subscription_fee']);
        $data = SubscriptionPage::enforceMinimumChargePermission($actor, $data, $subscription);
        $data = SubscriptionPage::enforceKilowattPricePermission($actor, $data, $subscription);
        // Only a subscription without the fee on the account is validated for charging it.
        $chargeSubscriptionFee = (bool) $request->validated('charge_subscription_fee', false);

        // Activating a subscription who was not active starts their subscription today, unless a date was picked;
        // one who had been active before is connected again, keeping the day they first subscribed.
        if ($data['status'] === SubscriptionStatus::Active->value && $subscription->status !== SubscriptionStatus::Active) {
            $dates = $subscription->datesWhenActivated();
            $datePicked = ($data['subscription_date'] ?? null) !== $subscription->subscription_date?->format('Y-m-d');
            $data = [...$data, ...($datePicked ? Arr::except($dates, 'subscription_date') : $dates)];
        }

        DB::transaction(function () use ($subscription, $data, $chargeSubscriptionFee, $actor): void {
            Subscription::query()->whereKey($subscription->id)->lockForUpdate()->firstOrFail();
            $subscription->refresh();
            Gate::forUser($actor)->authorize('update', $subscription);
            $subscription->profile()->lockForUpdate()->firstOrFail();
            $subscription->update($data);

            if ($chargeSubscriptionFee) {
                SubscriptionPage::chargeSubscriptionFee($subscription, $actor);
            }
        });
        $actor->notify(new ActionCompleted('subscription-updated', $subscription->displayName()));

        return $subscription;
    }
}
