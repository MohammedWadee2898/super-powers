<?php

namespace App\Support\Tenancy;

use App\Support\Api\ApiError;
use App\Support\Api\ApiErrors;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use PDOException;
use Stancl\Tenancy\Events\RevertedToCentralContext;
use Stancl\Tenancy\Exceptions\TenantDatabaseDoesNotExistException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * A company whose database is gone (dropped, or not yet restored) answers
 * 503 "The company is temporarily unavailable" — a page on the website and the JSON error
 * in the APIs — instead of a 500. It is still reported in full, marked with
 * the company it belongs to.
 */
class MissingCompanyDatabase
{
    /**
     * Whether the failure is the company's database not existing: MySQL's
     * 1049 "Unknown database" or PostgreSQL's 3D000 on the company's
     * connection, by the driver's codes only (a query's message carries its
     * bound values, which a user can choose).
     */
    public static function matches(Throwable $exception): bool
    {
        if (! tenancy()->initialized) {
            return false;
        }

        for ($current = $exception; $current !== null; $current = $current->getPrevious()) {
            if ($current instanceof TenantDatabaseDoesNotExistException) {
                return true;
            }
            if ($current instanceof QueryException && $current->getConnectionName() !== 'tenant') {
                return false;
            }
            if ($current instanceof PDOException) {
                $driverCode = $current->errorInfo[1] ?? null;
                $state = $current->errorInfo[0] ?? (string) $current->getCode();

                return $driverCode === 1049 || (int) $current->getCode() === 1049 || $state === '3D000';
            }
        }

        return false;
    }

    /**
     * What its report carries: the company it belongs to and what failed.
     *
     * @return array{tenant_id: mixed, company_problem: string}
     */
    public static function context(): array
    {
        return ['tenant_id' => tenant('id'), 'company_problem' => 'database_missing'];
    }

    /**
     * The answer, after leaving the company so no error page reads its database.
     */
    public static function render(Request $request): Response
    {
        self::leaveTheCompany();
        $message = __('The company is temporarily unavailable');
        $headers = ['Retry-After' => '300'];

        if (ApiErrors::handles($request)) {
            return ApiErrors::render(new ApiError(503, 'server_error', $message, headers: $headers), $request);
        }
        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json(['message' => $message], 503, $headers);
        }

        return response()->view('errors.company-unavailable', ['message' => $message], 503, $headers);
    }

    /**
     * Back to the central context, whatever stage opening the company reached.
     *
     * Opening can fail halfway: with the database missing the first bootstrapper throws, the company is already marked
     * as opened, yet none of the others ran. `end()` then reverts all of them, and a bootstrapper that never ran has
     * nothing to revert to (the filesystem one reads paths it saved on the way in and throws "Undefined array key").
     * So after a clean `end()` nothing more is done; when it throws, each bootstrapper is reverted on its own and a
     * failure of one is ignored (it is not a second error worth reporting, the missing database already is), then the
     * company is marked as closed so the answer, the session and the cache use the central connection only.
     */
    private static function leaveTheCompany(): void
    {
        $tenancy = tenancy();

        try {
            $tenancy->end();

            return;
        } catch (Throwable) {
            // Fall through: end what can be ended.
        }

        foreach ($tenancy->getBootstrappers() as $bootstrapper) {
            try {
                $bootstrapper->revert();
            } catch (Throwable) {
                // This one never ran, there is nothing of it to undo.
            }
        }

        $tenancy->initialized = false;
        $tenancy->tenant = null;
        event(new RevertedToCentralContext($tenancy));
    }
}
