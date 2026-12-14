<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListMobileReadingsRequest;
use App\Http\Requests\StoreMobileMeterReadingRequest;
use App\Http\Resources\Mobile\MeterReadingResource;
use App\Models\Subscription;
use App\Support\Readings\RecordReading;
use App\Support\Readings\WeeklyReadingList;
use Illuminate\Http\JsonResponse;

class MobileReadingController extends Controller
{
    public function index(ListMobileReadingsRequest $request): JsonResponse
    {
        $list = WeeklyReadingList::page($request->user(), $request->validated(), 25);
        $subscriptions = $list['subscriptions'];

        return response()->json([
            'week_start' => $list['week_start'],
            'week_end' => $list['week_end'],
            'week_options' => $list['week_options'],
            'data' => $list['rows'],
            'current_page' => $subscriptions->currentPage(),
            'last_page' => $subscriptions->lastPage(),
            'total' => $subscriptions->total(),
        ]);
    }

    public function store(StoreMobileMeterReadingRequest $request): JsonResponse
    {
        if ($existingReading = $request->existingReading()) {
            return response()->json(new MeterReadingResource($existingReading), 201);
        }

        $subscription = Subscription::with(['tariff', 'circuitBreaker', 'standingDiscount'])
            ->findOrFail($request->integer('subscription_id'));
        $reading = RecordReading::handle(
            $subscription,
            $request->weekStart(),
            $request->float('current_reading'),
            $request->user(),
            $request->input('notes'),
            $request->validated('mobile_operation_id'),
        );

        return response()->json(new MeterReadingResource($reading), 201);
    }
}
