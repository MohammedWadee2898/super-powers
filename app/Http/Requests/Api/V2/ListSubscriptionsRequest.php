<?php

namespace App\Http\Requests\Api\V2;

use App\Enums\SubscriptionStatus;
use App\Http\Requests\ListMobileSubscriptionsRequest;
use App\Support\Api\Paginated;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * Finding subscriptions (v1's rule), with the phase 5b browsing filters:
 * status, what the balance is, and the meter box.
 */
class ListSubscriptionsRequest extends ListMobileSubscriptionsRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            ...Paginated::rules(),
            'status' => ['sometimes', Rule::in([SubscriptionStatus::Active->value, SubscriptionStatus::Suspended->value, SubscriptionStatus::Disconnected->value])],
            'balance' => ['sometimes', Rule::in(['owing', 'credit', 'zero'])],
            'meter_box_id' => ['sometimes', 'integer'],
        ];
    }
}
