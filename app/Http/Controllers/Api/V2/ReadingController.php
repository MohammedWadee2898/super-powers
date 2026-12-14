<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V2\ListReadingsRequest;
use App\Http\Requests\Api\V2\RecordReadingRequest;
use App\Http\Resources\Mobile\MeterReadingResource;
use App\Models\Subscription;
use App\Support\Api\Paginated;
use App\Support\Readings\RecordReading;
use App\Support\Readings\WeeklyReadingList;
use Illuminate\Http\JsonResponse;

class ReadingController extends Controller
{
    public function index(ListReadingsRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $list = WeeklyReadingList::page($request->user(), $validated, Paginated::perPage($validated));

        return response()->json(Paginated::body($list['subscriptions'], $list['rows'], [
            'week_start' => $list['week_start'],
            'week_end' => $list['week_end'],
            'week_options' => $list['week_options'],
        ]));
    }

    /**
     * One reading without an assignment upload, as v1's `POST /readings`.
     */
    public function store(RecordReadingRequest $request): JsonResponse
    {
        $reading = $request->existingReading() ?? RecordReading::handle(
            Subscription::with(['tariff', 'circuitBreaker', 'standingDiscount'])->findOrFail($request->integer('subscription_id')),
            $request->weekStart(),
            $request->float('current_reading'),
            $request->user(),
            $request->input('notes'),
            $request->validated('mobile_operation_id'),
        );

        return response()->json(new MeterReadingResource($reading), 201);
    }
}
