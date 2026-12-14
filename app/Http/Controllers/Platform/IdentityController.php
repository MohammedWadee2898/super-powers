<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\UpdatePlatformIdentityRequest;
use App\Models\PlatformAuditLog;
use App\Support\Platform\PlatformIdentity;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The platform's own name and logos, as the landing page and the panel show
 * them (UpdatePlatformIdentityRequest says which files are taken).
 */
class IdentityController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('Platform/Identity');
    }

    public function update(UpdatePlatformIdentityRequest $request, PlatformIdentity $identity): RedirectResponse
    {
        $logos = $request->logos();
        $identity->update($request->safe()->only(PlatformIdentity::NAMES), $logos);
        PlatformAuditLog::record('identity.updated', details: ['logos' => array_keys($logos)]);

        return back()->with('status', 'تم حفظ هوية المنصة.');
    }
}
