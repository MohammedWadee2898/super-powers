<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreSignupRequest;
use App\Models\Plan;
use App\Models\SignupRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The platform's public landing page, on its central domains, and the
 * subscription request sent from it.
 */
class LandingController extends Controller
{
    /** The most plans the landing page shows. */
    public const MAX_PLANS = 4;

    /**
     * The landing page, in the platform's identity (shared as `platform`),
     * with the plans the owner marked to show and the app's download.
     */
    public function show(MobileAppDownloadController $app): Response
    {
        return Inertia::render('Landing/Index', [
            'plans' => Plan::query()->where('show_on_landing', true)->ordered()->limit(self::MAX_PLANS)->get()->map->forLanding(),
            'whatsappNumber' => config('landing.whatsapp_number') ?: null,
            'appDownloadUrl' => $app->release() === null ? null : route('landing.app.download'),
        ]);
    }

    /**
     * Keep a company's request to join for the panel's inbox.
     */
    public function store(StoreSignupRequest $request): RedirectResponse
    {
        SignupRequest::query()->create([...$request->validated(), 'plan_id' => $request->validated('plan'), 'ip_address' => $request->ip()]);

        Inertia::flash('signupRequestSent', true);

        return to_route('landing.show');
    }
}
