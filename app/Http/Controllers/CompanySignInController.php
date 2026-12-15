<?php

namespace App\Http\Controllers;

use App\Http\Requests\CompanySignInRequest;
use App\Models\Tenant;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * The landing page's «sign in» on the platform's own domain: companies sign
 * in on their own address, so the visitor gives the company's code and is
 * sent to that company's sign-in. No list of companies is ever shown.
 */
class CompanySignInController extends Controller
{
    /** The code step, with the field app's download when a release is out (the page also offers the web app). */
    public function create(MobileAppDownloadController $app): Response
    {
        return Inertia::render('Landing/CompanySignIn', [
            'appDownloadUrl' => $app->release() === null ? null : route('landing.app.download'),
        ]);
    }

    public function store(CompanySignInRequest $request): HttpResponse
    {
        $tenant = Tenant::query()->with('domains')->find($request->validated('code'));
        $domain = $tenant?->primaryDomain();

        if ($domain === null) {
            throw ValidationException::withMessages(['code' => 'لم نجد شركة بهذا الرمز. تأكد منه أو اسأل مدير شركتك.']);
        }

        // HTTPS in production; elsewhere as the platform is reached now (scheme and port), so a local setup works.
        $origin = app()->isProduction() ? "https://{$domain}" : $request->getScheme().'://'.$domain.(in_array($request->getPort(), [80, 443], true) ? '' : ':'.$request->getPort());

        return Inertia::location("{$origin}/login");
    }
}
