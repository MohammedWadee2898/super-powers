<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreSignupRequest;
use App\Support\Landing\PlaceholderPlans;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The platform's public landing page and the subscription request sent from it.
 */
class LandingController extends Controller
{
    /**
     * The landing page, in the platform's identity, with the plans on offer.
     */
    public function show(): Response
    {
        $platform = json_decode((string) file_get_contents(resource_path('brand/platform.json')), true);

        return Inertia::render('Landing/Index', [
            'platform' => [...$platform['company'], 'logos' => $platform['logos']],
            'plans' => PlaceholderPlans::all(),
            'whatsappNumber' => config('landing.whatsapp_number') ?: null,
        ]);
    }

    /**
     * Receive a company's request to join.
     *
     * Seam: a later phase stores the request in `signup_requests` and notifies
     * the platform dashboard (SYSTEM-DESIGN.md, section 12). Until then it is
     * only written to the log.
     */
    public function store(StoreSignupRequest $request): RedirectResponse
    {
        Log::info('Landing subscription request received.', $request->validated());

        Inertia::flash('signupRequestSent', true);

        return to_route('landing.show');
    }
}
