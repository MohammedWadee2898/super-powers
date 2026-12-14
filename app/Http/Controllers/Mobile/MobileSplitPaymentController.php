<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreMobileSplitPaymentRequest;
use App\Http\Resources\Mobile\RecordedSplitPaymentResource;
use App\Support\Ledger\RecordMobileSplitPayment;
use Illuminate\Http\JsonResponse;

class MobileSplitPaymentController extends Controller
{
    public function store(StoreMobileSplitPaymentRequest $request): JsonResponse
    {
        return response()->json(new RecordedSplitPaymentResource(RecordMobileSplitPayment::handle($request)), 201);
    }
}
