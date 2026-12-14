<?php

namespace App\Support\Api;

/**
 * The builds the app must be at least, and where to update it, for API v2's
 * `GET /app/version` and its 426 answers. Read from the same settings as
 * the field app's first API (MOBILE_APP_MIN_BUILD, MOBILE_APP_URL) until
 * the platform keeps them per platform.
 */
class AppVersion
{
    /**
     * @return array{min_build: int, latest_build: int, latest_version: ?string, store_url: ?string, message: ?string}
     */
    public static function payload(): array
    {
        $minimum = max(0, (int) config('powercollect.mobile_app_min_build'));

        return [
            'min_build' => $minimum,
            'latest_build' => $minimum,
            'latest_version' => null,
            'store_url' => config('powercollect.mobile_app_url') ?: null,
            'message' => $minimum > 0 ? __('Update the app to the latest version; readings and drafts saved on the device stay as they are.') : null,
        ];
    }
}
