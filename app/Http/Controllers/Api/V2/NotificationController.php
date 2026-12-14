<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V2\ListNotificationsRequest;
use App\Http\Requests\Api\V2\MarkNotificationsReadRequest;
use App\Support\Api\Paginated;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Notifications\DatabaseNotification;

/**
 * The user's own notifications: the website's bell (HandleInertiaRequests
 * `activity`, ReadNotificationController). `action` is the same key the
 * website names its messages by.
 */
class NotificationController extends Controller
{
    public function index(ListNotificationsRequest $request): JsonResponse
    {
        $user = $request->user();
        $page = $user->notifications()->paginate(Paginated::perPage($request->validated()));

        return response()->json(Paginated::body($page, $page->getCollection()->map(fn (DatabaseNotification $notification): array => [
            'id' => $notification->id,
            'action' => $notification->data['action'] ?? null,
            'subject' => $notification->data['subject'] ?? null,
            'read_at' => $notification->read_at?->toIso8601String(),
            'created_at' => $notification->created_at->toIso8601String(),
        ])->all(), ['unread_count' => $user->unreadNotifications()->count()]));
    }

    /**
     * Marks the given notifications read, or all of them when none are given.
     */
    public function read(MarkNotificationsReadRequest $request): Response
    {
        $ids = $request->validated('ids');
        $request->user()->unreadNotifications()->when($ids !== null, fn ($query) => $query->whereKey($ids))->update(['read_at' => now()]);

        return response()->noContent();
    }
}
