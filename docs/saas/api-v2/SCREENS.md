# مصفوفة شاشات تطبيق الهاتف (API v2)

> حُذف تطبيق Flutter (`mobile/`) من المستودع بعد اكتمال تطبيق React Native (`apps/mobile`). مراجع ملفاته في هذه الوثيقة (`mobile/lib/…`، `….dart`) تشير إلى آخر نسخة منه في تاريخ git (الإيداع `c2099a0` على `main`)، وتبقى هنا سجلًا لما بُني بديله. `/api/mobile/v1` يبقى للنسخ المثبّتة منه حتى قرار إيقافها.

الحالة: تصميم للمراجعة. لا يتضمن تعديلاً على كود التطبيق.
المرجع: `docs/saas/SYSTEM-DESIGN.md` (الأقسام 11، 13، 17) على الفرع `claude/saas-system-design`.

## 0. كيف تُقرأ هذه الوثيقة

لكل صفحة ويب (مجموعات `resources/js/Pages`) قرار واحد من ثلاثة:

| المرحلة | المعنى |
|---|---|
| **5أ** | العمل الميداني: تطابق كامل مع تطبيق Flutter الحالي (`mobile/lib/**`)، لا يُفقد أي سلوك |
| **5ب** | الإدارة اليومية: لوحة المؤشرات، كشف الحساب، الموافقات، التدقيق، التقارير الأساسية |
| **ويب فقط** | يبقى على الموقع (والموقع متجاوب مع الهاتف أصلاً) |

لكل شاشة هاتف:

- **الصلاحية:** الشرط الذي يكشف الشاشة، منسوخاً من الـ Policy أو الـ Form Request كما هو في الكود (مع مسار الملف). الصلاحيات من `app/Enums/PermissionKey.php` (98 حالة). المدير العام (`User::isSuperAdmin()`) يمرّ على كل `hasPermission` (`app/Models/User.php`).
- **ميزة الخطة:** مفتاح مقترح لبوابة الميزات `PlanFeatures` (القسم 8 من تصميم النظام). الشاشة تظهر إذا **الخطة تسمح** و**المستخدم يملك الصلاحية**.
- **المسارات:** من `openapi.yaml` في هذا المجلد (المسار نسبي إلى `/api/v2`).
- **دون اتصال:** هل يجب أن تعمل الشاشة دون شبكة، وكيف.

### مفاتيح ميزات الخطة المقترحة

| المفتاح | ما يفتحه | ملاحظة |
|---|---|---|
| `mobile_app` | تطبيق الهاتف كله | كل الخطط حسب جدول القسم 8 (✓ في الثلاث)، لكنه مفتاح مستقل ليتمكن المالك من إيقافه |
| `field_readings` | القراءات الميدانية والقراءات الأسبوعية | |
| `reading_distribution` | توزيع القراءات من الهاتف | |
| `field_collections` | التحصيل، الدفعات، التحميل/الخصم/المقاصة، قارئ الإيصالات | |
| `split_payments` | الحوالة الموزّعة على عدة مشتركين | |
| `sms_messaging` | الرسائل للمشتركين | يطابق "الرسائل SMS/واتساب" (غير متاحة في الأساسية) |
| `cash_boxes` | الصناديق (صندوقي، صناديق الفرع) | |
| `dashboard` | لوحة المؤشرات | كل الخطط |
| `advanced_reports` | التقارير المالية، أعمار الديون، أداء الفروع، السجل المالي | يطابق "التقارير المتقدمة والتدقيق" |
| `financial_audit` | سجل تدقيق الحركات، موافقات المدقق المالي | نفس البند |
| `disconnections` | قوائم القطع | |
| `multi_branch` | تبديل فرع العمل، مقارنة الفروع | يتبع حد الفروع في الخطة |

المفاتيح تُخزَّن في `plan_features` في القاعدة المركزية (القسم 7)، ويُرسلها `GET /me` في `plan.features`. لا يُكتب أي اسم خطة في الكود.

### مصدر واحد لقائمة الشاشات

**تصحيح لافتراض في تصميم النظام (القسم 11):** `app/Support/Navigation` لا يبني القائمة اليوم؛ فيه ملف واحد `DashboardReturn.php` (مساعد إعادة توجيه). قائمة الويب تُبنى في المتصفح من `resources/js/lib/navigation.js` اعتماداً على الخريطة المنطقية `can` التي يشاركها `app/Http/Middleware/HandleInertiaRequests.php` (الأسطر 98–133 تقريباً). لذلك المطلوب في المرحلة 4 (انظر `GAPS.md` بند G1):

1. صنف جديد `App\Support\Navigation\ScreenCatalog` يحوي كل شاشة (ويب وهاتف) بمفتاحها، صلاحيتها (Policy أو Gate) وميزة الخطة.
2. `HandleInertiaRequests` يبني `can` منه، و`navigation.js` يبقى للعرض فقط.
3. `GET /api/v2/me` يُرجع `screens[]` من الصنف نفسه، فلا تُكتب قواعد الظهور مرتين.

---

## 1. ملخص الأعداد

| | العدد |
|---|---|
| مجموعات صفحات الويب المفحوصة | 26 مجلداً/ملفاً تحت `resources/js/Pages` (منها `Settings` بسبع صفحات فرعية) |
| شاشات المرحلة 5أ | **20** (18 تطابق Flutter + شاشتان جديدتان: رمز الشركة، التحديث الإلزامي) |
| شاشات المرحلة 5ب | **16** |
| شاشات المرحلة 5ج | **3** |
| مجموعات ويب فقط بالكامل | **15** (+ أجزاء من مجموعات أخرى، انظر القسم 4) |

---

## 2. المرحلة 5أ: العمل الميداني (تطابق Flutter)

الأعمدة: المفتاح (يُستخدم في `screens[]`)، مصدر Flutter، الصلاحية، ميزة الخطة، المسارات، دون اتصال.

| # | المفتاح / الشاشة | يقابل في Flutter | الصلاحية (الكود) | الميزة | مسارات v2 | دون اتصال |
|---|---|---|---|---|---|---|
| F01 | `tenant.code` رمز الشركة | — جديدة (Flutter مثبّت على خادم واحد عبر `API_BASE_URL`) | لا شيء (قبل الدخول) | — | `GET /tenants/resolve` (على النطاق المركزي)، `GET /brand` | تُحفظ نتيجة آخر رمز؛ عند الفتح التالي لا حاجة للشبكة حتى الدخول |
| F02 | `auth.login` الدخول | `lib/auth/login_page.dart` | لا شيء. يُرفض حساب "مدقق فقط" بـ403 (`User::isAuditOnly()`، `app/Http/Middleware/AuthenticateMobileToken.php`) | `mobile_app` | `POST /auth/login`، `GET /brand` | لا (يحتاج شبكة). الهوية المحفوظة تُعرض |
| F03 | `app.update_required` تحديث إلزامي | — جديدة (Flutter يعرض رسالة 426 كخطأ عادي فقط) | لا شيء | — | أي استجابة 426، `GET /app/version` | يعرض آخر حالة معروفة |
| F04 | `home` الرئيسية | `lib/shell/field_shell_home.dart` | لا شيء؛ بطاقاتها تتبع `screens[]` | `mobile_app` | `GET /me`، `GET /reading-assignments`، `GET /collections/today` | **نعم**: من المخزن المحلي (الجدول، الطابور، المسودات، الدفعات غير المؤكدة) |
| F05 | `readings.entry` إدخال القراءات (الطبلونات ← المشتركون ← لوحة الأرقام) | `lib/readings/reading_flow*.dart` | `hasPermission(PermissionKey::RecordMeterReadings)` (`app/Http/Requests/SyncMobileReadingsRequest.php`، `MobileReadingAssignmentController@index`) | `field_readings` | `GET /reading-assignments` | **نعم، كاملاً**: الجدول محفوظ، الإدخال يذهب إلى طابور محلي، نافذة الإدخال تُحسب بالساعة الموثوقة |
| F06 | `readings.sync` مراجعة وإرسال القراءات | `lib/readings/queued_readings.dart` | نفسها | `field_readings` | `POST /reading-assignments/sync` (دفعات حتى 50)، `POST /readings` (قراءة غير مُسندة) | **نعم**: المراجعة دون شبكة؛ الإرسال يدوي فقط عند الاتصال |
| F07 | `readings.weekly` القراءات الأسبوعية (عرض) | `lib/readings/weekly_readings_page.dart` | `MeterReadingPolicy::viewAny`: أيٌّ من `RecordMeterReadings`، `ViewMeterReadings`، `ApproveMeterReadings` (`app/Policies/MeterReadingPolicy.php`). اختيار الأسبوع يحتاج `browseWeeks` ← `BrowseMeterReadingWeeks` | `field_readings` | `GET /readings` | لا (كما في Flutter) |
| F08 | `readings.distribution` توزيع القراءات | `lib/readings/reading_distribution_page.dart` | `hasAnyPermission(ManageReadingAssignments, ApproveReadingAssignments)` (`app/Http/Requests/ViewMobileReadingDistributionRequest.php`) ثم `ReadingCyclePolicy::view/manage/approve` | `reading_distribution` | `GET /reading-distribution`، `POST /reading-cycles/{cycle}/assignments`، `POST /reading-cycles/{cycle}/assignments/approve` | لا |
| F09 | `collections.search` التحصيل: بحث المشتركين + ملخص اليوم | `lib/collection/collection_view.dart`، `lib/shell/field_shell_collections.dart` | البحث: `can('recordAnyPayment', Subscription)` أو `can('viewAny', Subscription)` أو `hasAnyPermission(AddCharges, AddDiscounts, AddClearings)` (`app/Http/Requests/ListMobileSubscriptionsRequest.php`). ملخص اليوم: `hasPermission(RecordCollections)` | `field_collections` | `GET /subscriptions`، `GET /collections/today` | جزئياً: لافتات الدفعات غير المؤكدة تُعرض دون شبكة؛ البحث يحتاج شبكة (كما في Flutter) |
| F10 | `collections.subscriber` صفحة المشترك | `lib/collection/subscriber_page.dart` | نفس شرط البحث؛ أزرار الإجراءات من `permissions` في الاستجابة (`App\Support\Ledger\MobileCollectionData::show`) | `field_collections` | `GET /subscriptions/{subscription}` | لا (تحديث كل 30 ث أثناء العرض) |
| F11 | `collections.payment` تسجيل دفعة + الوصل | `lib/collection/payment_page.dart`، `payment_form.dart` | `SubscriptionPolicy::recordPayment` + طريقة الدفع ضمن `User::allowedPaymentMethods()` (`RecordCashPayments` / `RecordTransferPayments`) | `field_collections` | `POST /subscriptions/{subscription}/payments`، `GET /payments/reference-status` | لا يُسجَّل دون شبكة، لكن الطلب يُحفظ **قبل** الإرسال ويُعاد بنفس `operation_id` إن انقطع الرد |
| F12 | `collections.receipt_reader` قارئ الإيصال (OCR) | `lib/collection/receipt_reader_page.dart`، `receipt_scan.dart` | يُفتح من F11/F13 فقط | `field_collections` | لا شيء (على الجهاز) + `GET /payments/reference-status` (جديد في الاستخدام) | **نعم** (ML Kit على الجهاز) |
| F13 | `collections.split` حوالة موزّعة | `lib/collection/split_payment_page.dart` | `SubscriptionPolicy::recordSplitPayment` = `recordAnyPayment` + `RecordTransferPayments`، و`recordPayment` لكل جزء | `split_payments` | `POST /split-payments`، `GET /subscriptions?search=` | مثل F11 |
| F14 | `collections.adjustment` تحميل / خصم / مقاصة | `lib/collection/adjustment_page.dart` | `SubscriptionPolicy::addCharge` (`AddCharges`)، `addDiscount` (`AddDiscounts`)، `addClearing` (`AddClearings`) | `field_collections` | `POST /subscriptions/{subscription}/charges`، `/discounts`، `/clearings` | مثل F11 |
| F15 | `collections.history` الحركات المالية | `lib/collection/subscriber_history_page.dart` | `SubscriptionPolicy::view` | `field_collections` | `GET /subscriptions/{subscription}/transactions` | لا |
| F16 | `messages.subscribers` قائمة مشتركي الرسائل | `lib/messages/message_subscribers_page.dart` | `MessageBatchPolicy::viewAny`: `ViewMessages` أو `SendMessages` (`app/Policies/MessageBatchPolicy.php`) | `sms_messaging` | `GET /messages/subscribers` | لا |
| F17 | `messages.send` إرسال رسالة | `lib/messages/subscriber_message_page.dart` | `MessageBatchPolicy::create` ← `SendMessages`؛ ويحتاج تفعيل SMS (`SmsGateway::deliversMessages()`) | `sms_messaging` | `POST /subscriptions/{subscription}/messages` | لا؛ `operation_id` يُعاد استخدامه بعد انقطاع الشبكة |
| F18 | `messages.history` سجل الرسائل | `lib/messages/subscriber_message_history_page.dart` | `MessageBatchPolicy::viewAny` (`app/Http/Requests/ListSubscriptionMessagesRequest.php`) | `sms_messaging` | `GET /subscriptions/{subscription}/messages` | لا |
| F19 | `cash_boxes.mine` صندوقي (عرض) | `lib/cash_boxes/cash_boxes_page.dart` | `SubscriptionPolicy::viewOwnCashBoxes`: أيٌّ من `RecordCollections`، `AddCharges`، `AddDiscounts`، `AddClearings` | `cash_boxes` | `GET /cash-boxes/mine` | لا |
| F20 | `account` الحساب (المظهر، الصلاحيات، سجل الأخطاء، الخروج) | `lib/shell/field_shell_account.dart` | لا شيء | `mobile_app` | `GET /me`، `POST /diagnostics`، `POST /auth/logout` | **نعم** للعرض والمظهر؛ الخروج محجوب ما دام في الطابور قراءات |

**تبويب "الإرسال"** في Flutter يظهر إذا كان المستخدم يقرأ **أو** كان في الطابور قراءات (`lib/shell/field_shell.dart:320-330`). هذه القاعدة محلية (تعتمد على الطابور) وتبقى في التطبيق، فوق `screens[]`.

---

## 3. المرحلة 5ب: الإدارة اليومية

| # | المفتاح / الشاشة | صفحة الويب المقابلة | الصلاحية (الكود) | الميزة | مسارات v2 | دون اتصال |
|---|---|---|---|---|---|---|
| M01 | `dashboard` لوحة المؤشرات | `Dashboard.jsx` (`DashboardController@index`) | لا بوابة للصفحة (`ViewDashboardRequest::authorize()` = true)؛ كل قسم بشرطه داخل `App\Support\Reports\DashboardOverview`: التحصيل `can('viewAny', SubscriptionTransaction)`، المشتركون `can('viewAny', Subscription)`، الطبلونات `can('viewAny', MeterBox)`، القراءات `can('viewAny', MeterReading)`، القطع `can('viewAny', DisconnectionList)`، الصناديق `BranchClosingAccess::view`، الديون `can('viewDebtAging', SubscriptionTransaction)` | `dashboard` | `GET /dashboard`، `GET /dashboard/debts`، `GET /dashboard/latest-payments` | آخر نسخة مخزّنة تُعرض مع "آخر تحديث" |
| M02 | `subscriptions.statement` كشف الحساب الكامل | `Subscriptions/Statement.jsx` (`SubscriptionStatementController@show`) | `SubscriptionPolicy::view` | `field_collections` | `GET /subscriptions/{subscription}/statement` | لا |
| M03 | `payments.receipt` عرض الوصل ومشاركته | `Subscriptions/PaymentReceipt.jsx` (`SubscriptionPaymentController@receipt`) | فحص داخل المتحكم: `can('view', $subscription)` أو `can('recordPayment', $subscription)`، والمدقق ضمن فروعه (انظر `GAPS.md` G6) | `field_collections` | `GET /subscriptions/{subscription}/payments/{transaction}/receipt` | الوصل الأخير يُحفظ للمشاركة |
| M04 | `subscriptions.browse` المشتركون (تصفّح وتصفية) + تعديل الهاتف | `Subscriptions/Index.jsx`، `PhoneQuickEdit.jsx` | `SubscriptionPolicy::viewAny`؛ الهاتف: `SubscriptionPolicy::update` (`UpdateSubscriptionPhoneRequest`) | `field_collections` | `GET /subscriptions` (بفلاتر)، `PATCH /subscriptions/{subscription}/phone` | لا |
| M05 | `readings.approval` اعتماد القراءات | `MeterReadings/Index.jsx` + `ReadingApprovalDialog.jsx` | `MeterReadingPolicy::approveAny` ← `ApproveMeterReadings` (`ApproveMeterReadingsRequest`) | `field_readings` | `GET /meter-readings`، `POST /meter-readings/approve` | لا |
| M06 | `readings.submissions` مراجعة قراءات "تحتاج مراجعة" | `ReadingCycles/Submissions.jsx` | `ReadingCyclePolicy::view`؛ القرار `review` ← `ReviewReadingSubmissions` (`ReviewReadingSubmissionRequest`) | `field_readings` | `GET /reading-cycles/current` (الدورة التي تُراجَع)، `GET /reading-cycles/{cycle}/submissions`، `POST /reading-submissions/{submission}/review` | لا |
| M07 | `cash_boxes.branch` صناديق الفرع: استلام، اعتماد نوع، تأكيد تحويل، بدء | `Payments/BranchCashBoxes.jsx` (`CashBoxController@cashBoxes`، `BranchClosingController@action`) | العرض `BranchClosingAccess::view`؛ `receive`/`receive-type`/`electronic` ← `BranchClosingAccess::receive` (`CloseCashBoxes` أو مستلم الفرع أو معتمده)؛ `start` ← `BranchClosingAccess::manage` (`ManageBranchClosings`) — `app/Support/Closing/BranchClosingAccess.php` | `cash_boxes` | `GET /branches/{branch}/cash-boxes`، `POST /branches/{branch}/cash-boxes/actions/{action}` | لا |
| M08 | `cash_boxes.mine_actions` صندوقي: تأكيد الإغلاق والرد على ملاحظة التدقيق | `Payments/CashBoxes.jsx`، `CollectorCashBox.jsx` | `SubscriptionPolicy::viewOwnCashBoxes` (+ ملكية الصندوق في `CashBoxReceiving::confirmBox`) | `cash_boxes` | `POST /cash-boxes/{box}/confirm`، `POST /audit-notes/{note}/reply` | لا |
| M09 | `audit.approvals` موافقات المدقق: اعتماد صناديق/فترة، تدقيق حوالة | `Payments/AuditApprovalDialog.jsx`، `BankTransferAuditForm.jsx` | `BankTransferAuditing::allowed($user, AuditAction::ApproveBoxes)` / `ApprovePeriods` / `ReviewTransfers` (`app/Http/Requests/ApproveCashBoxAuditRequest.php`، `StorePeriodAuditRequest.php`، `StoreBankTransferAuditRequest.php`)؛ الأساس `AuditClosings` | `financial_audit` | `POST /cash-boxes/{box}/audit`، `POST /period-audits`، `GET`/`POST /cash-box-entries/{entry}/bank-audit` | لا |
| M10 | `audit.transactions` سجل تدقيق الحركات | `TransactionAudit/Index.jsx` | `SubscriptionTransactionPolicy::viewTransactionAudit`: `canAuditAction(AuditAction::ViewHistory)` أو `ViewTransactionAudit` | `financial_audit` | `GET /transaction-audit` | لا |
| M11 | `finance.ledger` السجل المالي (عرض) | `Ledger/Index.jsx` | `SubscriptionTransactionPolicy::viewAny`: `canAuditAction(AuditAction::ViewLedger)` أو `ViewCollections` | `advanced_reports` | `GET /ledger` | لا |
| M12 | `finance.receivables` أعمار الديون | `Receivables/Index.jsx` | `SubscriptionTransactionPolicy::viewDebtAging` ← `ViewDebtAging` | `advanced_reports` | `GET /receivables` | لا |
| M13 | `reports.summary` التقرير المالي (ملخص) | `Reports/Index.jsx` | `FinancialReportAccess::view`: `ViewFinancialReports` أو `ViewAllFinancialReports` (`app/Support/Reports/FinancialReportAccess.php`) | `advanced_reports` | `GET /reports/summary` | لا |
| M14 | `reports.branch_performance` أداء الفروع | `BranchPerformance/Index.jsx`، `Show.jsx` | `viewBranchPerformance` ← `ViewBranchPerformance`؛ صفحة فرع `viewForBranch` | `advanced_reports` + `multi_branch` للمقارنة | `GET /branch-performance`، `GET /branch-performance/{branch}` | لا |
| M15 | `collections.summary` ملخص التحصيل للمحصّل | `Payments/Summary.jsx` (`PaymentController@summary`) | `SubscriptionPolicy::viewOwnCashBoxes` | `field_collections` | `GET /collections/summary` | لا |
| M16 | `disconnections.field` قوائم القطع: عرض، إنذار، تنفيذ | `Disconnections/Index.jsx`، `Show.jsx` | `DisconnectionListPolicy::viewAny/view` (أيٌّ من `ViewDisconnections`، `ManageDisconnections`، `WarnDisconnections`، `ExecuteDisconnections`)؛ الإنذار `warn` ← `WarnDisconnections`؛ التنفيذ `execute` ← `ExecuteDisconnections`؛ تغيير الرسم `ChangeDisconnectionFee` | `disconnections` | `GET /disconnection-lists`، `GET /disconnection-lists/{list}`، `POST /disconnection-lists/{list}/items/warn`، `POST /disconnection-lists/{list}/items/confirm` | **مرشّح للعمل دون اتصال لاحقاً** (التنفيذ في الميدان)؛ في 5ب يحتاج شبكة. **قرار للمالك** |

إضافات مشتركة في 5ب (ليست شاشات مستقلة):

- **الإشعارات** (جرس الويب: `activity` في `HandleInertiaRequests`، `ReadNotificationController`): `GET /notifications`، `POST /notifications/read`.
- **فرع العمل** (شريحة الشريط العلوي للمدير العام، `BranchViewContext`): `PUT /me/work-branch`. يظهر إذا `BranchViewContext::available()` وميزة `multi_branch`.

---

## 3أ. المرحلة 5ج: تسجيل المشتركين وتصنيفهم

لا ميزة خطة لها غير `mobile_app` (كما على الويب)؛ تسجيل مشترك يخضع لحد المشتركين في الخطة (`errors.plan_limit`). القواعد والصلاحيات من نماذج الويب نفسها، والحفظ في `App\Support\Subscriptions\SubscriptionRegistration` يشترك فيه الويب والتطبيق.

| # | المفتاح / الشاشة | صفحة الويب المقابلة | الصلاحية (الكود) | الميزة | مسارات v2 | دون اتصال |
|---|---|---|---|---|---|---|
| M17 | `subscriptions.create` مشترك جديد | `Subscriptions/Create.jsx` (`SubscriptionController@store`) | `SubscriptionPolicy::create` ← `CreateSubscriptions` (`StoreSubscriptionRequest`) | `mobile_app` | `GET /subscriptions/new`، `GET /meter-boxes/options`، `POST /subscriptions` | لا؛ العملية المعلّقة تُحفظ وتُعاد بنفس `operation_id` |
| M18 | `subscriptions.edit` تعديل مشترك | `Subscriptions/Edit.jsx` (`SubscriptionController@update`) | `SubscriptionPolicy::update` (لكل مشترك: `UpdateSubscriptions` في فرع العمل، أو المدير العام؛ لا مؤرشف) | `mobile_app` | `GET /subscriptions/{subscription}/edit`، `GET /meter-boxes/options`، `PUT /subscriptions/{subscription}` | لا؛ كما سبق |
| M19 | `segments.manage` تصنيف الزبائن: عرض، إضافة، تعديل الاسم | `Tariffs/Index.jsx` (قسم التصنيفات، `TariffSegmentController`) | `TariffSegmentPolicy::viewAny` (`ViewTariffs`/`CreateTariffs`/`UpdateTariffs`)؛ الإضافة `create` ← `CreateTariffs`؛ التعديل `update` ← `UpdateTariffs` | `mobile_app` | `GET /tariff-segments`، `POST /tariff-segments`، `PUT /tariff-segments/{segment}` | لا |

الحذف (مشترك أو تصنيف)، والأرشفة، والتعديل الجماعي، وتعديل البيانات الشخصية المشتركة تبقى على الويب.

---

## 4. ويب فقط (مع السبب)

| مجموعة الويب | الصفحات | القرار | السبب |
|---|---|---|---|
| `Areas`، `SubAreas`، `Governorates` | Create/Edit/Index | ويب فقط | إعداد خريطة الشركة؛ صلاحيات على مستوى الشركة (`PermissionKey::isCompanyWide()`) |
| `Branches` | Index/Create/Edit/Access/DomainModal | ويب فقط | إعداد عميق ونطاقات الفروع |
| `CircuitBreakers`، `Tariffs` | Index/Create/Edit | ويب فقط | جداول أسعار؛ تغييرها نادر وحساس (تصنيف الزبائن وحده في 5ج، M19) |
| `MeterBoxes` | Index/Create/Edit/Subscriptions | ويب فقط | إدارة البنية؛ الهاتف يقرأ الطبلونات ضمن جدول القراءات فقط |
| `CompanyForms` | Index/Editor/Print | ويب فقط | مصمم مستندات وطباعة |
| `Print` | `ReadingReport.jsx` | ويب فقط | طباعة ورقية |
| `Settings/Appearance` | محرر الهوية | ويب فقط | قرار تصميم النظام (القسم 13) |
| `Settings/PrintTemplates` + قوالب Excel | | ويب فقط | قرار تصميم النظام |
| `Settings/Permissions` | محرر الصلاحيات والتفويض | ويب فقط | إعداد عميق وحساس |
| `Settings/Payments`، `Settings/Sms`، `Settings/ReadingSchedule` | | ويب فقط | إعدادات عميقة |
| `Settings/MobileApp` | صفحة تنزيل APK | **تُستبدل** | تُستبدل بروابط المتجر/OTA (انظر `MOBILE-APP.md` القسم 9) |
| `Users` | Index/Create/Edit/UserTypes | ويب فقط | إدارة الحسابات |
| `Messages` | Index/Create/Show (الحملات الجماعية) | ويب فقط | التأليف الجماعي والقوالب؛ الهاتف يرسل لمشترك واحد (F17) |
| `Profile` | Edit | ويب فقط (جزئياً في F20) | كلمة المرور والأجهزة على الويب؛ الهاتف يعرض الاسم والصلاحيات فقط كما Flutter |
| `Auth` | Login | لا ينطبق | الهاتف له F02 |
| `Error.jsx` | | لا ينطبق | الهاتف يعرض الأخطاء الموحّدة |

أجزاء من مجموعات تظهر على الهاتف لكنها تبقى ويب فقط:

| الجزء | السبب |
|---|---|
| `Subscriptions/BulkChanges`، `StatementPrint`، `ArchiveSubscriptionModal`، `PersonalDetailsModal` | تعديل جماعي وطباعة وأرشفة؛ الإنشاء والتعديل الفردي في 5ج (M17، M18) |
| تصحيح/حذف/استرداد/حذف نهائي لحركة (`SubscriptionTransactionController@update/destroy/forceDestroy/apply/amend`) | عمليات مالية عكسية حساسة. **قرار للمالك**؛ التوصية: تبقى ويب في 5ب |
| تعديل الحوالة الموزّعة (`split-payments.edit/update`) | نفس السبب |
| تصحيح القراءات والتسعير وخط الأساس (`meter-readings.update`، `adjust-last`، `pricing`، `reading-baseline`) | تصحيحات محاسبية |
| إدارة دورات القراءة (`reading-cycles.store/update/copy-previous`، الأوراق `paper-sheets`) | تخطيط إداري وطباعة |
| إدارة قوائم القطع (إنشاء، إضافة/إزالة/إعادة جدولة بنود، المرشحون) | تخطيط إداري؛ الهاتف للإنذار والتنفيذ فقط (M16) |
| تصدير CSV للتقارير والسجل والصناديق، تقرير الصندوق المطبوع | ملفات |
| `Payments/Index` (صفحة التحصيل على الويب) و`payments.search` | يقابلها F09–F14 |

---

## 5. ما يرسله `GET /me` في `screens[]`

كل عنصر: `{ key, phase, group, title, icon, offline }`. القواعد:

1. الخادم يضيف الشاشة إذا: ميزة الخطة مفعّلة **و** شرط الصلاحية في الجدول أعلاه صحيح **و** الحساب ليس "مدقق فقط" (إلا لشاشات المدقق M09–M11 في 5ب، انظر `GAPS.md` G9).
2. التطبيق لا يعرض شاشة غير موجودة في `screens[]`، ولا يُخفي شاشة موجودة إلا لسبب محلي (مثل "الإرسال" دون قراءات).
3. الخادم يبقى الحكم النهائي: كل مسار يعيد فحص الـ Policy نفسها؛ إخفاء الشاشة تجميلي فقط.
4. القائمة تُحدَّث مع كل `GET /me` (عند الفتح، العودة للتطبيق، كل دورة مزامنة)، فتظهر/تختفي الشاشة فور تغيير الصلاحية أو الخطة.

## 6. ما يحتاج قرار المالك (من هذه الوثيقة)

| # | القرار | التوصية |
|---|---|---|
| S1 | قوائم القطع (M16) في 5ب أم لاحقاً | 5ب، للإنذار والتنفيذ فقط، لأن التنفيذ عمل ميداني بطبيعته |
| S2 | تصحيح/حذف الحركات من الهاتف | يبقى ويب؛ يُعاد النظر بعد 5ب |
| S3 | صفحة تنزيل التطبيق `Settings/MobileApp` | تُستبدل بروابط المتجر + رمز الشركة بعد إيقاف Flutter |
| S4 | مفاتيح ميزات الخطة أعلاه | اعتمادها كبذرة في `plan_features` (قابلة للتعديل من لوحة المالك) |
