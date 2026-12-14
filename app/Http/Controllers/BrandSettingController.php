<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateBrandRequest;
use App\Notifications\ActionCompleted;
use App\Support\Branding\Brand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * The company's name and logo, set by the Super Admin from Settings. The
 * rest of the look is Super Powers' own and not set here.
 */
class BrandSettingController extends Controller
{
    public function edit(Brand $brand): InertiaResponse
    {
        Gate::authorize('manage-brand');

        return Inertia::render('Settings/Appearance', [
            'profile' => [
                'name' => $brand->profile()['name'],
                'nameEnglish' => $brand->profile()['nameEnglish'],
                'hasOwnLogo' => $brand->hasOwnLogo(),
            ],
            'logoRules' => ['types' => Brand::LOGO_TYPES, 'maxKilobytes' => Brand::MAX_LOGO_KILOBYTES, 'maxPixels' => Brand::MAX_LOGO_PIXELS],
        ]);
    }

    public function update(UpdateBrandRequest $request, Brand $brand): RedirectResponse
    {
        $brand->update(
            $request->validated('name'),
            $request->validated('nameEnglish'),
            $request->file('logo'),
            $request->boolean('remove_logo'),
        );

        $request->user()->notify(new ActionCompleted('brand-updated'));

        return redirect()->route('settings.appearance.edit')->with('status', 'brand-updated');
    }
}
