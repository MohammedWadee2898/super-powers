<?php

namespace App\Http\Middleware;

use App\Support\Api\OperationLedger;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every API v2 write carries an `operation_id` (a UUID the app keeps for
 * its retries) and is made once for it (App\Support\Api\OperationLedger).
 */
class EnsureIdempotentOperation
{
    public function __construct(private OperationLedger $ledger) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $operationId = Validator::make($request->only('operation_id'), ['operation_id' => ['required', 'uuid']], [
            'operation_id.required' => __('The operation id is missing. Open the form again.'),
            'operation_id.uuid' => __('The operation id is not valid. Open the form again.'),
        ])->validate()['operation_id'];

        return $this->ledger->run($request, $request->user(), strtolower($operationId), $next);
    }
}
