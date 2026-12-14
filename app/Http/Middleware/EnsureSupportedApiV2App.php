<?php

namespace App\Http\Middleware;

use App\Support\Api\ApiError;
use App\Support\Api\AppVersion;
use Symfony\Component\HttpFoundation\Response;

/**
 * API v2's minimum build: the same `powercollect.mobile_app_min_build` rule,
 * answered as `upgrade_required` with what the update screen shows.
 */
class EnsureSupportedApiV2App extends EnsureSupportedMobileApp
{
    protected const SIGN_OUT_ROUTES = ['v2.auth.logout'];

    protected function outdated(): Response
    {
        throw new ApiError(Response::HTTP_UPGRADE_REQUIRED, 'upgrade_required', self::OUTDATED_MESSAGE, ['update' => AppVersion::payload()]);
    }
}
