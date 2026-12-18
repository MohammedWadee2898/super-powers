<?php

namespace App\Http\Controllers;

use App\Http\Requests\ListMeterBoxOptionsRequest;
use App\Models\MeterBox;
use App\Support\Subscriptions\MeterBoxOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

/**
 * The meter boxes a subscription form's drop-down offers, found as the user
 * types (MeterBoxOptions).
 */
class MeterBoxOptionController extends Controller
{
    public function index(ListMeterBoxOptionsRequest $request): JsonResponse|RedirectResponse
    {

        if (! $request->expectsJson()) {
            return redirect()->route('subscriptions.index');
        }

        $found = MeterBoxOptions::search($request->user(), $request->validated());

        return response()->json([
            'data' => $found['boxes']->map(fn (MeterBox $box): array => [
                'value' => (string) $box->id,
                'label' => $box->label(),
                'hint' => MeterBoxOptions::hint($box),
                'sub_area_id' => $box->sub_area_id,
                'branch_id' => $box->branch_id,
            ])->values(),
            'hasMore' => $found['has_more'],
        ]);
    }
}
