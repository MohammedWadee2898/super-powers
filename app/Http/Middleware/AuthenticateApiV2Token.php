<?php

namespace App\Http\Middleware;

use App\Models\MobileAccessToken;
use App\Support\Api\ApiError;
use App\Support\Api\WebAppSession;
use App\Support\Branches\BranchViewContext;
use App\Support\UserDeviceAccess;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * API v2's token check: the same token, expiry, account and device-limit
 * rules as the field app's first API, answered in the v2 error shape. The
 * token is the APK's bearer header or the web app's cookie (WebAppSession). A
 * Super Admin's work branch is the one chosen on this token (PUT
 * /me/work-branch), where the website keeps it in the session.
 */
class AuthenticateApiV2Token extends AuthenticateMobileToken
{
    protected const SIGN_OUT_ROUTES = ['v2.auth.logout'];

    /**
     * The APK's bearer token, or the web app's cookie (WebAppSession); a
     * write the cookie carries from anywhere but this site's page is refused.
     */
    protected function plainTextToken(Request $request): ?string
    {
        if (WebAppSession::forgedWrite($request)) {
            throw new ApiError(403, 'forbidden', __('This request did not come from the app.'));
        }

        return WebAppSession::token($request);
    }

    protected function unauthenticated(): Response
    {
        throw ApiError::unauthenticated();
    }

    protected function auditOnly(): Response
    {
        throw new ApiError(403, 'audit_only', __('Audit-only accounts work on the website, not in the app.'));
    }

    protected function deviceLimit(): Response
    {
        throw new ApiError(401, 'device_limit', __(UserDeviceAccess::LIMIT_MESSAGE));
    }

    protected function authenticated(Request $request, MobileAccessToken $token): void
    {
        $request->attributes->set('view_branch', $token->view_branch_id !== null && BranchViewContext::available($request)
            ? $token->viewBranch()->acrossBranches()->first()
            : null);
    }
}
