<?php

namespace App\Support\Api;

use RuntimeException;

/**
 * An API v2 error: an HTTP status, a stable `code` the app can rely on, an
 * Arabic message to show as it is, and any extra fields of the `Error`
 * shape (`retry_after`, `update`). Rendered by ApiErrors.
 */
class ApiError extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $extra
     * @param  array<string, string>  $headers
     */
    public function __construct(public readonly int $status, public readonly string $errorCode, string $message, public readonly array $extra = [], public readonly array $headers = [])
    {
        parent::__construct($message);
    }

    public static function unauthenticated(): self
    {
        return new self(401, 'unauthenticated', __('Your session has ended. Sign in again.'));
    }

    public static function forbidden(): self
    {
        return new self(403, 'forbidden', __('You do not have permission to do this.'));
    }

    public static function notFound(): self
    {
        return new self(404, 'not_found', __('Not found, or outside your branch.'));
    }

    public static function rateLimited(int $seconds): self
    {
        return new self(429, 'rate_limited', __('Too many requests. Try again in :seconds seconds.', ['seconds' => $seconds]), ['retry_after' => $seconds], ['Retry-After' => (string) $seconds]);
    }
}
