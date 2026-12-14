<?php

namespace App\Support\Api;

use App\Models\ApiOperation;
use App\Models\User;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Symfony\Component\HttpFoundation\Response;

/**
 * The one way every API v2 write is made once (GAPS G2): the app sends an
 * `operation_id` it made for the write and keeps it for every retry.
 *
 * - The first request with an id claims it, with a fingerprint of its
 *   route and data, and its successful answer is kept.
 * - The same id with the same data is answered from what was kept, with
 *   `Idempotent-Replayed: true`, and nothing runs again.
 * - The same id with other data is refused (409 `operation_conflict`), as
 *   is an id another user claimed (403 `operation_not_yours`) and an id
 *   whose first request is still running (409 `operation_in_progress`).
 * - A refused write (4xx) frees the id: nothing was done, and the app makes
 *   a new id for its next try. After a server error the id stays with its
 *   fingerprint, so only the same data can try it again.
 *
 * The records a write makes still carry the id in their own columns
 * (`subscription_transactions.mobile_operation_id`,
 * `meter_readings.mobile_operation_id`, `message_batches.operation_id`),
 * so even an answer lost here is never a second payment.
 */
class OperationLedger
{
    /**
     * How long a request holds its id before a retry may take it over: far
     * longer than any request runs (a write waiting on a branch lock
     * included), so only a request that died loses it.
     */
    public const LOCK_SECONDS = 600;

    public function run(Request $request, User $user, string $operationId, Closure $next): Response
    {
        $route = (string) $request->route()?->getName();
        $fingerprint = self::fingerprint($request, $route);
        $lockedUntil = now()->addSeconds(self::LOCK_SECONDS)->startOfSecond();
        $operation = $this->claim($operationId, $user, $route, $fingerprint, $lockedUntil);

        if (! $operation->wasRecentlyCreated) {
            if ($operation->user_id !== $user->id) {
                throw new ApiError(403, 'operation_not_yours', __('This operation belongs to another user.'));
            }
            if ($operation->route !== $route || ! hash_equals($operation->fingerprint, $fingerprint)) {
                throw new ApiError(409, 'operation_conflict', __('This operation was already sent with different data. Start a new one.'));
            }
            if ($operation->status_code !== null) {
                return response((string) $operation->response, $operation->status_code, ['Content-Type' => 'application/json', 'Idempotent-Replayed' => 'true']);
            }
            $takenOver = ApiOperation::query()->whereKey($operation->id)->whereNull('status_code')
                ->where(fn ($query) => $query->whereNull('locked_until')->orWhere('locked_until', '<', now()))
                ->update(['locked_until' => $lockedUntil]);
            if ($takenOver === 0) {
                throw new ApiError(409, 'operation_in_progress', __('This operation is still being processed. Try again in a moment.'), ['retry_after' => 2], ['Retry-After' => '2']);
            }
        }

        $response = $next($request);
        $status = $response->getStatusCode();

        // Only while this request still holds the id: one that outlived its lock leaves the row to the retry that took it over.
        $held = ApiOperation::query()->whereKey($operation->id)->where('locked_until', $lockedUntil);
        if ($status >= 200 && $status < 300) {
            $held->update(['status_code' => $status, 'response' => $response->getContent(), 'locked_until' => null]);
        } elseif ($status < 500) {
            $held->delete();
        } else {
            $held->update(['locked_until' => null]);
        }

        return $response;
    }

    private function claim(string $operationId, User $user, string $route, string $fingerprint, CarbonInterface $lockedUntil): ApiOperation
    {
        $existing = ApiOperation::query()->where('operation_id', $operationId)->first();
        if ($existing !== null) {
            return $existing;
        }

        try {
            return ApiOperation::query()->create([
                'operation_id' => $operationId, 'user_id' => $user->id, 'route' => $route,
                'fingerprint' => $fingerprint, 'locked_until' => $lockedUntil,
            ]);
        } catch (UniqueConstraintViolationException) {
            return ApiOperation::query()->where('operation_id', $operationId)->firstOrFail();
        }
    }

    /**
     * The route, its parameters and everything sent but the id itself, keys
     * sorted; an uploaded file by the hash of its content.
     */
    public static function fingerprint(Request $request, string $route): string
    {
        $files = Arr::map(Arr::dot($request->allFiles()), fn (UploadedFile $file): string => (string) hash_file('sha256', $file->getRealPath()));
        $data = ['route' => $route, 'parameters' => $request->route()?->originalParameters() ?? [], 'input' => Arr::except($request->input(), ['operation_id']), 'files' => $files];

        return hash('sha256', (string) json_encode(self::sorted($data)));
    }

    /**
     * @param  array<array-key, mixed>  $value
     * @return array<array-key, mixed>
     */
    private static function sorted(array $value): array
    {
        $value = array_map(fn (mixed $item): mixed => is_array($item) ? self::sorted($item) : $item, $value);
        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }
}
