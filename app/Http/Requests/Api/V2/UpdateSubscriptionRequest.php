<?php

namespace App\Http\Requests\Api\V2;

use App\Http\Requests\UpdateSubscriptionRequest as WebUpdateSubscriptionRequest;
use App\Models\Subscription;

/**
 * The website's subscription edit (its rules and SubscriptionPolicy::update),
 * for the subscription in the address. One outside the user's branches is
 * not found.
 */
class UpdateSubscriptionRequest extends WebUpdateSubscriptionRequest
{
    protected function prepareForValidation(): void
    {
        $this->route()->setParameter('subscription', Subscription::query()->visibleTo($this->user())->findOrFail($this->route('subscription')));

        parent::prepareForValidation();
    }
}
