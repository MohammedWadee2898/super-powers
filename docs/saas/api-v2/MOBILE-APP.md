# تطبيق الهاتف الجديد: React Native (Expo)

> حُذف تطبيق Flutter (`mobile/`) من المستودع بعد اكتمال تطبيق React Native (`apps/mobile`). مراجع ملفاته في هذه الوثيقة (`mobile/lib/…`، `….dart`) تشير إلى آخر نسخة منه في تاريخ git (الإيداع `c2099a0` على `main`)، وتبقى هنا سجلًا لما بُني بديله. `/api/mobile/v1` يبقى للنسخ المثبّتة منه حتى قرار إيقافها.

الحالة: تصميم للمراجعة. يكمّل `SCREENS.md` و`openapi.yaml` في هذا المجلد، والقسم 13 من `docs/saas/SYSTEM-DESIGN.md`.

**القاعدة الحاكمة:** لا يُفقد أي سلوك يعتمد عليه المحصّلون والقرّاء اليوم. كل سلوك في Flutter له بديل مسمّى في القسم 6 أو قرار صريح بإسقاطه مع السبب.

---

## 1. ما الذي نستبدله (تطبيق Flutter اليوم)

| الجانب | الحالي (من `mobile/`) |
|---|---|
| المنصة | أندرويد فقط (لا يوجد `mobile/ios`)، `applicationId com.abuzayed.powercollect`، minSdk 24 |
| الإصدار | `1.0.8+9` (`mobile/pubspec.yaml`)، و`X-App-Build: 9` ثابت في `lib/core/api_client.dart:19` |
| التوزيع | APK يدوي: صفحة `/settings/mobile-app` ← إصدار GitHub (`resources/mobile/release.json`، `MobileAppDownloadController`) |
| الخادم | عنوان واحد مثبّت عند البناء `--dart-define=API_BASE_URL`؛ يستدعي `/api/mobile/*` **غير المرقّم** (لا `/v1`) |
| المكتبات | لا شيء خارجي غير `google_mlkit_text_recognition 0.17.1`. التخزين والتشفير والكاميرا عبر قنوات Kotlin خاصة: `powercollect.session`، `powercollect.storage`، `powercollect.receipts` |
| التخزين | ملف واحد `field_state.json` مختوم AES-256-GCM بمفتاح AndroidKeyStore (`powercollect.state.v1`)؛ التوكن في SharedPreferences مختوماً بمفتاح آخر (`powercollect.session.v1`) |
| الاختبارات | 37 ملف `flutter_test` تحت `mobile/test/`، ووظيفة `mobile` في `.github/workflows/tests.yml` (analyze + test + build apk debug) |

---

## 2. القرار التقني

| الطبقة | الاختيار | الإصدار الذي تحققنا منه (npm، 2026-12-14) | السبب |
|---|---|---|---|
| المنصة | **Expo SDK 58** + Development Build (لا Expo Go) | `expo 58.1.3`؛ SDK 58 يحزم React Native 0.88.2 وReact 19.3.0 | قراءة الإيصالات وحدة أصلية؛ تحديثات OTA؛ بناء أندرويد وiOS من مشروع واحد |
| اللغة | TypeScript صارم (`strict: true`) | | الأنواع تُولَّد من `openapi.yaml` |
| التنقل | **expo-router** (ملفات = مسارات) | `expo-router 58.1.0` | روابط عميقة للإشعارات (`screen` في الإشعار) وتبويبات + مكدسات |
| بيانات الخادم | **TanStack Query v5** | `@tanstack/react-query 5.108.7` | كاش، إعادة جلب عند العودة/الاتصال، إلغاء الطلبات القديمة (يحل محل "تجاهل الردود المتأخرة" اليدوي في Flutter) |
| عميل HTTP والأنواع | `openapi-typescript` + `openapi-fetch` يُولَّدان من `docs/saas/api-v2/openapi.yaml` | | العقد مصدر واحد؛ تغيّر الـ API يكسر البناء لا التطبيق |
| التخزين المحلي | **expo-sqlite** (جداول صريحة + ترحيلات) | `expo-sqlite 58.0.19` | معاملات ذرية بدل ملف JSON واحد؛ طابور قابل للاستعلام |
| الأسرار | **expo-secure-store** (Keystore/Keychain) | `expo-secure-store 58.0.4` | التوكن ومفتاح تشفير القاعدة |
| حالة الواجهة | **Zustand** (صغيرة: الجلسة، الشركة، الساعة الموثوقة، الاتصال) | `zustand 5.1.0` | |
| التحديثات | **expo-updates** (OTA) | `expo-updates 58.0.23` | يحل محل تنزيل APK من GitHub |
| الواجهة | **HeroUI Native** (انظر 2.1) | `heroui-native 1.1.2` | |

لم تُضف أي تبعية إلى المستودع في هذه المهمة؛ إضافتها في المرحلة 5أ تحتاج موافقة المالك (`CLAUDE.md`: "Do not change the application's dependencies without approval").

### 2.1 هل HeroUI Native ناضج كفاية؟ — **نعم، مع تحفظات**

تحققنا من بيانات الحزمة (لا من الذاكرة): `npm view heroui-native` وأرشيف 1.1.2 وملف CHANGELOG في مستودعها، وبحث GitHub عن مشاكل RTL.

| الدليل | القيمة |
|---|---|
| أول إصدار مستقر | `1.0.0` في 2026-03-21 (بعد alpha منذ 2025-07، beta، rc) |
| آخر إصدار | `1.1.2` في 2026-12-07؛ 13 إصداراً مستقراً في ~9 أشهر |
| الترخيص | Apache-2.0 |
| المتطلبات | react ≥19، react-native ≥0.81، reanimated ^4.1.1، worklets ≥0.5.1، gesture-handler ^2.28 أو ^3، safe-area-context ^5.6، react-native-svg ^15.12.1، tailwind-variants، tailwind-merge |
| محرك التنسيق | **Uniwind + Tailwind v4** (ليس NativeWind) |
| التوافق مع Expo | تطبيقه التجريبي على `expo ~58.0.14` بنفس إصدارات SDK 58 (RN 0.88، reanimated 4.7.1، worklets 0.13.0) |
| المكوّنات | Button، Card، Chip، Dialog، BottomSheet، Popover، Menu، Select، Switch، Tabs، TextField، Input، InputOTP، SearchField، Checkbox، Radio، Slider، Skeleton، Spinner، Toast، Accordion، Alert، Avatar، ListGroup، TagGroup... |
| غير موجود | منتقي تاريخ/تقويم، جدول بيانات، Drawer، شريط تقدم |
| RTL | مدعوم رسمياً منذ `1.0.8` (2026-07-31): `isRTL` في المزوّد، `useIsRTL`، `LayoutDirectionScope`، وتطبيق تجريبي بالعربية. مشكلتا RTL فقط سُجّلتا وأُغلقتا (#334 مؤشر Tabs، #542 Switch) |
| المشاكل المفتوحة | 1 فقط (#573، عرض Toast على الأجهزة اللوحية) |
| ما لم نتحقق منه | عدد التنزيلات والنجوم (حُجب `api.npmjs.org` و`api.github.com/repos` في بيئة الفحص) |

**التحفظات:**
1. Uniwind مشروع أصغر وأحدث من NativeWind؛ الثيم يعتمد عليه.
2. نحتاج منتقي تاريخ (تاريخ وصول الحوالة، الأسبوع) وقوائم طويلة: تاريخ عبر `@react-native-community/datetimepicker`، والقوائم عبر `FlashList`، ملفوفة بمكوّنات الطقم.
3. RTL حديث: كل شاشة تُختبر بالعربية على أندرويد (وiOS عند إضافته) قبل الإصدار.
4. تُثبَّت reanimated/worklets على إصدارات SDK 58 (4.7.1 / 0.13.0) لا آخر npm.

**البديل (Fallback):** نفس الحزمة (Expo SDK 58 + Uniwind) مع طقم مكوّنات خاص فوق مكوّنات React Native الأساسية، أو React Native Reusables / gluestack-ui. **في كل الحالات** لا تستورد الشاشات HeroUI مباشرة بل من طقم التطبيق `src/ui` (مثل `@/Components/UI` على الويب: `PrimaryKey`، `PayKey`، `Figure`، `StatusPill`...)، فاستبدال المكتبة يمسّ الطقم فقط. (لم نتحقق من إصدارات البدائل أو جودة RTL فيها.)

---

## 3. بنية المشروع

مقترح مكان المشروع: `apps/mobile/` في نفس المستودع (يبقى `mobile/` لـ Flutter حتى الإيقاف ثم يُحذف). **قرار للمالك** (D6).

```
apps/mobile/
  app/                         ← expo-router
    (onboarding)/company.tsx   ← F01 رمز الشركة
    (onboarding)/login.tsx     ← F02
    update-required.tsx        ← F03
    (app)/_layout.tsx          ← التبويبات من screens[]
    (app)/home.tsx
    (app)/readings/…           ← F05–F08، M05–M06
    (app)/collections/…        ← F09–F15، M02–M04، M15
    (app)/messages/…           ← F16–F18
    (app)/cash-boxes/…         ← F19، M07–M09
    (app)/manage/…             ← M01، M10–M14، M16
    (app)/account.tsx          ← F20
  src/
    api/          schema.d.ts (مولّد)، client.ts (رؤوس، 401/426، الساعة الموثوقة)
    tenant/       resolve، تخزين الشركة الحالية، الهوية
    auth/         الجلسة، التوكن، معرّف الجهاز
    screens/      catalog.ts: ربط مفتاح الشاشة ← المسار والأيقونة
    db/           schema.ts، migrations/، repositories (queue، roster، drafts، pending_money)
    sync/         readingUploader.ts، syncLoop.ts، moneySubmitter.ts
    clock/        trustedClock.ts
    receipts/     واجهة الوحدة الأصلية + parsing.ts (منقول من receipt_scan.dart)
    ui/           طقم المكوّنات (فوق HeroUI Native) + الثيم من /brand
    i18n/         النصوص العربية
  modules/
    receipt-scanner/   وحدة Expo أصلية (Kotlin + Swift) — القسم 8
    flutter-migrator/  وحدة أندرويد لمرة واحدة — القسم 10.3
```

---

## 4. الشركة، الهوية، الدخول

### 4.1 رمز الشركة (جديد)
1. أول تشغيل: شاشة "رمز الشركة" ← `GET https://{platform}/api/v2/tenants/resolve?code=…` ← `api_base_url`.
2. يُحفظ `{code, name, api_base_url}` في SQLite. كل الطلبات بعدها إلى `api_base_url` (المضيف يحدد الشركة؛ لا رأس `X-Tenant`).
3. "تغيير الشركة" من شاشة الدخول فقط، ومحجوب ما دام في الطابور قراءات أو دفعات غير مؤكدة (نفس قاعدة تبديل الحساب في Flutter).
4. نسخة MA الأولى يمكن أن تُبنى برمز MA مملوء مسبقاً (متغير بناء) لتسهيل الانتقال.

### 4.2 الهوية وقت التشغيل
- `GET /brand` قبل الدخول وعند كل عودة للتطبيق، مع `If-None-Match: <fingerprint>` (304 = لا تغيير).
- يُحفظ JSON الهوية في SQLite، والشعاران `main` و`light` كملفات (`expo-file-system`) بحد 3MB، من **نفس مضيف** `api_base_url` فقط ودون رأس المصادقة، وتُتجاهل SVG (نفس قواعد `api_client.dart:56-91` و`app_brand.dart:33-36`).
- الألوان: مفاتيح `colors.light/dark` (24 مفتاحاً) تُحوَّل إلى متغيرات Uniwind للثيم، مع قيمة افتراضية لكل مفتاح؛ الخطوط من المفاتيح السبعة (`zain`، `plex`، `alexandria`، `cairo`، `tajawal`، `kufi`، `messiri`) المحزومة في التطبيق.
- هوية افتراضية محزومة (Super Powers المحايدة) تُعرض قبل اختيار الشركة، وسطر "يعمل على Super Powers" في شاشة الدخول والحساب.
- **لا يُنسخ خطأ Flutter:** عند الخروج يُحذف `brand` لأنه يُقرأ بعد مسح الحالة (`mobile/lib/main.dart:695-698`). في RN تبقى الهوية بعد الخروج.

### 4.3 الدخول والجلسة
- `POST /auth/login` مع `X-Device-Id` (UUID يُولَّد مرة ويُحفظ في SecureStore) و`device_name` (طراز الجهاز). يُرسل التوكن الحالي إن وُجد فيُمدَّد بدل إصدار جديد (سلوك `UserDeviceAccess::issueMobile`).
- التوكن في `expo-secure-store` فقط، لا في SQLite.
- "تذكرني" = 30 يوماً، بدونه 12 ساعة، وبدونه لا دخول تلقائي عند إعادة التشغيل (كما `main.dart:572-591`).
- 401 **للتوكن الحالي فقط** يعيد لشاشة الدخول (رد 401 متأخر لتوكن قديم يُتجاهل، `api_client.dart:269-273`). يُمسح الجدول، **ويبقى** طابور القراءات والدفعات غير المؤكدة.
- `code: device_limit` يعرض رسالة الخادم العربية ("انتهت جلسة هذا الجهاز بعد تسجيل الدخول من جهاز آخر...").
- دخول مستخدم مختلف مرفوض ما دام في الطابور قراءات للمستخدم السابق؛ إن رجع الخادم مستخدماً مختلفاً يُلغى التوكن الجديد بـ `/auth/logout` ويُستعاد السابق (`main.dart:645-665`).
- **لا يُنسخ خطأ Flutter:** `requireLogin` يمسح التوكن من الذاكرة ويبقيه في الخزنة فيُرسل لاحقاً كتوكن قديم. في RN يُحذف من SecureStore عند 401.

---

## 5. الشاشات حسب الصلاحية

- `GET /me` عند الفتح، العودة، كل دورة مزامنة، والسحب للتحديث. يرجع `permissions`، `plan.features`، و`screens[]` (القسم 5 من `SCREENS.md`).
- التبويبات والبطاقات تُبنى من `screens[]` عبر `src/screens/catalog.ts` (مفتاح ← مسار، أيقونة، تبويب). مفتاح لا يعرفه البناء الحالي يُتجاهل (يسمح للخادم بإضافة شاشات مستقبلية دون كسر).
- القواعد المحلية الوحيدة فوق `screens[]`: تبويب "الإرسال" يظهر أيضاً إذا كان في الطابور قراءات (`field_shell.dart:320-330`)؛ لافتات الدفعات غير المؤكدة تظهر دائماً لصاحبها.
- الأزرار داخل الشاشة من حقول القدرة في الاستجابة نفسها (`permissions` في صفحة المشترك، `abilities` في التوزيع وقوائم القطع)، لا من حساب محلي.
- آخر `Me` يُحفظ في SQLite، فتفتح الشاشات الميدانية دون اتصال بآخر صلاحيات معروفة؛ الخادم يرفض أي كتابة لم تعد مسموحة.

---

## 6. العمل دون اتصال: الخريطة الكاملة من Flutter إلى RN

### 6.1 التخزين

| Flutter | RN |
|---|---|
| ملف `field_state.json` واحد، كتابة ذرية (`.tmp` ثم rename)، تسلسل الكتابات (`field_store.dart:131-134، 372-388`) | SQLite بمعاملات؛ كل تغيير في معاملة واحدة؛ فشل المعاملة لا يغيّر الحالة في الذاكرة (نفس ضمان `_mutate`) |
| ختم AES-256-GCM بمفتاح Keystore، وإن فشل الختم يُكتب نصاً صريحاً لأن العمل غير المرسَل أهم (`field_store.dart:62-73`) | القاعدة مشفّرة بـ SQLCipher عبر `expo-sqlite` (خيار `useSQLCipher`) بمفتاح عشوائي في SecureStore. فشل فتح المفتاح ← نسخ القاعدة جانباً باسم `field.db.unreadable-<ms>` وبدء قاعدة فارغة مع إبلاغ واضح (نفس `:93-100`). **تحقق مطلوب في 5أ:** دعم SQLCipher في `expo-sqlite 58` على الأجهزة المستهدفة |
| `allowBackup=false` | `android.allowBackup: false` في `app.config.ts` |
| التوكن في خزنة منفصلة، والملف يحمل `secure_token: bool` فقط | التوكن في SecureStore فقط |

**جداول SQLite:**

| الجدول | يقابل في Flutter | المحتوى |
|---|---|---|
| `tenant` | — | الرمز، الاسم، `api_base_url`، الهوية |
| `session` | `user`، `remember_session`، `appearance` | آخر `Me`، تذكرني، المظهر |
| `roster` + `roster_meta` | `subscribers`، `week_start`، `week_end`، `reading_date`، `entry_starts_at`، `entry_ends_at`، `can_record_readings_now`، `next_reading`، `roster_updated_at`، `assignment_roster_version` | الإسنادات مسطّحة لكل مشترك مع `assignment_id`، `assignment_version`، `authorization` |
| `reading_queue` | `queued_readings` | `operation_id` (PK)، `user_id`، `subscription_id`، `week_start`، `current_reading`، `notes`، `assignment_id`، `authorization`، `captured_at`، `review` (JSON)، `state` (`ready`/`uncertain`/`error`)، `sync_error`، `created_at` |
| `reading_drafts` | `reading_drafts` + `reading_drafts_week` | `subscription_id`، `week_start`، النص |
| `pending_money` | `pending_collections` | `operation_id` (PK)، `user_id`، `kind` (`payment`/`split`/`charge`/`discount`/`clearing`/`message`)، `subscription_id`، `subscriber` (JSON)، `summary`، `request` (JSON كما سيُرسل حرفياً)، `context`، `saved_at`، `state` (`sending`/`unconfirmed`) |
| `me_cache`، `brand_cache` | `brand` + ملفات الشعارات | |

### 6.2 طابور القراءات (العمل دون اتصال الحقيقي الوحيد)

| السلوك في Flutter (المصدر) | البديل في RN |
|---|---|
| `operation_id` UUIDv4 يُولَّد عند **الحفظ** ويُخزَّن مع القراءة (`field_store.dart:9-16`) | نفس الشيء (`expo-crypto randomUUID`)، العمود PK |
| الحفظ يحذف مسودات هؤلاء المشتركين (`:211-222`) | في نفس المعاملة |
| المسودات تُحفظ بعد 400ms من كل ضغطة وعند الإيقاف المؤقت والإغلاق، ولا تُحفظ إن تغيّر أسبوع الجدول؛ مسودات أسبوع آخر تُتجاهل (`reading_flow.dart:181-191`، `field_store.dart:226-243`) | نفس القواعد |
| نافذة الإدخال: `TrustedClock.now()` بين `entry_starts_at` و`entry_ends_at`، وإلا `can_record_readings_now` (`reading_assignments.dart:85-90`) | نفس الدالة، باختبار منقول |
| المشترك قابل للتعديل إذا النافذة مفتوحة ولا `reading_status` ولا قراءة في الطابور هذا الأسبوع (`reading_flow_data.dart:33-39`) | نفسها |
| تحقق محلي: ≤9 خانات ونقطة واحدة؛ "جاهز" = ≥ السابقة وخانتان عشريتان؛ خطأ إذا أقل من السابقة؛ تحذير إذا الاستهلاك > ضعف المعتاد و≥10 فوقه، أو صفر (`reading_flow_data.dart:63-112`) | نفس القواعد (تُنقل كدوال نقية مع اختباراتها) |
| تحقق عند الرفع: 0…9,999,999,999.99، `^\d+(\.\d{1,2})?$`، ≥ السابقة (`queued_readings.dart:20-35`) | نفسه |
| **لا رفع تلقائي أبداً**: الاتصال والتحديث والعودة لا ترفع شيئاً؛ المستخدم يختار ويؤكد ورقة مراجعة (`queued_readings.dart:118-164، 245`) | نفسه، **ويُكتب له اختبار** "الاتصال لا يرفع" كما `reading_review_test.dart` |
| كل قراءة تُعلَّم `upload_uncertain` **قبل** الإرسال (`field_shell_sync.dart:598-603`) | `state = 'uncertain'` في معاملة قبل الطلب |
| غير المُسندة أولاً واحدة واحدة إلى `POST /readings`، ثم المُسندة دفعات 50 إلى `/reading-assignments/sync` (`api_client.dart:122-200`) | نفسه على v2 (`POST /readings`، `POST /reading-assignments/sync`) |
| 422 على الدفعة كلها ← إعادة إرسالها واحدة واحدة (`:137-141`) | نفسه |
| أخطاء توقف الإرسال: شبكة، ≥500، 401، 403، 426، 429؛ الدفعات التالية لا تُرسل (`:155-159`) | نفسه (بالـ `code` الموحّد) |
| بلا نتيجة ← تُلغى "غير مؤكد" وتبقى قابلة للتعديل | نفسه |
| نجاح (`accepted`→pending، `needs_review`، `approved`) ← تحديث المشترك في الجدول، حذف من الطابور؛ `needs_review` يُعد "محتجز" مع ملاحظة | نفسه |
| شبكة/≥500 ← **تبقى غير مؤكدة**: لا تعديل ولا حذف، والرسالة تطلب إعادة المحاولة لنفس القراءات | نفسه |
| 401/403/426/429 ← تُلغى "غير مؤكد" مع رسالة؛ 401 يطلب الدخول | نفسه؛ 426 يفتح شاشة التحديث الإلزامي (F03) |
| 4xx آخر ← `sync_error` من `errors.*` أو `message` | نفسه |
| تقرير الرفع (مرسل/محتجز/فاشل) كرسالة وإشعار (`ReadingUploadReport`) | نفسه |
| إعادة الإدخال: يحذف القيد ويعيد القيمة مسودة؛ الحفظ التالي **بمعرّف جديد**؛ ممنوع أثناء "غير مؤكد" أو الرفع، أو إن تغيّر الأسبوع أو خرج المشترك من الجدول (`reading_flow_reentry.dart`، `field_store.dart:247-261`) | نفسه |
| قراءة قبلها الخادم لا تُعدَّل (رسالة "تواصل مع المدقق") | نفسه |
| حذف قراءة مرفوضة فقط (خطأ وغير مؤكدة) بعد تأكيد | نفسه |
| الخروج محجوب ما دام في الطابور قراءات؛ انتهاء الجلسة يمسح الجدول ويُبقي الطابور؛ تبديل الحساب ممنوع | نفسه |
| ترقية بنية الجدول (`assignment_roster_version != 1`) تحذف الجدول وتُبقي الطابور | ترحيلات SQLite بنفس القاعدة: الجدول قابل للحذف، الطابور لا يُحذف أبداً في ترحيل |
| الجهاز لا يرسل `device_id` مع القراءات رغم أن الخادم يقبله | RN يرسله (= `X-Device-Id`)، يفيد مراجعة "قراءات تحتاج مراجعة" |

### 6.3 المال غير المؤكد (الدفعات، الحوالات الموزّعة، التحميل/الخصم/المقاصة، الرسائل)

هذه **لا تُنفَّذ دون اتصال** (كما Flutter)؛ لكنها تُحفظ قبل الإرسال لتُعاد بنفس المعرّف.

| السلوك في Flutter | البديل في RN |
|---|---|
| الطلب يُبنى مرة (`submission ??= …`)، يُحفظ في `pending_collections` ثم يُرسل (`payment_form.dart:299-337`، `split_payment_page.dart:154-208`، `adjustment_page.dart`) | `moneySubmitter`: يكتب `pending_money` (الطلب حرفياً مع `operation_id`) في معاملة، ثم يرسل |
| نجاح ← يُحذف | نفسه |
| شبكة/≥500/رد غير مقروء ← يبقى "غير مؤكد"، النموذج يُجمَّد، وخيار "أعد الإرسال بنفس البيانات" أو "تحقق من دفعات اليوم" | نفسه؛ "إعادة الإرسال" ترسل **نفس الطلب ونفس المعرّف** حرفياً |
| 4xx آخر ← يُنسى؛ المحاولة التالية بمعرّف جديد | نفسه؛ مع حالة خاصة: 409 `operation_conflict` تعني أن الطلب تغيّر مع بقاء المعرّف (خلل) فيُعامل كرفض |
| 401/403/404 في التحميل/الخصم/المقاصة تقفل النموذج برسالة صلاحية | نفسه |
| المحفوظ يخص المستخدم الذي أرسله فقط (`field_store.dart:311-315`) ويبقى بعد الخروج (`main.dart:693-701`) | نفسه (عمود `user_id`) |
| لافتات في الرئيسية والتحصيل، وأزرار "استئناف" في صفحة المشترك؛ الدفعة الموزّعة تحفظ سياق المشتركين لإعادة بناء الأجزاء | نفسه |
| "تجاهل" مع تحذير "تحقق من دفعات اليوم أولاً" | نفسه، مع زر يفتح `GET /collections/today` |
| رسالة SMS: المعرّف في الذاكرة فقط (يضيع بإغلاق التطبيق) | **تحسين:** تُحفظ في `pending_money` بنوع `message` مثل الدفعات، فلا تُرسل رسالة مرتين بعد إغلاق التطبيق |
| تأكيد التحصيل `collector_confirmed`، وتأكيد المبلغ الزائد والمرجع المكرر عند طلب الخادم؛ أي تعديل حقل يُلغي التأكيدات (`split_payment_page.dart:113-119`) | نفسه؛ إعادة الإرسال بعد التأكيد **بمعرّف جديد** (لأن الطلب تغيّر) |

### 6.4 البيانات المرجعية والتحديث

| Flutter | RN |
|---|---|
| الجدول يُحدَّث عند البدء والعودة ودخول تبويب القراءات والسحب، أو إذا عمره > 5 دقائق (`field_shell_sync.dart:510-516، 544-567`) | `useQuery(['assignments'])` مع `staleTime: 5min` و`refetchOnAppFocus`، والنتيجة تُكتب إلى `roster` |
| حلقة مزامنة: 30ث × 2^min(فشل,3) حتى 240ث دون اتصال؛ تتوقف في الخلفية؛ العودة تعيد الضبط وتزامن فوراً؛ لا مزامنة أثناء الرفع (`field_shell.dart:125-171`) | `syncLoop` بنفس الجدول الزمني (AppState + NetInfo)؛ لا عمل في الخلفية (كما اليوم) |
| دفعات اليوم في الذاكرة فقط | كاش TanStack Query (يمكن حفظه) |
| غير مخزّن: تفاصيل المشترك، البحث، الصناديق، القراءات الأسبوعية، التوزيع، الرسائل | نفسه في 5أ. **تحسين مقترح (قرار للمالك D4):** حفظ آخر صفحة مشترك فُتحت للعرض فقط دون اتصال |
| صفحة المشترك تُحدَّث كل 30ث أثناء العرض وبعد كل إجراء (`subscriber_page.dart:77-99`) | `refetchInterval: 30s` أثناء التركيز + `invalidateQueries` بعد كل كتابة |
| البحث: تأخير 300ms وتجاهل الردود القديمة | `useDeferredValue` + مفتاح الاستعلام + `AbortController` |

---

## 7. الساعة الموثوقة

| Flutter (`lib/core/trusted_clock.dart`) | RN (`src/clock/trustedClock.ts`) |
|---|---|
| يقرأ رأس `Date` من **كل** استجابة (حتى 4xx/5xx)، الإزاحة = الخادم − الهاتف، دقة ثانية، بلا تعويض زمن الرحلة | نفسه في معترض `client.ts`، **مع** تعويض نصف زمن الرحلة، ومع `server_time` من `/me` و`/reading-assignments` (دقة أعلى من رأس `Date`) |
| في الذاكرة فقط؛ يعود لساعة الهاتف بعد إعادة التشغيل حتى أول رد | **تحسين:** تُحفظ الإزاحة مع `elapsedRealtime` (ساعة الجهاز الرتيبة منذ الإقلاع) فتبقى صالحة دون اتصال بعد إعادة فتح التطبيق؛ تُلغى عند إعادة تشغيل الجهاز |
| `isOff` عند فرق > 5 دقائق، مع تنبيه في شاشة القراءات | نفسه |
| تُستخدم لنافذة الإدخال، `captured_at`، ورسالة الجدول، وحد تاريخ وصول الحوالة | نفسه |
| الخادم يعلّم `untrusted_clock` إن كان `captured_at` متقدماً > 10 دقائق | دون تغيير في الخادم |

---

## 8. قراءة الإيصالات (OCR)

**ما يفعله Flutter اليوم:** ML Kit **Latin** على الجهاز (لا يقرأ العربية)، صورة من كاميرا النظام أو المعرض (حد 8MB، 100–12000px)، كشف حواف تلقائي، قص بالزوايا، تدوير، تحسين تباين، ثم **اختيار يدوي**: كل الأسطر تُعرض، والمستخدم يلمس سطراً فيختار قطعة ويسندها إلى المبلغ أو المرجع أو اسم المرسل أو ينسخها. لا شيء يُرفع للخادم. (`receipt_reader_page.dart`، `receipt_scan.dart`، `ReceiptImageCapture.kt`)

**في RN:**
- **وحدة Expo أصلية خاصة** `modules/receipt-scanner` (Kotlin + Swift) تنقل `ReceiptImageCapture.kt` (pick/rotate/prepare/discard، كشف الحواف، تصحيح المنظور) وتستدعي ML Kit Text Recognition v2 (Latin). السبب: `@react-native-ml-kit/text-recognition` آخر إصدار له `2.0.0` في 2025-09 (15 شهراً دون إصدار)، ونحتاج على أي حال كود القص الأصلي. يمكن استخدامه نموذجاً أولياً فقط.
- تحتاج Development Build (لا تعمل في Expo Go).
- منطق القطع والأرقام ينتقل كدوال TypeScript نقية مع اختباراتها: `normalizeReceiptDigits` (أرقام عربية/فارسية ← لاتينية، حذف علامات الاتجاه)، `receiptAmount` (فواصل الآلاف، الفاصلة العشرية، 0 < x ≤ 1,000,000، خانتان)، `receiptLinePieces` (التعبير `[A-Za-z0-9][A-Za-z0-9.,/\-]*[A-Za-z0-9]|\d`).
- **جديد:** بعد إسناد رقم مرجعي يُستدعى `GET /payments/reference-status` لتنبيه المحصّل فوراً إن كان المرجع مستخدماً (الخادم يرفضه لاحقاً على أي حال).
- الصور المؤقتة تُحذف دائماً في `finally` (كما `payment_page.dart:199-209`).
- **لا يُنسخ خطأ Flutter:** حقل "بنك المرسل" في الدفعة الواحدة يعرض بنوك الاستلام بدل `sender_banks` (`payment_transfer_section.dart:215`). في RN يعرض `payment.sender_banks` من `/me`.

---

## 9. التحديثات: OTA بدل تنزيل APK

| النوع | الآلية | متى |
|---|---|---|
| **OTA** (JS والأصول) | `expo-updates`، قنوات `production` و`staging`؛ `runtimeVersion` بسياسة `fingerprint` فلا يصل تحديث JS إلى بناء أصلي لا يوافقه | إصلاحات وشاشات ونصوص |
| **بناء أصلي** | EAS Build (أو بناء محلي في CI)؛ أندرويد: Google Play (مسار داخلي ← إنتاج)؛ iOS عند الحاجة: TestFlight ← App Store | تغيير وحدة أصلية أو SDK |
| **الإلزام** | `GET /app/version` + 426 `upgrade_required` من أي مسار عند `X-App-Build < min_build` للمنصة | تغيير غير متوافق في الـ API أو إصلاح أمني |

سلوك التطبيق:
1. عند الفتح والعودة: `checkForUpdateAsync` ← تنزيل في الخلفية ← يُطبَّق عند الفتح التالي، **إلا** أثناء الرفع أو وجود دفعة "غير مؤكدة" معروضة (لا إعادة تحميل في منتصف عملية مالية).
2. 426 أو `latest_build > build` مع `min_build > build` ← شاشة "تحديث إلزامي" (F03) برابط المتجر من الاستجابة. القراءات والمسودات المحفوظة تبقى (نفس رسالة الخادم اليوم)، وشاشة "الإرسال" تبقى متاحة للعرض.
3. `X-App-Build` = `versionCode` الأصلي، ويُرسل معه `X-App-Platform`. فحص في CI يمنع اختلاف الرقم بين `app.config.ts` والثابت في الكود (مثل `test/core/api_session_security_test.dart:122-131`).

**قرار للمالك (D2):** خدمة EAS (سحابية مدفوعة حسب الاستخدام، أسهل) أم خادم تحديثات ذاتي يطبّق بروتوكول expo-updates (لا تكلفة اشتراك، صيانة أكثر). التوصية: EAS للبداية.

---

## 10. الانتقال من Flutter

### 10.1 قائمة التطابق (تُعلَّم قبل الإيقاف)

| صفحة Flutter | شاشة RN | معيار القبول (اختبار) |
|---|---|---|
| `auth/login_page.dart` | F01 + F02 | تذكرني/دونه؛ تمديد التوكن؛ رفض تبديل الحساب مع طابور؛ هوية الشركة قبل الدخول |
| `shell/field_shell_home.dart` | F04 | حلقة القراءات، مجموع اليوم، شريط "بانتظار الإرسال" (أحمر عند الرفض)، المسودات، لافتات المال غير المؤكد، تنبيه الجدول |
| `readings/reading_flow*.dart` | F05 | فلاتر المنطقة/الحالة، لوحة الأرقام، المقارنة بالسابق والمعتاد، معاينة الجولة القادمة، تنبيه الساعة، المسودات |
| `readings/queued_readings.dart` | F06 | كل صفوف الجدول 6.2، خصوصاً: لا رفع تلقائي، "غير مؤكد" بنفس المعرّف، دفعات 50، 422 ← واحدة واحدة، 429 يُبقي القراءات |
| `readings/reading_flow_reentry.dart` | F05 | شروط إعادة الإدخال ومعرّف جديد |
| `readings/weekly_readings_page.dart` | F07 | اختيار الأسبوع، الحالة، البحث، تجاهل الردود القديمة |
| `readings/reading_distribution_page.dart` | F08 | نقل جماعي، متكرر، اعتماد، تأكيد `confirmation_box_ids` |
| `collection/collection_view.dart`، `field_shell_collections.dart` | F09 | البحث بتأخير 300ms، تحميل المزيد، ملخص اليوم حسب الطرق المسموحة |
| `collection/subscriber_page*.dart` | F10 | التحديث كل 30ث، الإجراءات حسب `permissions`، إشعارات الاستئناف |
| `collection/payment_*.dart`، `bank_received_date_field.dart` | F11 | العملات وأسعارها والتقريب، طرق الدفع، البنوك، المرسل = المشترك افتراضياً، التاريخ ≤ اليوم الموثوق، المبلغ الزائد، الوصل و"دفعة جديدة" من `balance_after` |
| `collection/receipt_reader_page.dart`، `receipt_scan.dart` | F12 | كل اختبارات `receipt_scan_test.dart` منقولة |
| `collection/split_payment_*.dart` | F13 | ≥2 أجزاء، المجموع بالقروش، تأكيد المرجع المكرر، غير المؤكد |
| `collection/adjustment_page.dart` | F14 | أنواع التحميل، الحد الأدنى مقفل، الرصيد بعد العملية، تأكيد تجاوز الرصيد في المقاصة |
| `collection/subscriber_history_page.dart` | F15 | الترقيم |
| `messages/*.dart` | F16–F18 | `sms_available`، الحالة بعد الإرسال، نفس المعرّف بعد الانقطاع |
| `cash_boxes/cash_boxes_page.dart` | F19 | تبويب لكل نوع (+ أي نوع فيه دفعات)، الصناديق المفتوحة فقط |
| `shell/field_shell_account.dart` | F20 | المظهر يبقى بعد الخروج، الصلاحيات، إرسال السجل، الخروج محجوب مع طابور |
| `core/diagnostics.dart` | `src/diagnostics` | سجل 64KB يُقص للنصف الأحدث، **بلا نصوص أخطاء** (نوع الخطأ والمكدس فقط)، إرسال يدوي ومسح بعد النجاح |
| `core/api_client.dart` | `src/api/client.ts` | لا تتبع لإعادة التوجيه، https فقط في الإنتاج، مهلات 12/18ث، الرسالة من `errors.*[0]` ثم `message`، `Content-Length` صريح للطلبات دون جسم (خادم Apache الحالي) |

### 10.2 خطة الإيقاف

| الخطوة | الشرط |
|---|---|
| 1. v2 على الخادم + اختبارات لكل مسار (المرحلة 4) | خضراء في CI |
| 2. بناء RN داخلي لـ MA (مجموعة صغيرة من المحصّلين بجانب Flutter، حسابات مختلفة) | أسبوعا قراءات ودفعات دون فرق في الصناديق |
| 3. إطلاق RN لكل MA؛ `/api/mobile/*` يرسل `Deprecation` | 100% من قائمة التطابق |
| 4. يوم الإيقاف: `MOBILE_APP_MIN_BUILD` ← 10 (فوق آخر بناء Flutter = 9)؛ كل جهاز Flutter يتلقى 426 برسالة عربية ورابط التطبيق الجديد في `download_url` | لا قراءات في طوابير Flutter (مقياس من `/diagnostics` أو تقرير الفروع) أو تفعيل المرحّل 10.3 |
| 5. بعد 30 يوماً: حذف مسارات `/api/mobile` و`mobile/` ووظيفة CI `mobile` | لا طلبات على المسار القديم 14 يوماً |

### 10.3 نقل البيانات غير المرسلة من Flutter (قرار للمالك D1)

إن نُشر تطبيق RN على أندرويد **بنفس `applicationId` (`com.abuzayed.powercollect`) ونفس مفتاح التوقيع** وبـ `versionCode` أكبر من 9، فإنه يُثبَّت **فوق** تطبيق Flutter كتحديث، ويحتفظ النظام بملفات التطبيق ومفاتيح AndroidKeyStore. عندها وحدة `flutter-migrator` (Kotlin، تعمل مرة واحدة عند أول تشغيل) تفتح `field_state.json` بالمفتاح `powercollect.state.v1` والتوكن بالمفتاح `powercollect.session.v1`، وتستورد `queued_readings` و`reading_drafts` و`pending_collections` إلى SQLite **بنفس `operation_id`** ثم تحذف الملف القديم. النتيجة: لا يضيع أي عمل، ولا يحتاج المحصّل إعادة الدخول.

البديل إن لم يتوفر مفتاح التوقيع: تطبيق جديد باسم حزمة جديد، ويُطلب من كل مستخدم إرسال طابوره في Flutter قبل تثبيت الجديد (Flutter يمنع الخروج مع طابور، والخطوة 4 تنتظر الطوابير الفارغة).

**التوصية:** نفس الحزمة والمفتاح + المرحّل. يتطلب أن يكون مفتاح التوقيع (`android/key.properties`، خارج المستودع) بيد المالك، ورفعه إلى Play App Signing إن اختير Play.

---

## 11. الاختبار

| المستوى | الأداة | ما يغطيه |
|---|---|---|
| وحدات منطقية | Jest (`jest-expo`) | كل الدوال المنقولة من Dart مع **نفس حالات** اختبارات Flutter: نافذة الإدخال، الحكم على القراءة، القطع والمبالغ في OCR، الساعة الموثوقة، تقسيم الحوالة بالقروش، تقريب العملات |
| المخزن والطابور | Jest + SQLite في الذاكرة | المعاملات، الترحيلات (الطابور لا يُحذف)، "غير مؤكد"، إعادة الإدخال، تعدد المستخدمين، المرحّل من ملف Flutter حقيقي مختوم (عيّنات من `mobile/test`) |
| المكوّنات والشاشات | `@testing-library/react-native` 14 | الظهور حسب `screens[]` و`permissions`، النماذج والتأكيدات، RTL |
| الشبكة | MSW 3 بعقد مولّد من `openapi.yaml` | كل رموز الأخطاء الموحّدة، 409/423/426/429، الإعادة بنفس المعرّف |
| العقد | فحص في CI: الأنواع المولّدة مطابقة لـ `openapi.yaml`، وعلى الخادم اختبار يقابل كل مسار `api.v2.*` بالملف (مثل `tests/Feature/MobileApiContractTest.php` اليوم) | |
| شامل (E2E) | Maestro على محاكي أندرويد في CI ضد خادم اختبار ببيانات `MobileApiFixturesTest` | يوم محصّل كامل: دخول ← قراءات دون اتصال ← رفع ← دفعة ← انقطاع ← إعادة بنفس المعرّف ← صندوقي |
| دون اتصال | Maestro + وضع الطيران | لا رفع تلقائي، الطابور يبقى بعد إغلاق التطبيق وإعادة تشغيل الجهاز |
| يدوي قبل كل إصدار | قائمة | فاتح/داكن، خطوط كبيرة، شاشة صغيرة، RTL، هوية شركتين مختلفتين |

---

## 12. الإصدار

1. كل PR: `tsc --noEmit`، ESLint، Jest، فحص العقد، بناء أندرويد debug (يحل محل وظيفة `mobile` الحالية في `.github/workflows/tests.yml`).
2. الدمج في `main` ← تحديث OTA تلقائي إلى قناة `staging` (أجهزة الاختبار).
3. إصدار: وسم `mobile-v<semver>` ← بناء أصلي إن تغيّرت البصمة، وإلا OTA إلى `production` بعد موافقة يدوية.
4. نشر تدريجي (Play staged rollout / نسبة في EAS Update) مع إمكانية التراجع (`eas update:rollback`).
5. `min_build` يُرفع من لوحة المنصة فقط بعد أن يصل البناء الجديد للمتاجر.

---

## 13. قرارات تحتاج المالك

| # | القرار | التوصية |
|---|---|---|
| D1 | نفس اسم الحزمة ومفتاح التوقيع لترحيل طوابير Flutter تلقائياً | نعم، إن كان المفتاح متاحاً |
| D2 | EAS (سحابي) أم خادم تحديثات ذاتي | EAS للبداية |
| D3 | التوزيع: Google Play أم استمرار APK خارج المتجر | Play (مسار داخلي ثم إنتاج)؛ APK خارج المتجر يمنع التحديث التلقائي للبناء الأصلي |
| D4 | تخزين آخر صفحة مشترك للعرض دون اتصال (تحسين فوق Flutter) | نعم، للعرض فقط؛ لا دفع دون اتصال |
| D5 | iOS في 5أ أم لاحقاً | لاحقاً؛ Flutter أندرويد فقط والمستخدمون الحاليون على أندرويد. البنية جاهزة لـ iOS |
| D6 | مكان المشروع `apps/mobile/` في نفس المستودع | نعم، ليتشارك العقد `openapi.yaml` وCI |
| D7 | التبعيات الجديدة (Expo، HeroUI Native، Uniwind، TanStack Query، Zustand، expo-sqlite...) | موافقة واحدة على القائمة في القسم 2 |
