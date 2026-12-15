# ما يعيق API نظيفاً في الخادم الحالي

> حُذف تطبيق Flutter (`mobile/`) من المستودع بعد اكتمال تطبيق React Native (`apps/mobile`). مراجع ملفاته في هذه الوثيقة (`mobile/lib/…`، `….dart`) تشير إلى آخر نسخة منه في تاريخ git (الإيداع `c2099a0` على `main`)، وتبقى هنا سجلًا لما بُني بديله. `/api/mobile/v1` يبقى للنسخ المثبّتة منه حتى قرار إيقافها.

الحالة: تقرير فقط. **لم يُصلَح شيء** في هذه المهمة. كل بند عليه مسار ملف ورقم سطر عند الإمكان، وكل ما هو غير مؤكد مكتوب صراحة.

الأولوية: **حرج** = يعيق v2 أو خطر أمني فعلي؛ **عالٍ** = يجب قبل 5ب؛ **متوسط/منخفض** = يُجدول.

---

## أ. فجوات تصميمية تعيق v2

### G1 — قائمة الصفحات ليست على الخادم (حرج)
- تصميم النظام (القسم 11) يفترض أن `app/Support/Navigation` يبني القائمة. فعلياً فيه ملف واحد: `app/Support/Navigation/DashboardReturn.php` (مساعد إعادة توجيه بعد الحفظ).
- القائمة تُبنى في المتصفح: `resources/js/lib/navigation.js` (كل رابط يسمّي علماً في `can`، والدالة `allowedLinks()`، وقاعدة خاصة لحساب "مدقق فقط" تسمح بأربعة روابط فقط).
- الأعلام تُحسب في `app/Http/Middleware/HandleInertiaRequests.php` (الأسطر 98–133 تقريباً) من Policies ومساعدين (`BranchClosingAccess::view`، `FinancialReportAccess::view`، Gate `manage-brand`).
- تطبيق Flutter له قائمة ثالثة مستقلة من أعلام `can_*` في `app/Http/Resources/Mobile/SessionUserResource.php` ومنطق مشتق داخل التطبيق (`mobile/lib/shell/field_shell.dart:76-110`).
- **المطلوب:** `App\Support\Navigation\ScreenCatalog` واحد (مفتاح، Policy/Gate، ميزة الخطة، مرحلة)، يقرأ منه `HandleInertiaRequests` و`GET /api/v2/me`. يُغطّى باختبار يقارن الشاشات المسموحة بالمسارات المسموحة لكل دور تجريبي.

### G2 — ثلاث آليات مختلفة لمنع التكرار (حرج)
| المكان | اسم الحقل | التخزين | الإعادة بمحتوى مختلف |
|---|---|---|---|
| دفعات/تحميل/حوالات الهاتف | `mobile_operation_id` | `subscription_transactions.mobile_operation_id` (فريد) | **تُرجع العملية الأصلية دون مقارنة** (`MobileCollectionController.php:161-162`، `StoreMobileAdjustmentRequest` يقارن المالك والمشترك والنوع فقط) |
| قراءات الهاتف | `mobile_operation_id` / `operation_id` | `meter_readings.mobile_operation_id`، `reading_submissions.operation_id` | تُرجع الأصل |
| رسائل الهاتف | `mobile_operation_id` | `message_batches.operation_id` | 409 إن تغيّر النص |
| دفعات/تحميل الويب | `payment_token` / `operation_token` | جدول `web_payment_operations` مع بصمة (`app/Support/Ledger/WebPaymentOperation.php:163-201`) | 422 "استُخدم هذا الطلب ببيانات مختلفة" |
| إنذارات القطع، المستندات | `operation_id` | `message_batches.operation_id`، `company_documents.operation_id` | تختلف |
| **تأكيد القطع، اعتماد القراءات، مراجعة القراءات، التوزيع، إجراءات الصناديق، التدقيق** | **لا شيء** | — | تكرار التنفيذ ممكن عند إعادة الإرسال |

- **المطلوب:** خدمة واحدة (`OperationLedger`) تحفظ `(operation_id, user_id, kind, fingerprint, result_ref)` وتُطبَّق كوسيط على كل كتابة v2، مع ربط الأعمدة القائمة دون ترحيل بيانات. نتيجة: 201/200 + `Idempotent-Replayed` للإعادة المطابقة، 409 للمختلفة، 403 لمستخدم آخر.
- إضافة `operation_id` إلى `ConfirmDisconnectionItemsRequest` (`app/Http/Requests/ConfirmDisconnectionItemsRequest.php:26-33`) وطلبات الاعتماد والمراجعة والصناديق.

### G3 — فرع العمل مربوط بالجلسة (عالٍ)
- `User::workBranchId()` = `BranchDomainContext::id() ?? BranchViewContext::id() ?? branch_id` (`app/Models/User.php:143`). `BranchViewContext` يقرأ مفتاح الجلسة `branch_view.{userId}` (`app/Support/Branches/BranchViewContext.php`)، و`ResolveBranchView` يكتبه من معاملات GET.
- الـ API بلا جلسة، فالمدير العام لا يستطيع اختيار فرع عمل اليوم من الهاتف.
- **المطلوب:** عمود `mobile_access_tokens.view_branch_id`، و`BranchViewContext` يقرأ من التوكن في طلبات الـ API. ومعه `PUT /me/work-branch`.

### G4 — منطق داخل المتحكمات يجب استخراجه قبل أن يُستدعى من الـ API
| المتحكم (السطر) | المنطق | الوجهة المقترحة |
|---|---|---|
| `ReportController.php:44-180` | مقارنة الفترتين بالقروش، `BranchReport` لكل فرع، بناء أعمدة الطباعة بعناوين عربية ثابتة | `App\Support\Reports\FinancialReportPage` |
| `BranchPerformanceController@index` | الترتيب والفرز ومجاميع `Money::sum` | `BranchPerformancePage` (موجود، يُكمَّل) |
| `BranchPerformanceController@show` | `groupBy` الحالات، مجموع الشهر، آخر التسجيلات | نفسه |
| `CashBoxReportController.php:46-66` | المجاميع والفروق بالقروش | `App\Support\Closing\CashBoxReport` |
| `DisconnectionListController.php:160-199` | `candidateQuery()` باستعلام SQL خام للرصيد (دالة عامة ساكنة على المتحكم) | `DisconnectionListPage` |
| `MeterBoxController.php:47-53` | ملخص `selectRaw` | `MeterBoxPage` |
| `TariffController` (~150) | `averageWeeklyConsumption()` ربط ومتوسط خام | `App\Support\Tariffs\…` |
| `SubscriptionReadingBaselineController` (`adjust()` خاص) | منطق خط الأساس | `App\Support\Readings\…` |
| `PermissionController.php:101-158` | مزامنة الصلاحيات والتفويض وسحب المنح وإشعارات المدير | `PermissionPage` (ويب فقط، لكنه منطق حساس) |
| `ReadingPrintController@data`، `PaperSheetController@show` | تصفية وترقيم في الذاكرة، استعلام المشتركين | (ويب فقط) |
| `DashboardController@index` | تصفية الفرع/المحافظة وبناء النطاق وتسمياته | `BranchScope` (موجود، يُكمَّل) |
| `ReceivableController.php:42-53` | مرقِّم يُبنى يدوياً فوق مجموعة في الذاكرة | `ReceivablesPage` |
| `SubscriptionController@index` | استعلام التحميل المسبق و`withSum` الكبير | `SubscriptionPage` (موجود) |
| `MeterReadingPage::index` | يقرر بين ثلاث صفحات Inertia ويبني الصفوف والعرض معاً | فصل بناء الصفوف عن اختيار الصفحة |
| `SplitPaymentController@show:110-152` | قواعد ظهور أجزاء الحوالة لكل نوع مستخدم | Policy + Resource (وانظر S1) |
| `BranchClosingController@action:25-62` | توزيع الصلاحية حسب الإجراء (`match`) | Policy (انظر G6) |

### G5 — استجابات Inertia فقط (عالٍ)
- `StatementBuilder::subscriptionStatement` يرجع نصوصاً منسّقة (`LedgerAmounts::formatAmount`)، تسميات مترجمة، روابط ويب (`receiptUrl` من `route()`)، و`actionEffects` الخاص بأزرار الويب. يحتاج `StatementResource` يفصل البيانات عن العرض (`openapi.yaml` → `Statement`).
- `DashboardController` يعتمد على `Inertia::defer` و`Inertia::optional` وإغلاقات (closures) داخل props؛ الـ API يحتاج مسارات منفصلة (`/dashboard/debts`، `/dashboard/latest-payments`).
- **كل كتابات الويب ترجع إعادة توجيه** (`back()->with('status', …)` أو `DashboardReturn::redirectAfterSave`)، مثل `BranchClosingController@action:61`. الـ API يحتاج نسخة JSON (يكفي متحكم v2 رفيع يستدعي نفس الخدمة).
- `SubscriptionPaymentController@receipt` يرسم صفحة Inertia (`Subscriptions/PaymentReceipt`) لا بيانات.
- `MobileCashBoxController@index` يرسل نماذج Eloquent كما هي (`CashBoxResource` يشمل `open_key`، `decisions`، `collector_counts`، `head_counts`...)؛ أنواع `stage` و`totals` و`kind` غير محددة في الكود (يُرجع إلى `tests/Feature/mobile-response-shapes.json`).

### G6 — تفويض خارج الـ Policies أو بعد الـ Form Request (عالٍ)
| المكان | الوضع |
|---|---|
| `BranchClosingActionRequest::authorize()` | `is_active` فقط؛ الصلاحية الفعلية `match` داخل `BranchClosingController@action:31-37` |
| `ViewDashboardRequest::authorize()` | `true`؛ كل قسم يُفحص داخل `DashboardOverview` |
| `ListMobileTransactionsRequest`، `SyncMobileCashBoxRequest`، `ReplyToMobileAuditNoteRequest`، `StoreMobileDiagnosticsRequest` | `authorize()` = `true` والفحص في المتحكم أو لا شيء |
| `MobileSubscriptionController@index`، `MobileReadingAssignmentController@index`، `MobileCollectionController@index/show`، `MobileCashBoxController@index` | `abort_unless(hasPermission(...))` داخل المتحكم، بلا Form Request ولا Policy |
| `ApplySubscriptionTransactionActionRequest` | يفحص `view` فقط؛ الصلاحية الحقيقية لاحقاً في `TransactionActions::availableActions` و`SplitPayment::editableParts`. فرع `EditMetadata` (`TransactionActions.php:79-85`) يتخطى `availableActions` ويعتمد على `editableParts` وحده. لم نجد تجاوزاً، لكنه هشّ |
| `BankTransferAuditController@show` | لا فحص في المتحكم ولا Form Request؛ الفحص داخل `BankTransferAuditing::details` |
| `SubscriptionPaymentController@receipt` | تركيبات `abort_unless` داخلية |
| `PaperSheetController@index` | `abort_unless(hasPermission(PrintReadingSheets))` داخلي |
| `ReadingCycleController@prepare` | فحص الفرع داخلي |
| مساعدون بدل Policies | `FinancialReportAccess`، `BranchClosingAccess`، `BankTransferAuditing::allowed` — تعمل، لكن `ScreenCatalog` (G1) يحتاج واجهة موحّدة لها (Gate مسمّى لكل منها) |
| بلا Policy أصلاً | `ExcelTemplatePolicy` بلا `viewAny` و`ExcelTemplateController@index` بلا فحص (S4)؛ `branch-access.index`؛ `settings.mobile-app.*` |

**المطلوب لـ v2:** كل مسار v2 يفوَّض بـ Form Request أو Policy قبل أي عمل، ولا يُكتفى بفحص داخل خدمة.

### G7 — شكل الأخطاء غير موحّد وبعضه إنجليزي (عالٍ)
- لا عارض مخصص للأخطاء في `bootstrap/app.php` غير `shouldRenderJsonWhen` (السطر 50).
- 401 من `AuthenticateMobileToken`: `"Unauthenticated."` إنجليزي ثابت؛ الخروج: `"Logged out."`.
- 403 من Policy أو Form Request: `"This action is unauthorized."` (ليس في `lang/ar.json`).
- 404 من `findOrFail`/الربط: `"No query results for model [App\Models\X] …"` — **يكشف أسماء النماذج الداخلية**.
- 429 من `throttle:`: `"Too Many Attempts."` إنجليزي (الدخول وحده عربي).
- 422 من Laravel يضيف "(and N more errors)" بالإنجليزية (لا مفتاح عربي).
- فشل الدخول: 422 **دون** `errors`.
- لا يوجد `code` ثابت في أي خطأ؛ التطبيق اليوم يستنتج حالة "المرجع مكرر" من وجود الكلمة "مسبق" في النص (`mobile/lib/collection/split_payment_page.dart:197-201`).
- **المطلوب:** عارض واحد لـ `api/v2/*` يرجع `Error` (`openapi.yaml`) برسالة عربية و`code` ثابت، ورمز خاص للمرجع المكرر والمبلغ الزائد (`reference_duplicate`، `overpayment_needs_confirmation`) بدل مطابقة النص.

### G8 — عدم اتساق الاستجابات
- الترقيم: `/collections/subscriptions` بلا `total`؛ `/subscriptions` (v1) 500 في الصفحة (`MobileSubscriptionController.php:36`)؛ رسائل المشترك تعيد متحكم الويب بمرقِّم Laravel الكامل تحت `messages` ومفاتيح camelCase.
- خلط snake_case (موارد الهاتف) وcamelCase (الويب).
- المبالغ: نصوص بخانتين في أغلب الأماكن، ونصوص منسّقة للعرض في `StatementBuilder`.

### G9 — حساب "مدقق فقط" محجوب من الهاتف كلياً
- `AuthenticateMobileToken` و`MobileSessionController@store` يرفضان `isAuditOnly()` بـ403. شاشات 5ب للمدقق (M09–M11) تحتاج رفع هذا الحجب **لمسارات المدقق فقط**، بنفس قاعدة الويب (`EnsureFinancialAuditorAccess` + `navigation.js` تسمح لأربع صفحات). قرار للمالك (انظر القسم د).

### G10 — إعدادات عامة تدخل في قواعد التحقق (تعدد الشركات)
قواعد التحقق والمنطق تقرأ `config()` العام للتثبيت؛ في SaaS يجب أن تُقرأ من إعدادات الشركة (القسم 10 من تصميم النظام):
- `config('powercollect.limits.subscription_fee')` في `StoreSubscriptionChargeRequest::chargeRules()`.
- `config('powercollect.readings.max_weekly_kwh')` (`config/powercollect.php:161`) في التحقق من القراءات.
- `config('app.business_timezone')` (`config/app.php:81`، الافتراضي `Asia/Gaza`) في `bank_received_on` و`DailySeries` والدفعات.
- `config('powercollect.mobile_app_min_build')` و`mobile_app_url` (`config/powercollect.php:180، 195`) — تنتقل للمنصة لا الشركة (`GET /app/version`).
- `MobileBrand` يقرأ ملف هوية واحداً (`App\Support\Branding\Brand`).
- `users.max_devices` (افتراضي 1) لكل مستخدم؛ لا سقف على مستوى الخطة.

### G11 — مسارات بلا نظير على الويب، ومسارات v1 لا يستدعيها أحد
- **خاصة بالهاتف (تبقى):** `reading-assignments` + `sync` بتوقيع `FieldReadingAuthorization`، `diagnostics`، `brand`، `messages/subscriptions`، `cash-boxes/sync`.
- **جديدة في v2 بلا نظير:** `tenants/resolve`، `app/version`، `me/work-branch` (نظيرها جلسة الويب)، `screens[]` في `/me`، `notifications` (نظيرها props مشتركة).
- **في v1 ولا يستدعيها Flutter** (من فحص `mobile/lib`): `GET /subscriptions`، `GET /collections/reference-status`، `POST /cash-boxes/sync`، `POST /cash-boxes/{action}/{record}`، `POST /audit-notes/{note}/reply`.
- **Flutter لا يستدعي `/api/mobile/v1` أبداً**؛ يستدعي `/api/mobile/*` غير المرقّم (`mobile/lib/core/api_client.dart`). تعليق `routes/api.php` يقول إن غير المرقّم يبقى "حتى يتجاوز MOBILE_APP_MIN_BUILD أول بناء يستدعي v1" — لا يوجد بناء كهذا، فلا يُحذف غير المرقّم قبل إيقاف Flutter.

### G12 — مسار القراءة غير المُسندة
`POST /readings` (v1) ما زال مدعوماً، لكن الجدول في Flutter إسنادي فقط (`assignment_roster_version = 1`)، فقد لا يصل إليه أي مستخدم. **غير مؤكد.** يُقاس استخدامه قبل حذفه من v2.

### G13 — GET بآثار جانبية
- `MobileReadingAssignmentController@index` يجهّز الدورة ويسجّل التنزيل — **مقصود** ويعتمد عليه منع نقل الطبلونات المنزّلة؛ يُوثَّق في v2 ولا يُغيَّر.
- `ReadingCycleController@index:42` يستدعي `$distribution->prepare()` (ينشئ دورة) على GET.
- `CashBoxController@cashBoxes` و`@showCashBox` يستدعيان `BranchClosingWorkflow::refresh` على GET.
- انظر S3 للأثر الأمني.

---

## ب. مخاوف أمنية (تقرير فقط، لا إصلاح)

### S1 — تسرّب بيانات الحوالة الموزّعة بين الفروع (حرج)
- `SplitPaymentPolicy::view` (`app/Policies/SplitPaymentPolicy.php:23-33`) يسمح لأي من `ViewCollections`، `RecordCollections`، `ViewSubscriptions`، `ViewOwnClosings`، `ViewAllClosings`، `AuditClosings` **دون شرط الفرع**.
- `GET /split-payments/{splitPayment}` (`routes/web.php:115`، `SplitPaymentController@show:110-152`) يُخفي الأجزاء خارج الفرع، لكنه يُرجع دائماً بيانات الحوالة كلها: `total`، `standingTotal`، `bankName`، `senderName`، `referenceNumber`، `recordedByName`، التاريخ والوقت، `partsCount`، `hiddenPartsCount`، `hiddenPartsAmount`.
- النتيجة: موظف في فرع أ بصلاحية `ViewSubscriptions` يستطيع تعداد المعرّفات وقراءة اسم المرسل والرقم المرجعي والمبلغ لحوالات فرع ب. الاستثناء الوحيد: المدقق يتلقى 404 إن لم يرَ أي جزء (السطر 121).
- لا نطاق عام على الموقع المركزي (نطاقات `BranchDomainScope` تعمل فقط على نطاق فرع).

### S2 — حد محاولات الدخول لكل (اسم مستخدم + IP) فقط (عالٍ)
- `MobileSessionController@store:22` يستخدم المفتاح `lower(username)|ip` بخمس محاولات. لا حد على IP وحده، فرشّ كلمة مرور شائعة على أسماء مستخدمين كثيرة من عنوان واحد غير محدود. دخول الويب بنفس النمط: `app/Http/Requests/Auth/LoginRequest.php:121-124` (المفتاح نفسه، 5 محاولات في السطر 102).
- v2 يضيف حداً ثانياً لكل IP (`v2-login` في `openapi.yaml`).

### S3 — تغيير الحالة على GET (متوسط)
- `ReadingCycleController@index` و`CashBoxController@cashBoxes/@showCashBox` (G13). تُستدعى بالجلب المسبق (prefetch) أو بطلب GET من موقع آخر دون حماية CSRF. الأثر الحالي محدود (إنشاء دورة متوقعة، تحديث حالة الصناديق) لكنه نمط خطر.

### S4 — مسارات بلا تفويض (متوسط)
- `ExcelTemplateController@index` (`app/Http/Controllers/ExcelTemplateController.php:20`): أي مستخدم مسجّل يقرأ كل قوالب Excel ومن عدّلها.
- `BranchAccessController@index`: مُصفّى بـ `canEnterBranch`، خطره منخفض.
- `MobileAppDownloadController@index/download`: مقصود (الرابط ظاهر للجميع).

### S5 — التصدير غير متسق (متوسط)
- CSV السجل المالي (`LedgerController.php:58`) وCSV الصندوق (`CashBoxController.php:116`) يكفيهما صلاحية العرض، بينما CSV التقارير يتطلب `ExportFinancialReports` (`FinancialReportFiltersRequest`).
- لا تحديد معدّل على `reports.export`، `reports.lines`، تصدير السجل.
- حقن CSV: الصفوف تمر بـ `CsvCells::safe`، لكن سطر العنوان في `ReportController.php:192` يكتب اسم الفرع دون تعقيم، وفحص البادئة `/^[=+@\-\t\r]/` لا يغطي المسافة البادئة. منخفض (أسماء الفروع بيد المدير العام).

### S6 — مسارات حساسة دون تحديد معدّل (متوسط)
- `PUT password` (`routes/auth.php:15`): تخمين `current_password` من جلسة مسروقة.
- `messages.retry` و`messages.unconfirmed` (يعيد إرسال SMS): تكلفة رسائل.
- كتابات الدفع والتحميل على الويب دون حد (محمية من التكرار بالمعرّفات، لا من الإغراق).

### S7 — كشف حقول داخلية في استجابات الهاتف (منخفض)
- `CashBoxResource` يرسل نموذج الصندوق كاملاً بما فيه `open_key` و`decisions` وعدّ المسؤول (`head_counts`) للمحصّل. لم نتحقق إن كان `head_counts` يكشف للمحصّل ما لا يُفترض أن يراه قبل الإغلاق. **غير مؤكد** ويستحق مراجعة مع صاحب منطق الصناديق.

### S8 — حد الأجهزة يفضّل الأحدث نشاطاً (منخفض)
- `UserDeviceAccess::allowed` يقبل أحدث `max_devices` جهازاً حسب `last_used_at`. توكن مسروق يُستخدم بنشاط يُخرج الجهاز الحقيقي بدل العكس. التوكنات لا تتجدد (rotation) ولا يُربط التوكن بمعرّف جهاز. v2 يضيف `device_id` على التوكن (يسمح لاحقاً بقاعدة "جهاز معروف").

### S9 — سباق في تسجيل قراءة واحدة (منخفض)
- `MobileReadingController@store` لا يلتقط `UniqueConstraintViolationException` على `meter_readings.mobile_operation_id` (بخلاف الدفعات ومزامنة القراءات)، فطلبان متزامنان بنفس المعرّف قد يُرجع أحدهما 500. **غير مؤكد** دون اختبار.

### S10 — تغيير كلمة المرور الذاتي معطّل لغير المدير العام (وظيفي)
- `UserPolicy::updatePassword` (`app/Policies/UserPolicy.php:68-76`) يرجع `false` عندما يستهدف غير المدير العام نفسه (`! $user->is($model)`)، و`PasswordController@update` يفوّض على حساب المستخدم نفسه. فلا يستطيع أي موظف تغيير كلمة مروره. غير واضح إن كان مقصوداً.

### S11 — استيراد الهوية يقبل CSS حراً (منخفض)
- `BrandSettingController@import` / `Brand::import` يقبل `customCss` و`tokens`. للمدير العام فقط ومحكوم بـ `brand_editor_enabled`، لكن في SaaS سيصبح محرر الهوية لمدير **كل شركة** (القسم 9): ملف مصنوع قد يحقن CSS في كل صفحات الشركة. لم نتحقق من التعقيم في `Brand::import`.

### S12 — `{readingCycle}` بلا قيد رقمي في مسارات الهاتف (منخفض)
- `routes/api.php`: `reading-distribution/{readingCycle}/assign|approve` بلا `whereNumber` (بخلاف بقية المعاملات). أثره: 404 بدل رفض مبكر فقط.

### S13 — مسائل تخص Flutter (تُذكر لئلا تُنسخ)
- الخروج يفقد الهوية المحفوظة (`mobile/lib/main.dart:695-698`).
- `requireLogin` يُبقي التوكن في الخزنة ويرسله لاحقاً (`main.dart:706-714`).
- حقل "بنك المرسل" في الدفعة الواحدة يعرض بنوك الاستلام (`payment_transfer_section.dart:215`).
- 426 أثناء الدفع يُنسي الطلب المحفوظ (يُعامل كرفض 4xx)؛ آمن مالياً لكنه يفقد ما أدخله المحصّل.

---

## ج. ترتيب العمل المقترح للمرحلة 4 (قبل أي شاشة RN)

1. G7 عارض الأخطاء الموحّد + G2 خدمة `OperationLedger` (أساس كل مسار).
2. G1 `ScreenCatalog` + `PlanFeatures` (يحتاج المرحلة 2 لميزات الخطة؛ إلى حينها كل الميزات مفعّلة).
3. G3 فرع العمل على التوكن + أعمدة الجهاز على `mobile_access_tokens`.
4. مسارات 5أ في v2 (متحكمات رفيعة فوق نفس الخدمات) + اختبار العقد مع `openapi.yaml`.
5. S1 وS2 قبل فتح الهاتف لأي شركة ثانية.
6. G4/G5/G6 لمسارات 5ب، كلٌّ قبل شاشته.

## د. قرارات تحتاج المالك (من هذه الوثيقة)

| # | القرار | التوصية |
|---|---|---|
| Q1 | إصلاح S1 (تسرّب الحوالة) الآن في جلسة منفصلة، قبل SaaS | نعم، أولوية حرجة ولا تعتمد على v2 |
| Q2 | المدقق المالي على الهاتف (G9) | نعم في 5ب، لمسارات المدقق فقط |
| Q3 | توحيد منع التكرار (G2) يغيّر سلوك إعادة الدفعة بمحتوى مختلف من "إرجاع الأصل" إلى 409 | نعم في v2 فقط؛ v1 يبقى كما هو |
| Q4 | S10 (كلمة المرور الذاتية) مقصود أم خطأ؟ | يحتاج رأي المالك |
