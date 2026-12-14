<?php

namespace App\Http\Requests\Api\V2;

use App\Http\Requests\StoreMobileCollectionRequest;
use App\Models\Subscription;

/**
 * The field app's payment (v1's rules and service), for the subscription in
 * the address and keyed by `operation_id`. A subscription outside the
 * user's branches is not found.
 */
class RecordPaymentRequest extends StoreMobileCollectionRequest
{
    protected function prepareForValidation(): void
    {
        $subscription = Subscription::query()->visibleTo($this->user())->findOrFail($this->route('subscription'));
        $this->merge(['mobile_operation_id' => $this->input('operation_id'), 'subscription_id' => $subscription->id]);

        parent::prepareForValidation();
    }
}
