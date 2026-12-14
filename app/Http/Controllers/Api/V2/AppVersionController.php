<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Support\Api\AppVersion;
use Illuminate\Http\JsonResponse;

class AppVersionController extends Controller
{
    /**
     * The lowest build served and where to update. Never 426 itself, so an
     * app too old to be served can still read why and where to update.
     */
    public function __invoke(): JsonResponse
    {
        return response()->json(AppVersion::payload());
    }
}
