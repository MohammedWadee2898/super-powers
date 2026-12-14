<?php

namespace App\Http\Middleware;

use App\Models\MobileAccessToken;
use App\Support\Api\ApiError;
use App\Support\Branches\BranchViewContext;
use App\Support\UserDeviceAccess;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * API v2's token check: the same token, expiry, account and device-limit
 * rules as the field app's first API, answered in the v2 error shape. A
 * Super Admin's work branch is the one chosen on this token (PUT
 * /me/work-branch), where the website keeps it in the session.
 */
class AuthenticateApiV2Token extends AuthenticateMobileToken
{
    protected const SIGN_OUT_ROUTES = ['v2.auth.logout'];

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
