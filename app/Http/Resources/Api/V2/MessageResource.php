<?php

namespace App\Http\Resources\Api\V2;

use App\Models\SubscriptionMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A message sent to a subscriber, as the website's message history shows
 * it (SubscriptionMessageController), in API v2's snake_case.
 *
 * @property-read SubscriptionMessage $resource
 */
class MessageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $message = $this->resource;
        $batch = $message->batch;

        return [
            'id' => $message->id,
            'body' => $message->body,
            'phone' => $message->phone,
            'kind' => $batch?->kind->value,
            'kind_label' => $batch ? __($batch->kind->label()) : __('Not set'),
            'channel' => $batch?->channel->value,
            'channel_label' => $batch ? __($batch->channel->label()) : __('Not set'),
            'status' => $message->status->value,
            'status_label' => __($message->status->label()),
            'created_at' => $message->created_at->toIso8601String(),
            'sent_at' => $message->sent_at?->toIso8601String(),
            'created_by' => $batch?->createdBy?->name,
            'sent_by' => $message->sentBy?->name,
            'error' => $message->error,
        ];
    }
}
