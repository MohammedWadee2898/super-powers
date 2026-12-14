<?php

use App\Http\Controllers\Api\V2\TenantResolveController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| The platform's own routes
|--------------------------------------------------------------------------
|
| Served only on the central domains (TENANCY_CENTRAL_DOMAINS), outside any
| company, with the `central` middleware group. The company routes
| (web.php, api.php) answer 404 there.
|
*/

foreach (config('tenancy.central_domains') as $domain) {
    Route::domain($domain)->middleware('central')->group(function (): void {
        //
    });

    // The app's company code, turned into the company's own address (API v2).
    Route::domain($domain)->get('/api/v2/tenants/resolve', TenantResolveController::class)->middleware('throttle:v2-resolve');
}
