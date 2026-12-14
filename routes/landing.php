<?php

use App\Http\Controllers\LandingController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Platform Landing Routes
|--------------------------------------------------------------------------
|
| The Super Powers public landing page and its subscription request form.
| Mounted at /landing for now so the app's own / keeps sending visitors to
| the sign-in or the dashboard; the multi-tenancy phase moves this file to
| the platform's central domain.
|
*/

Route::get('/landing', [LandingController::class, 'show'])->name('landing.show');
Route::post('/landing/requests', [LandingController::class, 'store'])->middleware('throttle:10,10')->name('landing.requests.store');
