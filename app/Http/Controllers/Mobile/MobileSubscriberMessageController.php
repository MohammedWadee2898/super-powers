<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListMobileSubscriberMessagesRequest;
use App\Http\Requests\StoreMobileSubscriberMessageRequest;
use App\Http\Resources\Mobile\MessageRecipientResource;
use App\Http\Resources\Mobile\SentMessageResource;
use App\Models\MessageBatch;
use App\Models\Subscription;
use App\Support\Messaging\SendMobileMessage;
use App\Support\Messaging\SmsGateway;
use Illuminate\Http\JsonResponse;

class MobileSubscriberMessageController extends Controller
{
    public function index(ListMobileSubscriberMessagesRequest $request, SmsGateway $gateway): JsonResponse
    {
        $validated = $request->validated();
        $subscribers = Subscription::query()->visibleTo($request->user())
            ->matchingSearch(trim($validated['search'] ?? ''))->orderBy('full_name')->orderBy('id')
            ->paginate(25, ['id', 'full_name', 'subscription_name', 'account_number', 'phone', 'subscription_phone']);

        return response()->json([
            'data' => MessageRecipientResource::collection($subscribers->getCollection()),
            'current_page' => $subscribers->currentPage(), 'last_page' => $subscribers->lastPage(),
            'total' => $subscribers->total(), 'sms_available' => $gateway->deliversMessages(),
            'can_send' => $request->user()->can('create', MessageBatch::class),
            'can_view_history' => $request->user()->can('viewAny', MessageBatch::class),
        ]);
    }

    public function store(StoreMobileSubscriberMessageRequest $request, string $subscription): JsonResponse
    {
        return response()->json(new SentMessageResource(SendMobileMessage::handle($request, $subscription)), 201);
    }
}
