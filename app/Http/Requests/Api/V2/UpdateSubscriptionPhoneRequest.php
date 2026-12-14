<?php

namespace App\Http\Requests\Api\V2;

use App\Http\Requests\UpdateSubscriptionPhoneRequest as WebUpdateSubscriptionPhoneRequest;
use App\Models\Subscription;

/**
 * The website's phone change (its rule and SubscriptionPolicy::update), for
 * the subscription in the address. One outside the user's branches is not
 * found.
 */
class UpdateSubscriptionPhoneRequest extends WebUpdateSubscriptionPhoneRequest
{
    protected function prepareForValidation(): void
    {
        $this->route()->setParameter('subscription', Subscription::query()->visibleTo($this->user())->findOrFail($this->route('subscription')));

        parent::prepareForValidation();
    }
}
