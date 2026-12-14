<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V2\RecordPaymentRequest;
use App\Http\Requests\Api\V2\RecordSplitPaymentRequest;
use App\Http\Requests\Api\V2\StoreAdjustmentRequest;
use App\Http\Resources\Mobile\RecordedAdjustmentResource;
use App\Http\Resources\Mobile\RecordedCollectionResource;
use App\Http\Resources\Mobile\RecordedSplitPaymentResource;
use App\Support\Ledger\RecordMobileAdjustment;
use App\Support\Ledger\RecordMobilePayment;
use App\Support\Ledger\RecordMobileSplitPayment;
use Illuminate\Http\JsonResponse;

/**
 * The field app's money writes: v1's Form Requests and services, each made
 * once per `operation_id` (the `v2.idempotent` middleware, with the id kept
 * in `subscription_transactions.mobile_operation_id` as in v1).
 */
class CollectionController extends Controller
{
    public function payment(RecordPaymentRequest $request): JsonResponse
    {
        return response()->json(new RecordedCollectionResource(RecordMobilePayment::handle($request)), 201);
    }

    public function adjustment(StoreAdjustmentRequest $request): JsonResponse
    {
        $subscription = $request->route('subscription');
        $transaction = RecordMobileAdjustment::handle($request, $subscription);

        return response()->json(new RecordedAdjustmentResource($transaction->setRelation('subscription', $subscription)), 201);
    }

    public function splitPayment(RecordSplitPaymentRequest $request): JsonResponse
    {
        return response()->json(new RecordedSplitPaymentResource(RecordMobileSplitPayment::handle($request)), 201);
    }
}
