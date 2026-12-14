<?php

namespace App\Support\Navigation;

use App\Enums\PermissionKey;
use App\Models\MessageBatch;
use App\Models\MeterReading;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Platform\PlanFeatures;
use Closure;

/**
 * The app's screens (phase 5a of docs/saas/api-v2/SCREENS.md) and who sees
 * each, for `GET /api/v2/me` (GAPS G1). Each screen is shown when the
 * company's plan has its feature and the user passes the same check the
 * screen's endpoints authorize with: the rule below names that Policy or
 * Form Request, and the endpoints still check it (hiding a screen is only
 * cosmetic). Audit-only accounts never reach the app (they are refused at
 * sign-in), so no rule here needs to exclude them.
 *
 * The screens before sign-in (company code, sign-in, update required) are
 * not listed: they need no permission.
 */
class ScreenCatalog
{
    public function __construct(private PlanFeatures $features) {}

    /**
     * The screens this user may open, in the app's order.
     *
     * @return list<array{key: string, phase: string, group: string, title: string, icon: string, offline: bool}>
     */
    public function for(User $user): array
    {
        $screens = [];
        foreach (self::screens() as $key => $screen) {
            if ($this->features->enabled($screen['feature']) && ($screen['allows'])($user)) {
                $screens[] = ['key' => $key, 'phase' => '5a', 'group' => $screen['group'], 'title' => __($screen['title']), 'icon' => $screen['icon'], 'offline' => $screen['offline']];
            }
        }

        return $screens;
    }

    /**
     * @return array<string, array{group: string, title: string, icon: string, offline: bool, feature: string, allows: Closure(User): bool}>
     */
    public static function screens(): array
    {
        $always = fn (User $user): bool => true;
        // StoreSubscriptionPaymentRequest / SubscriptionPolicy::recordAnyPayment (recordPayment per subscription).
        $recordsPayments = fn (User $user): bool => $user->can('recordAnyPayment', Subscription::class);
        // SyncMobileReadingsRequest::authorize and MobileReadingAssignmentController@index.
        $recordsReadings = fn (User $user): bool => $user->hasPermission(PermissionKey::RecordMeterReadings);
        // ListMobileSubscriptionsRequest::authorize (search and the subscriber page).
        $findsSubscriptions = fn (User $user): bool => $user->can('recordAnyPayment', Subscription::class)
            || $user->can('viewAny', Subscription::class)
            || $user->hasAnyPermission(PermissionKey::AddCharges, PermissionKey::AddDiscounts, PermissionKey::AddClearings);
        // MessageBatchPolicy::viewAny (ListMobileSubscriberMessagesRequest, ListSubscriptionMessagesRequest).
        $viewsMessages = fn (User $user): bool => $user->can('viewAny', MessageBatch::class);

        return [
            'home' => ['group' => 'field', 'title' => 'Home', 'icon' => 'home', 'offline' => true, 'feature' => 'mobile_app', 'allows' => $always],
            'readings.entry' => ['group' => 'field', 'title' => 'Enter readings', 'icon' => 'gauge', 'offline' => true, 'feature' => 'field_readings', 'allows' => $recordsReadings],
            'readings.sync' => ['group' => 'field', 'title' => 'Send readings', 'icon' => 'upload', 'offline' => true, 'feature' => 'field_readings', 'allows' => $recordsReadings],
            // MeterReadingPolicy::viewAny (ListMobileReadingsRequest).
            'readings.weekly' => ['group' => 'field', 'title' => 'Weekly readings', 'icon' => 'calendar', 'offline' => false, 'feature' => 'field_readings',
                'allows' => fn (User $user): bool => $user->can('viewAny', MeterReading::class)],
            // ViewMobileReadingDistributionRequest::authorize, then ReadingCyclePolicy::view/manage/approve.
            'readings.distribution' => ['group' => 'field', 'title' => 'Reading distribution', 'icon' => 'route', 'offline' => false, 'feature' => 'reading_distribution',
                'allows' => fn (User $user): bool => $user->hasAnyPermission(PermissionKey::ManageReadingAssignments, PermissionKey::ApproveReadingAssignments)],
            'collections.search' => ['group' => 'collections', 'title' => 'Collection', 'icon' => 'search', 'offline' => false, 'feature' => 'field_collections', 'allows' => $findsSubscriptions],
            'collections.subscriber' => ['group' => 'collections', 'title' => 'Subscriber', 'icon' => 'user', 'offline' => false, 'feature' => 'field_collections', 'allows' => $findsSubscriptions],
            'collections.payment' => ['group' => 'collections', 'title' => 'Record a payment', 'icon' => 'wallet', 'offline' => false, 'feature' => 'field_collections', 'allows' => $recordsPayments],
            'collections.receipt_reader' => ['group' => 'collections', 'title' => 'Receipt reader', 'icon' => 'scan', 'offline' => true, 'feature' => 'field_collections', 'allows' => $recordsPayments],
            // SubscriptionPolicy::recordSplitPayment (StoreSplitPaymentRequest).
            'collections.split' => ['group' => 'collections', 'title' => 'Split transfer', 'icon' => 'split', 'offline' => false, 'feature' => 'split_payments',
                'allows' => fn (User $user): bool => $user->can('recordSplitPayment', Subscription::class)],
            // SubscriptionPolicy::addCharge / addDiscount / addClearing (per subscription).
            'collections.adjustment' => ['group' => 'collections', 'title' => 'Charge, discount or clearing', 'icon' => 'adjust', 'offline' => false, 'feature' => 'field_collections',
                'allows' => fn (User $user): bool => $user->hasAnyPermission(PermissionKey::AddCharges, PermissionKey::AddDiscounts, PermissionKey::AddClearings)],
            // SubscriptionPolicy::view (per subscription: viewAny within the work branch), reached from the subscriber page.
            'collections.history' => ['group' => 'collections', 'title' => 'Financial transactions', 'icon' => 'history', 'offline' => false, 'feature' => 'field_collections',
                'allows' => fn (User $user): bool => $user->can('viewAny', Subscription::class)],
            'messages.subscribers' => ['group' => 'collections', 'title' => 'Messages', 'icon' => 'message', 'offline' => false, 'feature' => 'sms_messaging', 'allows' => $viewsMessages],
            // MessageBatchPolicy::create (StoreMobileSubscriberMessageRequest).
            'messages.send' => ['group' => 'collections', 'title' => 'Send a message', 'icon' => 'send', 'offline' => false, 'feature' => 'sms_messaging',
                'allows' => fn (User $user): bool => $user->can('create', MessageBatch::class)],
            'messages.history' => ['group' => 'collections', 'title' => 'Message history', 'icon' => 'inbox', 'offline' => false, 'feature' => 'sms_messaging', 'allows' => $viewsMessages],
            // SubscriptionPolicy::viewOwnCashBoxes, in a work branch (Api\V2\CashBoxController@mine).
            'cash_boxes.mine' => ['group' => 'finance', 'title' => 'My cash boxes', 'icon' => 'box', 'offline' => false, 'feature' => 'cash_boxes',
                'allows' => fn (User $user): bool => $user->can('viewOwnCashBoxes', Subscription::class) && $user->workBranchId() !== null],
            'account' => ['group' => 'account', 'title' => 'Account', 'icon' => 'account', 'offline' => true, 'feature' => 'mobile_app', 'allows' => $always],
        ];
    }
}
