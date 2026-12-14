<?php

namespace App\Support\Disconnections;

use App\Enums\DisconnectionEventType;
use App\Enums\MessageChannel;
use App\Enums\MessageKind;
use App\Enums\MessageStatus;
use App\Http\Requests\ConfirmDisconnectionItemsRequest;
use App\Http\Requests\PreviewDisconnectionItemsRequest;
use App\Http\Requests\RemoveDisconnectionItemsRequest;
use App\Http\Requests\RescheduleDisconnectionItemsRequest;
use App\Http\Requests\WarnDisconnectionItemsRequest;
use App\Jobs\SendSubscriptionMessage;
use App\Models\DisconnectionList;
use App\Models\DisconnectionListItem;
use App\Models\MessageBatch;
use App\Models\Subscription;
use App\Models\SubscriptionMessage;
use App\Notifications\ActionCompleted;
use App\Support\Ledger\Money;
use App\Support\Messaging\MessageComposer;
use App\Support\Queries\DisconnectionItemsQuery;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;

/**
 * Helpers for the actions on a disconnection list's items.
 */
class DisconnectionItemPage
{
    /**
     * Apply the action to each chosen item on its own and report the items
     * it could not be applied to.
     *
     * @param  callable(DisconnectionListItem): ?string  $apply  returns why it failed, or null
     */
    public static function eachItem(RescheduleDisconnectionItemsRequest|RemoveDisconnectionItemsRequest $request, DisconnectionList $list, string $action, string $status, callable $apply): RedirectResponse
    {
        $succeeded = 0;
        $failed = [];

        foreach ($request->items() as $item) {
            $why = $apply($item);

            if ($why === null) {
                $succeeded++;
            } else {
                $failed[] = self::failure($item, $why);
            }
        }

        Inertia::flash('disconnectionResult', ['action' => $action, 'succeeded' => $succeeded, 'failed' => $failed]);

        if ($succeeded === 0) {
            return back()->withErrors(['ids' => __('The action was not applied to any subscriber; see the reasons in the report.')]);
        }

        $request->user()->notify(new ActionCompleted($status, $list->title.' — '.$succeeded));

        return back()->with('status', $status);
    }

    /**
     * An item an action could not be applied to, and why.
     *
     * @return array{id: int, name: string, accountNumber: ?string, reason: string}
     */
    public static function failure(DisconnectionListItem $item, string $reason): array
    {
        return [
            'id' => $item->id,
            'name' => $item->subscription->displayName(),
            'accountNumber' => $item->subscription->account_number,
            'reason' => $reason,
        ];
    }

    public static function warn(WarnDisconnectionItemsRequest $request, DisconnectionList $disconnectionList): RedirectResponse
    {
        $result = self::sendWarning($request, $disconnectionList);

        if ($result['replayed']) {
            return redirect()->route('messages.show', $result['batch'])->with('status', 'disconnection-warning-already-sent');
        }

        if ($result['batch'] === null) {
            Inertia::flash('disconnectionResult', ['action' => 'warn', 'succeeded' => 0, 'failed' => $result['failed']]);

            return back()->withErrors(['ids' => $result['error']]);
        }

        Inertia::flash('disconnectionResult', [
            'action' => 'warn',
            'succeeded' => $result['succeeded'],
            'failed' => $result['failed'],
            'batchId' => $result['batch']->id,
            'channel' => $result['batch']->channel->value,
        ]);

        return back()->with('status', $result['batch']->channel === MessageChannel::Sms ? 'disconnection-warnings-queued' : 'disconnection-warnings-ready');
    }

    /**
     * Warn the chosen subscriptions who wait on the list and have a phone
     * number, on the website and in the app: one message batch per send
     * (`operation_id`), queued at once for SMS. The same send arriving again
     * sends nothing more (`replayed`, with its batch). With nothing to send,
     * `batch` is null and `error` says why.
     *
     * @return array{batch: ?MessageBatch, replayed: bool, succeeded: int, failed: list<array{id: ?int, name: string, accountNumber: ?string, reason: string}>, error: ?string}
     */
    public static function sendWarning(WarnDisconnectionItemsRequest $request, DisconnectionList $disconnectionList): array
    {
        $actor = $request->user();
        $operationId = $request->validated('operation_id');
        $nothing = fn (string $error, array $failed = []): array => ['batch' => null, 'replayed' => false, 'succeeded' => 0, 'failed' => $failed, 'error' => $error];
        $replayed = fn (MessageBatch $batch): array => ['batch' => $batch, 'replayed' => true, 'succeeded' => 0, 'failed' => [], 'error' => null];

        if ($existing = MessageBatch::query()->where('operation_id', $operationId)->first()) {
            return $replayed($existing);
        }

        if ($disconnectionList->isClosed()) {
            return $nothing(__('The list is closed.'));
        }

        $channel = MessageChannel::from($request->validated('channel'));
        $body = $request->validated('body');
        $failed = [];
        $recipients = [];

        foreach ($request->items() as $item) {
            $phone = $item->subscription->contactPhone();

            if (! $item->isScheduled()) {
                $failed[] = DisconnectionItemPage::failure($item, __('No longer awaiting disconnection'));
            } elseif (! filled($phone)) {
                $failed[] = DisconnectionItemPage::failure($item, __('No phone number'));
            } else {
                $recipients[] = $item;
            }
        }

        if ($recipients === []) {
            return $nothing(__('None of the chosen subscribers awaits disconnection and has a phone number.'), $failed);
        }

        try {
            $batch = DB::transaction(function () use ($actor, $disconnectionList, $channel, $body, $operationId, $recipients): MessageBatch {
                $batch = MessageBatch::create([
                    'branch_id' => $disconnectionList->branch_id,
                    'kind' => MessageKind::DisconnectionWarning,
                    'channel' => $channel,
                    'body' => $body,
                    'created_by' => $actor->id,
                    'operation_id' => $operationId,
                ]);

                foreach ($recipients as $item) {
                    $subscription = Subscription::query()->withSum('transactions as balance', 'amount')->with(['branch', 'meterBox'])->findOrFail($item->subscription_id);
                    $message = $batch->messages()->create([
                        'subscription_id' => $subscription->id,
                        'branch_id' => $subscription->branch_id,
                        'phone' => $subscription->contactPhone(),
                        'body' => app(MessageComposer::class)->render($body, [
                            ...app(MessageComposer::class)->variables($subscription, MessageKind::DisconnectionWarning),
                            'موعد_القطع' => $item->scheduled_for->format('d/m/Y'),
                        ]),
                        'status' => MessageStatus::Pending,
                    ]);

                    DisconnectionListItem::query()->whereKey($item->id)->update([
                        'warnings_count' => DB::raw('warnings_count + 1'),
                        'last_warned_at' => now(),
                    ]);
                    $item->recordEvent(DisconnectionEventType::Warned, $actor, null, ['channel' => $channel->value, 'message_batch_id' => $batch->id], null, $message->id);
                }

                return $batch;
            });
        } catch (UniqueConstraintViolationException) {
            // The same send arrived twice at once: the other request sent it.
            return $replayed(MessageBatch::query()->where('operation_id', $operationId)->firstOrFail());
        }

        if ($channel === MessageChannel::Sms) {
            $batch->messages()->where('status', MessageStatus::Pending)->each(fn (SubscriptionMessage $message) => SendSubscriptionMessage::dispatch($message));
        }

        // After the save committed: a failing bell line is reported, never a 5xx that the app would send again.
        rescue(fn () => $actor->notify(new ActionCompleted('disconnection-warnings-created', $disconnectionList->title.' — '.count($recipients))));

        return ['batch' => $batch, 'replayed' => false, 'succeeded' => count($recipients), 'failed' => $failed, 'error' => null];
    }

    /**
     * Confirm that the chosen subscriptions have really been disconnected,
     * on the website and in the app: each is disconnected and charged the
     * fee chosen for it on its own, after checking again under lock that it
     * still waits and its service is still on. Each one's result is
     * reported; the actor is told when at least one was disconnected.
     *
     * @return array{succeeded: int, failed: list<array{id: ?int, name: string, accountNumber: ?string, reason: string}>, feesTotal: string}
     */
    public static function confirm(ConfirmDisconnectionItemsRequest $request, DisconnectionList $disconnectionList): array
    {
        $actor = $request->user();
        $succeeded = 0;
        $failed = [];
        $feesTotal = '0.00';
        foreach ($request->items() as $item) {
            $outcome = $item->confirmDisconnection($actor, $request->feeFor($item->id));
            if ($outcome === 'disconnected') {
                $succeeded++;
                $feesTotal = Money::add($feesTotal, $item->fee_amount);
            } else {
                $failed[] = self::failure($item, __(DisconnectionListItem::OUTCOMES[$outcome]));
            }
        }
        $missing = count($request->validated('ids')) - $request->items()->count();
        if ($missing > 0) {
            $failed[] = ['id' => null, 'name' => $missing.' من المختارين', 'accountNumber' => null, 'reason' => 'ليسوا في هذه القائمة'];
        }

        Log::info('Disconnections confirmed', [
            'list_id' => $disconnectionList->id,
            'user_id' => $actor->id,
            'succeeded' => $succeeded,
            'failed' => count($failed),
            'fees_total' => $feesTotal,
        ]);

        if ($succeeded > 0) {
            // After the save committed: a failing bell line is reported, never a 5xx that the app would send again.
            rescue(fn () => $actor->notify(new ActionCompleted('disconnections-confirmed', $disconnectionList->title.' — '.$succeeded)));
        }

        return ['succeeded' => $succeeded, 'failed' => $failed, 'feesTotal' => Money::amount($feesTotal)];
    }

    /**
     * Exactly which items an action would reach — the ticked ones, or every
     * match of the list's search and filters — at most one more than an
     * action may take, so the caller can tell there are too many.
     *
     * @return Collection<int, DisconnectionListItem>
     */
    public static function previewItems(PreviewDisconnectionItemsRequest $request, DisconnectionList $disconnectionList): Collection
    {
        $query = $request->boolean('all')
            ? DisconnectionItemsQuery::filteredDisconnectionItems($disconnectionList, $request)
            : $disconnectionList->items()->whereIn('id', array_map('intval', $request->input('ids')))->orderBy('id');

        return $query->with(DisconnectionItemPresenter::disconnectionItemRelations())->limit(RescheduleDisconnectionItemsRequest::MAX_ITEMS + 1)->get();
    }
}
