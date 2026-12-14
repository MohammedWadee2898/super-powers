<?php

namespace App\Http\Controllers\Api\V2;

use App\Enums\PermissionKey;
use App\Http\Controllers\Controller;
use App\Http\Controllers\DisconnectionListController;
use App\Http\Requests\Api\V2\ListDisconnectionListsRequest;
use App\Http\Requests\Api\V2\PreviewDisconnectionItemsRequest;
use App\Http\Requests\Api\V2\ShowDisconnectionListRequest;
use App\Http\Requests\ConfirmDisconnectionItemsRequest;
use App\Http\Requests\RescheduleDisconnectionItemsRequest;
use App\Http\Requests\WarnDisconnectionItemsRequest;
use App\Models\DisconnectionList;
use App\Models\DisconnectionListItem;
use App\Support\Api\ApiError;
use App\Support\Api\Paginated;
use App\Support\Api\SnakeKeys;
use App\Support\Disconnections\DisconnectionItemPage;
use App\Support\Disconnections\DisconnectionItemPresenter;
use App\Support\Disconnections\DisconnectionListPage;
use App\Support\Messaging\SmsGateway;
use App\Support\Queries\DisconnectionItemsQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/**
 * Disconnection lists in the field: reading a list, warning its
 * subscribers and confirming disconnections carried out — the website's
 * Policies, Form Requests and DisconnectionItemPage. Building a list stays
 * on the website.
 */
class DisconnectionController extends Controller
{
    public function index(ListDisconnectionListsRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $page = DisconnectionListPage::listQuery($request->user())
            ->when(($validated['state'] ?? null) === 'open', fn (Builder $lists) => $lists->whereNull('closed_at'))
            ->when(($validated['state'] ?? null) === 'closed', fn (Builder $lists) => $lists->whereNotNull('closed_at'))
            ->latest()->latest('id')
            ->paginate(Paginated::perPage($validated));

        return response()->json(Paginated::body($page, SnakeKeys::of($page->getCollection()->map(fn (DisconnectionList $list): array => DisconnectionListPage::listRow($list))->all()), [
            'summary' => SnakeKeys::of(DisconnectionListPage::summary($request->user())),
        ]));
    }

    public function show(ShowDisconnectionListRequest $request, DisconnectionList $disconnectionList, SmsGateway $gateway): JsonResponse
    {
        $validated = $request->validated();
        $actor = $request->user();
        $list = $disconnectionList->load(['branch', 'createdBy', 'closedBy']);
        $canWarn = $actor->can('warn', $list);
        $page = DisconnectionItemsQuery::filteredDisconnectionItems($list, $request)
            ->with(DisconnectionItemPresenter::disconnectionItemRelations())
            ->paginate(Paginated::perPage($validated));

        return response()->json(Paginated::body($page, SnakeKeys::of($page->getCollection()->map(fn (DisconnectionListItem $item): array => DisconnectionItemPresenter::disconnectionItemRow($item, $canWarn))->all()), [
            'list' => [
                'id' => $list->id, 'title' => $list->title, 'notes' => $list->notes, 'branch_name' => $list->branch->name,
                'is_closed' => $list->isClosed(), 'created_at' => $list->created_at->toIso8601String(),
            ],
            'summary' => SnakeKeys::of(DisconnectionListPage::listSummary($list)),
            'abilities' => [
                'warn' => $canWarn && ! $list->isClosed(),
                'execute' => $actor->can('execute', $list) && ! $list->isClosed(),
                'change_fee' => $actor->hasPermission(PermissionKey::ChangeDisconnectionFee),
            ],
            'usual_fee' => DisconnectionListItem::usualFee(),
            'sms_available' => $gateway->deliversMessages(),
            'default_warning' => DisconnectionListController::DEFAULT_WARNING,
        ]));
    }

    /**
     * Exactly which items an action would reach, with their fee (DisconnectionListPolicy::view). Writes nothing.
     */
    public function preview(PreviewDisconnectionItemsRequest $request, DisconnectionList $disconnectionList): JsonResponse
    {
        $items = DisconnectionItemPage::previewItems($request, $disconnectionList);
        $withPhone = $request->user()->can('warn', $disconnectionList);

        return response()->json([
            'too_many' => $items->count() > RescheduleDisconnectionItemsRequest::MAX_ITEMS,
            'max' => RescheduleDisconnectionItemsRequest::MAX_ITEMS,
            'items' => SnakeKeys::of($items->take(RescheduleDisconnectionItemsRequest::MAX_ITEMS)->map(fn (DisconnectionListItem $item): array => DisconnectionItemPresenter::disconnectionItemRow($item, $withPhone))->values()->all()),
        ]);
    }

    public function warn(WarnDisconnectionItemsRequest $request, DisconnectionList $disconnectionList): JsonResponse
    {
        $result = DisconnectionItemPage::sendWarning($request, $disconnectionList);
        if ($result['batch'] === null) {
            throw $this->nothingDone($result['error'], $result['failed']);
        }

        return response()->json([
            'batch_id' => $result['batch']->id,
            'channel' => $result['batch']->channel->value,
            'succeeded' => $result['succeeded'],
            'failed' => SnakeKeys::of($result['failed']),
        ]);
    }

    public function confirm(ConfirmDisconnectionItemsRequest $request, DisconnectionList $disconnectionList): JsonResponse
    {
        $result = DisconnectionItemPage::confirm($request, $disconnectionList);
        if ($result['succeeded'] === 0) {
            throw $this->nothingDone('لم يُؤكَّد قطع أي مشترك؛ راجع الأسباب في التقرير.', $result['failed']);
        }

        return response()->json(['succeeded' => $result['succeeded'], 'failed' => SnakeKeys::of($result['failed']), 'fees_total' => $result['feesTotal']]);
    }

    /**
     * @param  list<array<string, mixed>>  $failed
     */
    private function nothingDone(string $message, array $failed): ApiError
    {
        return new ApiError(422, 'validation_failed', $message, ['errors' => ['ids' => [$message]], 'failed' => SnakeKeys::of($failed)]);
    }
}
