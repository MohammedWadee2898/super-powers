<?php

namespace App\Support\Tenancy;

use App\Support\Api\ApiError;
use App\Support\Api\ApiErrors;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use PDOException;
use Stancl\Tenancy\Exceptions\TenantDatabaseDoesNotExistException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * A company whose database is gone (dropped, or not yet restored) answers
 * 503 "The company is temporarily unavailable" — a page on the website and the JSON error
 * in the APIs — instead of a 500, and is logged as that company's problem
 * rather than the platform's.
 */
class MissingCompanyDatabase
{
    /**
     * Whether the failure is the company's database not existing: MySQL's
     * 1049 "Unknown database" or PostgreSQL's 3D000, anywhere in the chain.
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
            if ($current instanceof PDOException) {
                $driverCode = $current->errorInfo[1] ?? null;
                $state = $current->errorInfo[0] ?? (string) $current->getCode();
                if ($driverCode === 1049 || (int) $current->getCode() === 1049 || $state === '3D000' || str_contains($current->getMessage(), '[1049]')) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Logged once with the company it belongs to; the default report is skipped.
     */
    public static function report(Throwable $exception): void
    {
        Log::error('Company database is missing', ['tenant_id' => tenant('id'), 'exception' => $exception->getMessage()]);
    }

    /**
     * The answer, after leaving the company so no error page reads its database.
     */
    public static function render(Request $request): Response
    {
        tenancy()->end();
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
}
