<?php

namespace App\Support\Messaging;

use App\Enums\MessageChannel;
use App\Enums\MessageKind;
use App\Enums\MessageStatus;
use App\Http\Requests\StoreMobileSubscriberMessageRequest;
use App\Jobs\SendSubscriptionMessage;
use App\Models\MessageBatch;
use App\Models\Subscription;
use App\Models\SubscriptionMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A text message to one subscriber sent from the field app, queued once
 * per `mobile_operation_id` (kept as its batch's operation id): a retry
 * returns the message already queued, and the same id with another text
 * is refused.
 */
class SendMobileMessage
{
    public const CHANGED_MESSAGE = 'The message text changed. Open a new message.';

    public static function handle(StoreMobileSubscriberMessageRequest $request, string $subscription): SubscriptionMessage
    {
        $composer = app(MessageComposer::class);
        $gateway = app(SmsGateway::class);
        $subscription = Subscription::query()->visibleTo($request->user())
            ->with(['branch', 'meterBox'])->withSum('transactions as balance', 'amount')->findOrFail($subscription);
        $validated = $request->validated();
        $message = DB::transaction(function () use ($request, $subscription, $validated, $composer, $gateway): SubscriptionMessage {
            // Serialize retries for this recipient before checking the operation identifier.
            $subscription->newQuery()->whereKey($subscription->id)->lockForUpdate()->firstOrFail();
            $existing = MessageBatch::query()->where('operation_id', $validated['mobile_operation_id'])->first();
            if ($existing) {
                abort_unless($existing->created_by === $request->user()->id && $existing->branch_id === $subscription->branch_id, 403);
                $message = $existing->messages()->where('subscription_id', $subscription->id)->first();
                abort_unless($message && $existing->body === $validated['body'] && $existing->channel === MessageChannel::Sms, 409, __(self::CHANGED_MESSAGE));

                return $message;
            }
            if (blank($subscription->contactPhone())) {
                throw ValidationException::withMessages(['phone' => __('This subscriber has no phone number. Update their details first.')]);
            }
            if (! $gateway->deliversMessages()) {
                throw ValidationException::withMessages(['sms' => __('Sending text messages is not enabled. Ask the administration to enable the SMS service.')]);
            }
            $batch = MessageBatch::query()->firstOrCreate(['operation_id' => $validated['mobile_operation_id']], [
                'branch_id' => $subscription->branch_id,
                'created_by' => $request->user()->id,
                'kind' => MessageKind::Custom,
                'channel' => MessageChannel::Sms,
                'body' => $validated['body'],
            ]);
            if (! $batch->wasRecentlyCreated) {
                abort_unless($batch->created_by === $request->user()->id && $batch->branch_id === $subscription->branch_id, 403);
                $message = $batch->messages()->where('subscription_id', $subscription->id)->first();
                abort_unless($message && $batch->body === $validated['body'] && $batch->channel === MessageChannel::Sms, 409, __(self::CHANGED_MESSAGE));

                return $message;
            }
            $message = $batch->messages()->create([
                'subscription_id' => $subscription->id,
                'branch_id' => $subscription->branch_id,
                'phone' => $subscription->contactPhone(),
                'body' => $composer->render($validated['body'], $composer->variables($subscription, MessageKind::Custom)),
                'status' => MessageStatus::Pending,
            ]);
            SendSubscriptionMessage::dispatch($message)->afterCommit();

            return $message;
        });

        return $message->refresh();
    }
}
