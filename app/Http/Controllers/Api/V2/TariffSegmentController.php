<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTariffSegmentRequest;
use App\Http\Requests\UpdateTariffSegmentRequest;
use App\Models\TariffSegment;
use App\Notifications\ActionCompleted;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Customer segments (تصنيف الزبائن), as the website's Tariffs page lists,
 * adds and renames them: TariffSegmentPolicy and the same Form Requests.
 */
class TariffSegmentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', TariffSegment::class);
        $user = $request->user();

        return response()->json([
            'data' => TariffSegment::query()->withCount('subscriptions')->orderBy('name')->get()->map(fn (TariffSegment $segment): array => [
                ...$this->segment($segment),
                'can_update' => $user->can('update', $segment),
            ])->all(),
            'can_create' => $user->can('create', TariffSegment::class),
        ]);
    }

    /**
     * Adds a segment, keeping the operation id on it: a retry whose first
     * answer was lost after it committed gets that segment back (before its
     * name, taken by then, is validated).
     */
    public function store(Request $request): JsonResponse
    {
        $operationId = strtolower((string) $request->input('operation_id'));
        $segment = TariffSegment::query()->where('operation_id', $operationId)->first();

        if ($segment === null) {
            $validated = app(StoreTariffSegmentRequest::class)->validated();
            $segment = (new TariffSegment($validated))->forceFill(['operation_id' => $operationId]);
            $segment->save();
            rescue(fn () => $request->user()->notify(new ActionCompleted('tariff-segment-created', $segment->label())));
        }

        return response()->json($this->segment($segment->loadCount('subscriptions')), 201);
    }

    public function update(UpdateTariffSegmentRequest $request, TariffSegment $tariffSegment): JsonResponse
    {
        $tariffSegment->update($request->validated());
        rescue(fn () => $request->user()->notify(new ActionCompleted('tariff-segment-updated', $tariffSegment->label())));

        return response()->json($this->segment($tariffSegment->loadCount('subscriptions')));
    }

    /**
     * @return array{id: int, name: string, subscriptions_count: int}
     */
    private function segment(TariffSegment $segment): array
    {
        return ['id' => $segment->id, 'name' => $segment->name, 'subscriptions_count' => (int) $segment->subscriptions_count];
    }
}
