<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateSubscriptionPhoneRequest;
use App\Models\Subscription;
use App\Support\Subscriptions\SubscriptionPhone;
use Illuminate\Http\RedirectResponse;

/**
 * Changing a subscription's mobile number straight from the subscriptions
 * list, without opening their form.
 */
class SubscriptionPhoneController extends Controller
{
    public function update(UpdateSubscriptionPhoneRequest $request, Subscription $subscription): RedirectResponse
    {
        SubscriptionPhone::update($subscription, $request->validated('phone'), $request->user());

        return back()->with('status', 'subscription-phone-updated');
    }
}
