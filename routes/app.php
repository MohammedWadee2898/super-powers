<?php

use App\Http\Controllers\WebAppController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| The field app on the web
|--------------------------------------------------------------------------
|
| /app on a company's address and on the platform's (where it asks for the
| company code). Static files and one page, so no session, cookies or CSRF:
| outside the web group. The company is still found by the address
| (IdentifyTenant runs for every request).
|
*/

Route::get('/app/{path?}', [WebAppController::class, 'show'])->where('path', '.*')->name('web-app');
