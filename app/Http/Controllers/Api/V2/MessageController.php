<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V2\ListMessagesRequest;
use App\Http\Requests\Api\V2\ListMessageSubscribersRequest;
use App\Http\Requests\Api\V2\SendMessageRequest;
use App\Http\Resources\Api\V2\MessageResource;
use App\Http\Resources\Mobile\MessageRecipientResource;
use App\Http\Resources\Mobile\SentMessageResource;
use App\Models\MessageBatch;
use App\Models\Subscription;
use App\Models\SubscriptionMessage;
use App\Support\Api\Paginated;
use App\Support\Messaging\SendMobileMessage;
use App\Support\Messaging\SmsGateway;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

class MessageController extends Controller
{
    /**
     * The subscribers the user may message, as v1's list.
     */
    public function subscribers(ListMessageSubscribersRequest $request, SmsGateway $gateway): JsonResponse
    {
        $validated = $request->validated();
        $page = Subscription::query()->visibleTo($request->user())
            ->matchingSearch(trim($validated['search'] ?? ''))->orderBy('full_name')->orderBy('id')
            ->paginate(Paginated::perPage($validated), ['id', 'full_name', 'subscription_name', 'account_number', 'phone', 'subscription_phone']);

        return response()->json(Paginated::body($page, MessageRecipientResource::collection($page->getCollection())->resolve($request), [
            'messaging' => [
                'can_send' => $request->user()->can('create', MessageBatch::class),
                'can_view_history' => $request->user()->can('viewAny', MessageBatch::class),
                'sms_available' => $gateway->deliversMessages(),
            ],
        ]));
    }

    /**
     * A subscriber's messages, newest first, as the website's history shows them.
     */
    public function index(ListMessagesRequest $request, Subscription $subscription): JsonResponse
    {
        $filters = $request->validated();
        $page = SubscriptionMessage::query()->visibleTo($request->user())
            ->where('subscription_id', $subscription->id)
            ->with(['batch.createdBy', 'sentBy'])
            ->when($filters['kind'] ?? null, fn (Builder $query, string $kind) => $query->whereHas('batch', fn (Builder $batch) => $batch->where('kind', $kind)))
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->latest('id')->paginate(Paginated::perPage($filters));

        return response()->json(Paginated::body($page, MessageResource::collection($page->getCollection())->resolve($request)));
    }

    public function store(SendMessageRequest $request, string $subscription): JsonResponse
    {
        return response()->json(new SentMessageResource(SendMobileMessage::handle($request, $subscription)), 201);
    }
}
