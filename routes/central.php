<?php

use App\Http\Controllers\Api\V2\TenantResolveController;
use App\Http\Controllers\CompanySignInController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\MobileAppDownloadController;
use App\Http\Controllers\Platform\AuditLogController;
use App\Http\Controllers\Platform\CompanyController;
use App\Http\Controllers\Platform\IdentityController;
use App\Http\Controllers\Platform\PlanController;
use App\Http\Controllers\Platform\PlatformSessionController;
use App\Http\Controllers\Platform\SignupRequestController;
use App\Http\Controllers\Platform\TenantPaymentController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| The platform's own routes
|--------------------------------------------------------------------------
|
| Served only on the central domains (TENANCY_CENTRAL_DOMAINS), outside any
| company, with the `central` middleware group: the landing page at / and
| the platform panel under /panel (the `platform` guard). The company
| routes (web.php, api.php) answer 404 there, and these answer 404 on a
| company's address. The first central domain is the platform's main
| address, whose routes are named; the others answer the same pages. Its
| /login is a step that sends a visitor on to their company's own sign-in.
|
*/

foreach (config('tenancy.central_domains') as $index => $domain) {
    Route::domain($domain)->middleware('central')->name($index === 0 ? '' : "central-{$index}.")->group(function (): void {
        Route::get('/', [LandingController::class, 'show'])->name('landing.show');
        Route::post('/requests', [LandingController::class, 'store'])->name('landing.requests.store');
        Route::get('/app/download', [MobileAppDownloadController::class, 'download'])->middleware('throttle:12,1')->name('landing.app.download');
        Route::get('/login', [CompanySignInController::class, 'create'])->name('company-sign-in');
        Route::post('/login', [CompanySignInController::class, 'store'])->middleware('throttle:10,1')->name('company-sign-in.store');

        Route::prefix('panel')->name('platform.')->group(function (): void {
            Route::middleware('guest:platform')->group(function (): void {
                Route::get('/login', [PlatformSessionController::class, 'create'])->name('login');
                // Five wrong tries per email and address (PlatformLoginRequest), and no more than twenty tries a minute from one address.
                Route::post('/login', [PlatformSessionController::class, 'store'])->middleware('throttle:20,1')->name('login.store');
            });

            Route::middleware('auth:platform')->group(function (): void {
                Route::post('/logout', [PlatformSessionController::class, 'destroy'])->name('logout');

                Route::get('/', [CompanyController::class, 'index'])->name('companies.index');
                Route::get('/plans', [PlanController::class, 'index'])->name('plans.index');

                // Before the company's own page, which would take «create» for a company code.
                Route::middleware('platform.area:companies')->group(function (): void {
                    Route::get('/companies/create', [CompanyController::class, 'create'])->name('companies.create');
                    Route::post('/companies', [CompanyController::class, 'store'])->name('companies.store');
                    Route::get('/provisionings/{provisioning}', [CompanyController::class, 'provisioning'])->name('provisionings.show');
                    Route::post('/provisionings/{provisioning}/copied', [CompanyController::class, 'credentialsCopied'])->name('provisionings.copied');
                    Route::put('/companies/{tenant}/status', [CompanyController::class, 'updateStatus'])->name('companies.status');
                    Route::put('/companies/{tenant}/contact', [CompanyController::class, 'updateContact'])->name('companies.contact');
                    // «أرشفة الآن»: a suspended or cancelled company, after a final backup (CompanyArchive).
                    Route::post('/companies/{tenant}/archive', [CompanyController::class, 'archive'])->middleware('throttle:6,1')->name('companies.archive');
                    // An archived company only, its code typed, after a fresh backup (DeleteCompanyRequest, CompanyArchive).
                    Route::delete('/companies/{tenant}', [CompanyController::class, 'destroy'])->middleware('throttle:6,1')->name('companies.destroy');
                });

                Route::get('/companies/{tenant}', [CompanyController::class, 'show'])->name('companies.show');

                Route::middleware('platform.area:billing')->group(function (): void {
                    Route::put('/companies/{tenant}/plan', [CompanyController::class, 'updatePlan'])->name('companies.plan');
                    Route::post('/companies/{tenant}/payments', [TenantPaymentController::class, 'store'])->name('companies.payments.store');
                    Route::get('/payments/{payment}', [TenantPaymentController::class, 'show'])->name('payments.show');
                    Route::post('/payments/{payment}/undo', [TenantPaymentController::class, 'undo'])->name('payments.undo');
                });

                Route::middleware('platform.area:plans')->group(function (): void {
                    Route::get('/plans/create', [PlanController::class, 'create'])->name('plans.create');
                    Route::post('/plans', [PlanController::class, 'store'])->name('plans.store');
                    Route::get('/plans/{plan}/edit', [PlanController::class, 'edit'])->name('plans.edit');
                    Route::put('/plans/{plan}', [PlanController::class, 'update'])->name('plans.update');
                    Route::delete('/plans/{plan}', [PlanController::class, 'destroy'])->name('plans.destroy');
                });

                Route::middleware('platform.area:requests')->group(function (): void {
                    Route::get('/requests', [SignupRequestController::class, 'index'])->name('requests.index');
                    Route::put('/requests/{signupRequest}', [SignupRequestController::class, 'update'])->name('requests.update');
                });

                Route::middleware('platform.area:identity')->group(function (): void {
                    Route::get('/identity', [IdentityController::class, 'edit'])->name('identity.edit');
                    Route::post('/identity', [IdentityController::class, 'update'])->name('identity.update');
                });

                Route::get('/audit', [AuditLogController::class, 'index'])->middleware('platform.area:audit')->name('audit.index');
            });
        });
    });

    // The app's company code, turned into the company's own address (API v2).
    Route::domain($domain)->get('/api/v2/tenants/resolve', TenantResolveController::class)->middleware('throttle:v2-resolve');
}

// The platform's health, on every address and outside any company (IdentifyTenant lets it through).
Route::get('/health', HealthController::class)->middleware('throttle:60,1')->name('health');
