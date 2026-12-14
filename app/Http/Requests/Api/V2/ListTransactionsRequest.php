<?php

namespace App\Http\Requests\Api\V2;

use App\Http\Requests\ListMobileTransactionsRequest;
use App\Models\Subscription;
use App\Support\Api\Paginated;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A subscription's statement, for someone who may view the subscription
 * (SubscriptionPolicy::view); one outside the user's branches is not found.
 */
class ListTransactionsRequest extends ListMobileTransactionsRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('view', $this->subscription());
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return Paginated::rules();
    }

    private ?Subscription $subscription = null;

    public function subscription(): Subscription
    {
        return $this->subscription ??= Subscription::query()->visibleTo($this->user())->findOrFail($this->route('subscription'));
    }
}
