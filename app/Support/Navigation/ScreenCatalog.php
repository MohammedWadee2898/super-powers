<?php

namespace App\Support\Navigation;

use App\Enums\AuditAction;
use App\Enums\PermissionKey;
use App\Models\DisconnectionList;
use App\Models\MessageBatch;
use App\Models\MeterReading;
use App\Models\ReadingCycle;
use App\Models\Subscription;
use App\Models\SubscriptionTransaction;
use App\Models\TariffSegment;
use App\Models\User;
use App\Support\Closing\BankTransferAuditing;
use App\Support\Closing\BranchClosingAccess;
use App\Support\Platform\PlanFeatures;
use App\Support\Reports\FinancialReportAccess;
use Closure;

/**
 * The app's screens (phases 5a, 5b and 5c of docs/saas/api-v2/SCREENS.md) and who sees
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
                $screens[] = ['key' => $key, 'phase' => $screen['phase'] ?? '5a', 'group' => $screen['group'], 'title' => __($screen['title']), 'icon' => $screen['icon'], 'offline' => $screen['offline']];
            }
        }

        return $screens;
    }

    /**
     * @return array<string, array{group: string, title: string, icon: string, offline: bool, feature: string, allows: Closure(User): bool, phase?: string}>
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
            ...self::dailyAdministration(),
            ...self::subscriberManagement(),
        ];
    }

    /**
     * Phase 5c: registering and editing subscribers and naming their
     * customer segments, as the website does. No plan feature beyond the
     * app's own, as on the website.
     *
     * @return array<string, array{group: string, title: string, icon: string, offline: bool, feature: string, allows: Closure(User): bool, phase: string}>
     */
    private static function subscriberManagement(): array
    {
        $screen = fn (string $title, string $icon, Closure $allows): array => [
            'group' => 'collections', 'title' => $title, 'icon' => $icon, 'offline' => false, 'feature' => 'mobile_app', 'allows' => $allows, 'phase' => '5c',
        ];

        return [
            // SubscriptionPolicy::create (StoreSubscriptionRequest).
            'subscriptions.create' => $screen('New subscriber', 'user-plus', fn (User $user): bool => $user->can('create', Subscription::class)),
            // SubscriptionPolicy::update (per subscription: the permission and a subscription of the work branch, or a Super Admin).
            'subscriptions.edit' => $screen('Edit subscriber', 'user-edit', fn (User $user): bool => $user->isSuperAdmin()
                || ($user->hasPermission(PermissionKey::UpdateSubscriptions) && $user->workBranchId() !== null)),
            // TariffSegmentPolicy::viewAny; adding and renaming TariffSegmentPolicy::create / update.
            'segments.manage' => $screen('Customer segments', 'tags', fn (User $user): bool => $user->can('viewAny', TariffSegment::class)),
        ];
    }

    /**
     * Phase 5b: daily administration. Each rule is the one its endpoints
     * authorize with (the Policy or helper named beside it).
     *
     * @return array<string, array{group: string, title: string, icon: string, offline: bool, feature: string, allows: Closure(User): bool, phase: string}>
     */
    private static function dailyAdministration(): array
    {
        $viewsSubscriptions = fn (User $user): bool => $user->can('viewAny', Subscription::class);
        // SubscriptionPolicy::viewOwnCashBoxes, in a work branch (Api\V2\CashBoxController@confirm, @reply, @summary).
        $ownsBoxes = fn (User $user): bool => $user->can('viewOwnCashBoxes', Subscription::class) && $user->workBranchId() !== null;
        $screen = fn (string $group, string $title, string $icon, string $feature, Closure $allows, bool $offline = false): array => [
            'group' => $group, 'title' => $title, 'icon' => $icon, 'offline' => $offline, 'feature' => $feature, 'allows' => $allows, 'phase' => '5b',
        ];

        return [
            // DashboardOverview: the page is open to all; each section checks its own Policy.
            'dashboard' => $screen('reports', 'Dashboard', 'dashboard', 'dashboard', fn (User $user): bool => true, offline: true),
            // SubscriptionPolicy::view (per subscription).
            'subscriptions.statement' => $screen('collections', 'Account statement', 'statement', 'field_collections', $viewsSubscriptions),
            // SubscriptionPolicy::viewReceipt: view or recordPayment (per subscription).
            'payments.receipt' => $screen('collections', 'Receipt', 'receipt', 'field_collections',
                fn (User $user): bool => $user->can('viewAny', Subscription::class) || $user->can('recordAnyPayment', Subscription::class), offline: true),
            // The search's own rule (ListMobileSubscriptionsRequest), which browsing shares; the phone change SubscriptionPolicy::update (per subscription).
            'subscriptions.browse' => $screen('collections', 'Subscribers', 'users', 'field_collections', fn (User $user): bool => $viewsSubscriptions($user)
                || $user->can('recordAnyPayment', Subscription::class)
                || $user->hasAnyPermission(PermissionKey::AddCharges, PermissionKey::AddDiscounts, PermissionKey::AddClearings)),
            // MeterReadingPolicy::approveAny (ApproveMeterReadingsRequest).
            'readings.approval' => $screen('field', 'Approve readings', 'check', 'field_readings', fn (User $user): bool => $user->can('approveAny', MeterReading::class)),
            // ReadingCyclePolicy::view (per cycle); the decision ReadingCyclePolicy::review.
            'readings.submissions' => $screen('field', 'Readings to review', 'review', 'field_readings', fn (User $user): bool => $user->can('viewAny', ReadingCycle::class)),
            // BranchClosingAccess::view (Api\V2\CashBoxController@branch); each action BranchClosingActions::allowed.
            'cash_boxes.branch' => $screen('finance', 'Branch cash boxes', 'boxes', 'cash_boxes', fn (User $user): bool => BranchClosingAccess::view($user)),
            'cash_boxes.mine_actions' => $screen('finance', 'Confirm my boxes', 'box-check', 'cash_boxes', $ownsBoxes),
            // BankTransferAuditing::allowed (ApproveCashBoxAuditRequest, StorePeriodAuditRequest, StoreBankTransferAuditRequest).
            'audit.approvals' => $screen('finance', 'Audit approvals', 'shield', 'financial_audit',
                fn (User $user): bool => BankTransferAuditing::allowed($user) || BankTransferAuditing::allowed($user, AuditAction::ApproveBoxes)),
            // SubscriptionTransactionPolicy::viewTransactionAudit.
            'audit.transactions' => $screen('finance', 'Transaction audit', 'audit', 'financial_audit', fn (User $user): bool => $user->can('viewTransactionAudit', SubscriptionTransaction::class)),
            // SubscriptionTransactionPolicy::viewAny (ViewLedgerRequest).
            'finance.ledger' => $screen('finance', 'Financial log', 'ledger', 'advanced_reports', fn (User $user): bool => $user->can('viewAny', SubscriptionTransaction::class)),
            // SubscriptionTransactionPolicy::viewDebtAging.
            'finance.receivables' => $screen('finance', 'Debt aging', 'aging', 'advanced_reports', fn (User $user): bool => $user->can('viewDebtAging', SubscriptionTransaction::class)),
            // FinancialReportAccess::view (ViewFinancialReportRequest).
            'reports.summary' => $screen('finance', 'Financial report', 'report', 'advanced_reports', fn (User $user): bool => FinancialReportAccess::view($user)),
            // SubscriptionTransactionPolicy::viewBranchPerformance (viewForBranch per branch).
            'reports.branch_performance' => $screen('reports', 'Branch performance', 'trend', 'advanced_reports', fn (User $user): bool => $user->can('viewBranchPerformance', SubscriptionTransaction::class)),
            'collections.summary' => $screen('collections', 'My collection summary', 'summary', 'field_collections', $ownsBoxes),
            // DisconnectionListPolicy::viewAny; warn and execute per list.
            'disconnections.field' => $screen('field', 'Disconnections', 'power', 'disconnections', fn (User $user): bool => $user->can('viewAny', DisconnectionList::class)),
        ];
    }
}
