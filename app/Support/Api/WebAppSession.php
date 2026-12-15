<?php

namespace App\Support\Api;

use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * How the field app on the web (/app, same origin as the API) keeps its
 * session: the same device token the APK holds, but never readable by the
 * page. It travels in an HttpOnly, Secure, SameSite=Strict cookie scoped to
 * /api/v2, and a write carried by that cookie must come from this site's
 * own page (its Origin and the X-Requested-With header a cross-site form
 * cannot send). The APK's bearer token is unchanged.
 */
class WebAppSession
{
    public const COOKIE = 'sp_app_session';

    public const PATH = '/api/v2';

    /** The request header the page sends; a cross-site form or link cannot. */
    public const HEADER = 'X-Requested-With';

    /** Whether the sign-in is the web app's (it asks for the cookie instead of the token). */
    public static function wanted(Request $request): bool
    {
        return $request->input('client') === 'web';
    }

    /** The token a request carries: the APK's bearer header first, else the web app's cookie. */
    public static function token(Request $request): ?string
    {
        return $request->bearerToken() ?? self::cookieToken($request);
    }

    public static function cookieToken(Request $request): ?string
    {
        $value = $request->cookies->get(self::COOKIE);

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * A write carried by the cookie (not by a bearer header) must come from
     * this site's page: SameSite=Strict keeps other sites' requests from
     * carrying it at all, and this is the second lock.
     */
    public static function forgedWrite(Request $request): bool
    {
        if ($request->bearerToken() !== null || self::cookieToken($request) === null || in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return false;
        }

        return ! self::fromOwnPage($request);
    }

    /** Sent by this site's own page: its Origin, and the header a cross-site form cannot set. */
    public static function fromOwnPage(Request $request): bool
    {
        return $request->headers->get('Origin') === $request->getSchemeAndHttpHost() && $request->headers->has(self::HEADER);
    }

    /** The cookie holding the token, until the token's own expiry when remembered, else for the browser's session. */
    public static function cookie(string $plainTextToken, CarbonInterface $expiresAt, bool $remember, Request $request): Cookie
    {
        return Cookie::create(self::COOKIE, $plainTextToken, $remember ? $expiresAt : 0, self::PATH, null, $request->isSecure() || app()->isProduction(), true, false, Cookie::SAMESITE_STRICT);
    }

    /** The cookie removed (signing out). */
    public static function forget(Request $request): Cookie
    {
        return Cookie::create(self::COOKIE, '', 1, self::PATH, null, $request->isSecure() || app()->isProduction(), true, false, Cookie::SAMESITE_STRICT);
    }
}
