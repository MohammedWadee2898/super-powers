<?php

use App\Http\Controllers\Api\V2\AppVersionController;
use App\Http\Controllers\Api\V2\BrandController;
use App\Http\Controllers\Api\V2\CashBoxController;
use App\Http\Controllers\Api\V2\CollectionController;
use App\Http\Controllers\Api\V2\DashboardController;
use App\Http\Controllers\Api\V2\DisconnectionController;
use App\Http\Controllers\Api\V2\MeController;
use App\Http\Controllers\Api\V2\MessageController;
use App\Http\Controllers\Api\V2\MeterReadingController;
use App\Http\Controllers\Api\V2\NotificationController;
use App\Http\Controllers\Api\V2\ReadingController;
use App\Http\Controllers\Api\V2\ReadingDistributionController;
use App\Http\Controllers\Api\V2\ReportController;
use App\Http\Controllers\Api\V2\SessionController;
use App\Http\Controllers\Api\V2\SubscriptionController;
use App\Http\Controllers\Api\V2\SubscriptionRegistrationController;
use App\Http\Controllers\Api\V2\TariffSegmentController;
use App\Http\Controllers\Mobile\MobileAdjustmentController;
use App\Http\Controllers\Mobile\MobileBrandController;
use App\Http\Controllers\Mobile\MobileCashBoxController;
use App\Http\Controllers\Mobile\MobileCollectionController;
use App\Http\Controllers\Mobile\MobileDiagnosticsController;
use App\Http\Controllers\Mobile\MobileReadingAssignmentController;
use App\Http\Controllers\Mobile\MobileReadingController;
use App\Http\Controllers\Mobile\MobileReadingDistributionController;
use App\Http\Controllers\Mobile\MobileSessionController;
use App\Http\Controllers\Mobile\MobileSplitPaymentController;
use App\Http\Controllers\Mobile\MobileSubscriberMessageController;
use App\Http\Controllers\Mobile\MobileSubscriptionController;
use App\Http\Controllers\SubscriptionMessageController;
use Illuminate\Support\Facades\Route;

/**
 * The field app's API. Version 1 is served under /api/mobile/v1; the same
 * routes stay under /api/mobile, unversioned, for the builds released before
 * it, until MOBILE_APP_MIN_BUILD passes the first build that calls v1.
 */
$mobileRoutes = function (): void {
    Route::post('/login', [MobileSessionController::class, 'store'])->name('login');
    Route::get('/brand', [MobileBrandController::class, 'show'])->middleware('throttle:60,1')->name('brand');

    Route::middleware('mobile.auth')->group(function (): void {
        Route::get('/me', [MobileSessionController::class, 'show'])->name('me');
        Route::post('/logout', [MobileSessionController::class, 'destroy'])->name('logout');
        Route::post('/diagnostics', [MobileDiagnosticsController::class, 'store'])->middleware('throttle:6,1')->name('diagnostics.store');
        Route::get('/messages/subscriptions', [MobileSubscriberMessageController::class, 'index'])->name('messages.subscriptions');
        Route::get('/subscriptions', [MobileSubscriptionController::class, 'index'])->name('subscriptions.index');
        Route::post('/readings', [MobileReadingController::class, 'store'])->name('readings.store');
        Route::get('/readings', [MobileReadingController::class, 'index'])->name('readings.index');
        Route::get('/reading-assignments', [MobileReadingAssignmentController::class, 'index'])->name('reading-assignments.index');
        Route::post('/reading-assignments/sync', [MobileReadingAssignmentController::class, 'sync'])->middleware('throttle:60,1')->name('reading-assignments.sync');
        Route::get('/reading-distribution', [MobileReadingDistributionController::class, 'index'])->name('reading-distribution.index');
        Route::post('/reading-distribution/{readingCycle}/assign', [MobileReadingDistributionController::class, 'store'])->name('reading-distribution.store');
        Route::post('/reading-distribution/{readingCycle}/approve', [MobileReadingDistributionController::class, 'approve'])->name('reading-distribution.approve');
        Route::get('/collections/subscriptions', [MobileCollectionController::class, 'subscriptions'])->name('collections.subscriptions');
        Route::get('/collections/subscriptions/{subscription}', [MobileCollectionController::class, 'show'])->whereNumber('subscription')->name('collections.subscriptions.show');
        Route::post('/collections/subscriptions/{subscription}/adjustments', [MobileAdjustmentController::class, 'store'])->whereNumber('subscription')->middleware('throttle:60,1')->name('collections.subscriptions.adjustments');
        Route::get('/collections/subscriptions/{subscription}/transactions', [MobileCollectionController::class, 'transactions'])->whereNumber('subscription')->name('collections.subscriptions.transactions');
        Route::post('/collections/subscriptions/{subscription}/messages', [MobileSubscriberMessageController::class, 'store'])->whereNumber('subscription')->middleware('throttle:20,1')->name('collections.subscriptions.messages.store');
        Route::get('/collections/subscriptions/{subscription}/messages', [SubscriptionMessageController::class, 'index'])->whereNumber('subscription')->name('collections.subscriptions.messages.index');
        Route::get('/collections', [MobileCollectionController::class, 'index'])->name('collections.index');
        Route::get('/collections/reference-status', [MobileCollectionController::class, 'referenceStatus'])->name('collections.reference-status');
        Route::get('/cash-boxes', [MobileCashBoxController::class, 'index'])->name('cash-boxes.index');
        Route::post('/cash-boxes/sync', [MobileCashBoxController::class, 'sync'])->name('cash-boxes.sync');
        Route::post('/cash-boxes/{action}/{record}', [MobileCashBoxController::class, 'action'])->whereNumber('record')->name('cash-boxes.actions');
        Route::post('/audit-notes/{note}/reply', [MobileCashBoxController::class, 'reply'])->whereNumber('note')->name('audit-notes.reply');
        Route::post('/collections', [MobileCollectionController::class, 'store'])->name('collections.store');
        Route::post('/split-payments', [MobileSplitPaymentController::class, 'store'])->name('split-payments.store');
    });
};

Route::prefix('mobile/v1')->name('mobile.v1.')->middleware('mobile.supported')->group($mobileRoutes);
Route::prefix('mobile')->name('mobile.')->middleware('mobile.supported')->group($mobileRoutes);

/**
 * API v2 (docs/saas/api-v2/openapi.yaml): the React Native app's API, on
 * each company's own address. One error shape (App\Support\Api\ApiErrors),
 * one list shape (App\Support\Api\Paginated), and every write made once per
 * `operation_id` (`v2.idempotent`). The phase 5a (field) routes.
 */
Route::prefix('v2')->name('v2.')->group(function (): void {
    Route::get('/app/version', AppVersionController::class)->middleware('throttle:v2-version')->name('app.version');

    Route::middleware('v2.supported')->group(function (): void {
        Route::get('/brand', BrandController::class)->middleware('throttle:v2-public')->name('brand');
        Route::post('/auth/login', [SessionController::class, 'store'])->name('auth.login');
        // A temporary password replaced with the sign-in's change ticket (no session yet): the only route the ticket opens.
        Route::post('/password', [SessionController::class, 'changePassword'])->name('password');

        Route::middleware(['v2.auth', 'v2.feature:mobile_app'])->group(function (): void {
            Route::post('/auth/logout', [SessionController::class, 'destroy'])->name('auth.logout');
            Route::get('/me', [MeController::class, 'show'])->middleware('throttle:v2-read')->name('me');
            Route::put('/me/work-branch', [MeController::class, 'updateWorkBranch'])->middleware(['throttle:v2-write', 'v2.feature:multi_branch'])->name('me.work-branch');
            Route::post('/diagnostics', [MobileDiagnosticsController::class, 'store'])->middleware('throttle:v2-diagnostics')->name('diagnostics');

            Route::middleware('v2.feature:field_readings')->group(function (): void {
                Route::get('/reading-assignments', [MobileReadingAssignmentController::class, 'index'])->middleware('throttle:v2-read')->name('reading-assignments.index');
                Route::post('/reading-assignments/sync', [MobileReadingAssignmentController::class, 'sync'])->middleware('throttle:v2-sync')->name('reading-assignments.sync');
                Route::get('/readings', [ReadingController::class, 'index'])->middleware('throttle:v2-read')->name('readings.index');
                Route::post('/readings', [ReadingController::class, 'store'])->middleware(['throttle:v2-write', 'v2.idempotent'])->name('readings.store');
                Route::get('/meter-readings', [MeterReadingController::class, 'index'])->middleware('throttle:v2-read')->name('meter-readings.index');
                Route::post('/meter-readings/approve', [MeterReadingController::class, 'approve'])->middleware(['throttle:v2-write', 'v2.idempotent'])->name('meter-readings.approve');
                Route::get('/reading-cycles/current', [MeterReadingController::class, 'currentCycle'])->middleware('throttle:v2-read')->name('reading-cycles.current');
                Route::get('/reading-cycles/{readingCycle}/submissions', [MeterReadingController::class, 'submissions'])->whereNumber('readingCycle')->middleware('throttle:v2-read')->name('reading-cycles.submissions');
                Route::post('/reading-submissions/{readingSubmission}/review', [MeterReadingController::class, 'review'])->whereNumber('readingSubmission')->middleware(['throttle:v2-write', 'v2.idempotent'])->name('reading-submissions.review');
            });

            Route::middleware('v2.feature:reading_distribution')->group(function (): void {
                Route::get('/reading-distribution', [MobileReadingDistributionController::class, 'index'])->middleware('throttle:v2-read')->name('reading-distribution');
                Route::post('/reading-cycles/{readingCycle}/assignments', [ReadingDistributionController::class, 'assign'])->whereNumber('readingCycle')->middleware(['throttle:v2-write', 'v2.idempotent'])->name('reading-cycles.assignments');
                Route::post('/reading-cycles/{readingCycle}/assignments/approve', [ReadingDistributionController::class, 'approve'])->whereNumber('readingCycle')->middleware(['throttle:v2-write', 'v2.idempotent'])->name('reading-cycles.assignments.approve');
            });

            Route::middleware('v2.feature:field_collections')->group(function (): void {
                Route::middleware('throttle:v2-read')->group(function (): void {
                    Route::get('/subscriptions', [SubscriptionController::class, 'index'])->name('subscriptions.index');
                    Route::get('/subscriptions/{subscription}', [SubscriptionController::class, 'show'])->whereNumber('subscription')->name('subscriptions.show');
                    Route::get('/subscriptions/{subscription}/transactions', [SubscriptionController::class, 'transactions'])->whereNumber('subscription')->name('subscriptions.transactions');
                    Route::get('/payments/reference-status', [MobileCollectionController::class, 'referenceStatus'])->name('payments.reference-status');
                    Route::get('/collections/today', [MobileCollectionController::class, 'index'])->name('collections.today');
                    Route::get('/collections/summary', [CashBoxController::class, 'summary'])->name('collections.summary');
                    Route::get('/subscriptions/{subscription}/statement', [SubscriptionController::class, 'statement'])->whereNumber('subscription')->name('subscriptions.statement');
                    Route::get('/subscriptions/{subscription}/payments/{transaction}/receipt', [SubscriptionController::class, 'receipt'])->whereNumber(['subscription', 'transaction'])->name('subscriptions.payments.receipt');
                });
                Route::middleware(['throttle:v2-write', 'v2.idempotent'])->group(function (): void {
                    Route::post('/subscriptions/{subscription}/payments', [CollectionController::class, 'payment'])->whereNumber('subscription')->name('subscriptions.payments');
                    foreach (['charges' => 'charge', 'discounts' => 'discount', 'clearings' => 'clearing'] as $path => $adjustment) {
                        Route::post("/subscriptions/{subscription}/{$path}", [CollectionController::class, 'adjustment'])->whereNumber('subscription')->defaults('adjustment', $adjustment)->name("subscriptions.{$path}");
                    }
                    Route::patch('/subscriptions/{subscription}/phone', [SubscriptionController::class, 'updatePhone'])->whereNumber('subscription')->name('subscriptions.phone');
                    Route::post('/split-payments', [CollectionController::class, 'splitPayment'])->middleware('v2.feature:split_payments')->name('split-payments');
                });
            });

            // Phase 5c: registering and editing subscribers, and their customer segments, as the website does
            // (no plan feature beyond the app's own; the plan's subscriber limit applies to registering).
            Route::middleware('throttle:v2-read')->group(function (): void {
                Route::get('/subscriptions/new', [SubscriptionRegistrationController::class, 'create'])->name('subscriptions.create');
                Route::get('/subscriptions/{subscription}/edit', [SubscriptionRegistrationController::class, 'edit'])->whereNumber('subscription')->name('subscriptions.edit');
                Route::get('/meter-boxes/options', [SubscriptionRegistrationController::class, 'meterBoxes'])->name('meter-boxes.options');
                Route::get('/tariff-segments', [TariffSegmentController::class, 'index'])->name('tariff-segments.index');
            });
            Route::middleware(['throttle:v2-write', 'v2.idempotent'])->group(function (): void {
                Route::post('/subscriptions', [SubscriptionRegistrationController::class, 'store'])->name('subscriptions.store');
                Route::put('/subscriptions/{subscription}', [SubscriptionRegistrationController::class, 'update'])->whereNumber('subscription')->name('subscriptions.update');
                Route::post('/tariff-segments', [TariffSegmentController::class, 'store'])->name('tariff-segments.store');
                Route::put('/tariff-segments/{tariff_segment}', [TariffSegmentController::class, 'update'])->whereNumber('tariff_segment')->name('tariff-segments.update');
            });
            Route::middleware('v2.feature:sms_messaging')->group(function (): void {
                Route::get('/messages/subscribers', [MessageController::class, 'subscribers'])->middleware('throttle:v2-read')->name('messages.subscribers');
                Route::get('/subscriptions/{subscription}/messages', [MessageController::class, 'index'])->whereNumber('subscription')->middleware('throttle:v2-read')->name('subscriptions.messages.index');
                Route::post('/subscriptions/{subscription}/messages', [MessageController::class, 'store'])->whereNumber('subscription')->middleware(['throttle:v2-sms', 'v2.idempotent'])->name('subscriptions.messages.store');
            });

            Route::middleware('v2.feature:cash_boxes')->group(function (): void {
                Route::get('/cash-boxes/mine', [CashBoxController::class, 'mine'])->middleware('throttle:v2-read')->name('cash-boxes.mine');
                Route::get('/branches/{branch}/cash-boxes', [CashBoxController::class, 'branch'])->whereNumber('branch')->middleware('throttle:v2-read')->name('branches.cash-boxes');
                Route::middleware(['throttle:v2-write', 'v2.idempotent'])->group(function (): void {
                    Route::post('/branches/{branch}/cash-boxes/actions/{action}', [CashBoxController::class, 'branchAction'])->whereNumber('branch')->name('branches.cash-boxes.actions');
                    Route::post('/cash-boxes/{box}/confirm', [CashBoxController::class, 'confirm'])->whereNumber('box')->name('cash-boxes.confirm');
                    Route::post('/audit-notes/{note}/reply', [CashBoxController::class, 'reply'])->whereNumber('note')->name('audit-notes.reply');
                });
            });

            Route::get('/notifications', [NotificationController::class, 'index'])->middleware('throttle:v2-read')->name('notifications.index');
            Route::post('/notifications/read', [NotificationController::class, 'read'])->middleware(['throttle:v2-write', 'v2.idempotent'])->name('notifications.read');

            Route::middleware('v2.feature:disconnections')->group(function (): void {
                Route::get('/disconnection-lists', [DisconnectionController::class, 'index'])->middleware('throttle:v2-read')->name('disconnection-lists.index');
                Route::get('/disconnection-lists/{disconnectionList}', [DisconnectionController::class, 'show'])->whereNumber('disconnectionList')->middleware('throttle:v2-read')->name('disconnection-lists.show');
                Route::post('/disconnection-lists/{disconnectionList}/items/preview', [DisconnectionController::class, 'preview'])->whereNumber('disconnectionList')->middleware('throttle:v2-read')->name('disconnection-lists.items.preview');
                Route::post('/disconnection-lists/{disconnectionList}/items/warn', [DisconnectionController::class, 'warn'])->whereNumber('disconnectionList')->middleware(['throttle:v2-sms', 'v2.idempotent'])->name('disconnection-lists.items.warn');
                Route::post('/disconnection-lists/{disconnectionList}/items/confirm', [DisconnectionController::class, 'confirm'])->whereNumber('disconnectionList')->middleware(['throttle:v2-write', 'v2.idempotent'])->name('disconnection-lists.items.confirm');
            });

            Route::middleware(['v2.feature:dashboard', 'throttle:v2-read'])->group(function (): void {
                Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
                Route::get('/dashboard/debts', [DashboardController::class, 'debts'])->name('dashboard.debts');
                Route::get('/dashboard/latest-payments', [DashboardController::class, 'latestPayments'])->name('dashboard.latest-payments');
            });

            Route::middleware(['v2.feature:advanced_reports', 'throttle:v2-read'])->group(function (): void {
                Route::get('/ledger', [ReportController::class, 'ledger'])->name('ledger');
                Route::get('/receivables', [ReportController::class, 'receivables'])->name('receivables');
                Route::get('/reports/summary', [ReportController::class, 'summary'])->name('reports.summary');
                Route::get('/branch-performance', [ReportController::class, 'branchPerformance'])->name('branch-performance.index');
                Route::get('/branch-performance/{branch}', [ReportController::class, 'branchPerformanceDetail'])->whereNumber('branch')->name('branch-performance.show');
            });

            Route::middleware('v2.feature:financial_audit')->group(function (): void {
                Route::get('/transaction-audit', [ReportController::class, 'transactionAudit'])->middleware('throttle:v2-read')->name('transaction-audit');
                Route::get('/cash-box-entries/{entry}/bank-audit', [CashBoxController::class, 'bankAudit'])->whereNumber('entry')->middleware('throttle:v2-read')->name('cash-box-entries.bank-audit.show');
                Route::middleware(['throttle:v2-write', 'v2.idempotent'])->group(function (): void {
                    Route::post('/cash-boxes/{cashBox}/audit', [CashBoxController::class, 'audit'])->whereNumber('cashBox')->name('cash-boxes.audit');
                    Route::post('/period-audits', [CashBoxController::class, 'periodAudit'])->name('period-audits');
                    Route::post('/cash-box-entries/{entry}/bank-audit', [CashBoxController::class, 'storeBankAudit'])->whereNumber('entry')->name('cash-box-entries.bank-audit.store');
                });
            });
        });
    });
});
