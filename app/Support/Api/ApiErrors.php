<?php

namespace App\Support\Api;

use App\Support\Ledger\DuplicateReferenceException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * The one error shape of API v2 (`Error` in the contract): an Arabic
 * `message`, a stable `code`, the field errors of a 422 and the caller's
 * `X-Request-Id` back. Model and class names never reach the app, and a
 * server error says only that something went wrong.
 */
class ApiErrors
{
    public static function handles(Request $request): bool
    {
        return $request->is('api/v2', 'api/v2/*');
    }

    public static function render(Throwable $exception, Request $request): ?JsonResponse
    {
        // A response a step already chose (HttpResponseException) is sent as it is.
        if (! self::handles($request) || $exception instanceof HttpResponseException) {
            return null;
        }

        $error = self::toApiError($exception);
        $body = ['message' => $error->getMessage(), 'code' => $error->errorCode, ...$error->extra];
        if ($request->hasHeader('X-Request-Id')) {
            $body['request_id'] = substr((string) $request->header('X-Request-Id'), 0, 100);
        }

        return response()->json($body, $error->status, $error->headers);
    }

    private static function toApiError(Throwable $exception): ApiError
    {
        return match (true) {
            $exception instanceof ApiError => $exception,
            $exception instanceof ValidationException => self::validation($exception),
            $exception instanceof AuthenticationException => ApiError::unauthenticated(),
            $exception instanceof AuthorizationException => ApiError::forbidden(),
            $exception instanceof ModelNotFoundException => ApiError::notFound(),
            $exception instanceof ThrottleRequestsException => ApiError::rateLimited((int) ($exception->getHeaders()['Retry-After'] ?? 60)),
            $exception instanceof HttpExceptionInterface => self::http($exception),
            default => new ApiError(500, 'server_error', __('Something went wrong on the server. Try again; if it keeps happening, contact support.')),
        };
    }

    private static function validation(ValidationException $exception): ApiError
    {
        $errors = $exception->errors();
        $code = match (true) {
            $exception instanceof DuplicateReferenceException => 'reference_duplicate',
            isset($errors['confirm_overpayment']) => 'overpayment_needs_confirmation',
            default => 'validation_failed',
        };

        return new ApiError(422, $code, (string) collect($errors)->flatten()->first(), ['errors' => $errors]);
    }

    /**
     * An abort(): its own Arabic message is kept where it has one (the
     * controllers' abort messages are Arabic), with the code of its status.
     */
    private static function http(HttpExceptionInterface $exception): ApiError
    {
        $status = $exception->getStatusCode();
        if ($status === 429) {
            return ApiError::rateLimited((int) ($exception->getHeaders()['Retry-After'] ?? 60));
        }

        $fallback = match ($status) {
            401 => ApiError::unauthenticated(),
            403 => ApiError::forbidden(),
            404 => ApiError::notFound(),
            405 => new ApiError(405, 'method_not_allowed', __('This request is not supported.')),
            409 => new ApiError(409, 'operation_conflict', __('This operation was already sent with different data. Start a new one.')),
            default => new ApiError($status, $status >= 500 ? 'server_error' : 'validation_failed', __('Something went wrong on the server. Try again; if it keeps happening, contact support.')),
        };
        $message = $exception->getMessage();
        $arabic = $message !== '' && preg_match('/\p{Arabic}/u', $message) === 1 && $status !== 404;

        return new ApiError($status, $fallback->errorCode, $arabic ? $message : $fallback->getMessage(), $fallback->extra, [...$exception->getHeaders(), ...$fallback->headers]);
    }
}
