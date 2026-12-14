# نشر Super Powers على Laravel Cloud

دليل خطوة بخطوة لصاحب المنصة: من حساب فارغ على Laravel Cloud حتى أول شركة تعمل وتطبيق الهاتف جاهز للتحميل. النسخة الإنجليزية المختصرة: `DEPLOY-LARAVEL-CLOUD.md`.

> ما عليه علامة **(تحقّق)** لم نستطع تأكيده من وثائق Laravel Cloud وقت كتابة الدليل. تأكد منه في لوحة Laravel Cloud قبل الإطلاق.

## 0. ما تحتاجه قبل البدء

- حساب على Laravel Cloud مربوط بحساب GitHub الذي فيه المستودع `MohammedWadee2898/super-powers`.
- نطاق تملكه للمنصة، مثل `superpowers.app` (أو استخدم عنوان `laravel.cloud` المجاني في البداية).
- حساب بريد للإرسال (SMTP أو Postmark أو غيره) لرسائل كلمات المرور.
- رقم واتساب يستقبل طلبات الاشتراك من صفحة الهبوط.
- مفتاح توقيع تطبيق أندرويد القديم (ملف `.jks` أو `.keystore` مع كلماته)، وهو نفس مفتاح تطبيق Flutter.

## 1. كيف تعمل المنصة (باختصار)

| الجزء | أين يعمل |
|---|---|
| القاعدة المركزية | قاعدة MySQL واحدة: الشركات، النطاقات، الخطط، حسابات المنصة، الطابور |
| قاعدة كل شركة | قاعدة MySQL مستقلة لكل شركة على نفس الخادم (أو خادم آخر يُذكر في سجلها) |
| الملفات | قرص `local` (خاص) وقرص `public` (الشعارات)، وكل شركة في مجلد `tenant<الرمز>/` |
| المهام الخلفية | عامل طوابير واحد على الأقل (`queue:work`) |
| المجدول | `schedule:run` كل دقيقة: الإقفالات، توزيع القراءات، النسخ الاحتياطي 02:30، انتهاء الاشتراكات |
| العناوين | النطاق المركزي (الهبوط واللوحة `/panel`) + نطاق فرعي لكل شركة `<الرمز>.superpowers.app` |

## 2. إنشاء التطبيق والبيئة

1. في Laravel Cloud: **New application** واختر المستودع والفرع `main` ومنطقة قريبة من مستخدميك.
2. اختر PHP 8.3 أو أحدث.
3. البيئة `production`. أبقِ **Push to deploy** مفعّلاً إن أردت أن يُنشر كل دمج في `main` تلقائياً.

## 3. قاعدة البيانات المركزية

1. أنشئ قاعدة **Laravel MySQL** (الإصدار 8) واربطها بالبيئة. Laravel Cloud يضع متغيرات `DB_*` تلقائياً.
2. سمّ القاعدة مثلاً `superpowers`. هذه هي القاعدة المركزية.
3. **(تحقّق)** هل يستطيع مستخدم القاعدة تنفيذ `CREATE DATABASE`؟
   - إن كان نعم، تُنشئ اللوحة قاعدة كل شركة تلقائياً باسم `TENANCY_DATABASE_PREFIX` + الرمز.
   - إن كان لا: أنشئ قاعدة الشركة أولاً من لوحة Laravel Cloud، ثم اكتب اسمها في حقل «اسم قاعدة البيانات» عند إنشاء الشركة من `/panel`.

## 4. تخزين الملفات (مهم: القرص المحلي على Laravel Cloud يُمسح مع كل نشر)

قرص الخادم على Laravel Cloud مؤقت ولا يُشارك بين النسخ. لذلك:

1. أنشئ **Bucket خاصاً** واربطه بالبيئة باسم القرص `local` واجعله القرص الافتراضي. فيه مستندات الشركات والنماذج والنسخ الاحتياطية المحلية.
2. أنشئ **Bucket عاماً** واربطه باسم القرص `public`. فيه شعارات الشركات والبنوك.
3. (موصى به) Bucket ثالث خاص للنسخ الاحتياطية خارج التخزين الأساسي، باسم القرص `backups`، ثم ضع `BACKUP_DISK=backups`.

حزمة `league/flysystem-aws-s3-v3` مضافة للمشروع، فلا تحتاج تثبيت شيء.

## 5. متغيرات البيئة

ضعها في **Environment → Variables**. ما يضعه Laravel Cloud تلقائياً (قاعدة البيانات، الـ Buckets) لا تكتبه بيدك.

| المتغير | القيمة | لماذا |
|---|---|---|
| `APP_ENV` | `production` | |
| `APP_DEBUG` | `false` | لا تظهر تفاصيل الأخطاء للزوار |
| `APP_KEY` | يولده Laravel Cloud | لا تغيّره بعد الإطلاق: كلمات مرور قواعد الشركات مشفرة به |
| `APP_URL` | `https://superpowers.app` | النطاق المركزي، بـ https |
| `TENANCY_CENTRAL_DOMAINS` | `superpowers.app` | نطاقات المنصة، مفصولة بفواصل. الأول هو الرئيسي |
| `TENANCY_SUBDOMAIN_BASE` | `superpowers.app` | الشركة `ma` تصبح `ma.superpowers.app` |
| `TENANCY_DATABASE_PREFIX` | `tenant_` | بادئة أسماء قواعد الشركات |
| `QUEUE_CONNECTION` | `database` | |
| `DB_QUEUE_RETRY_AFTER` | `900` | أطول من أطول مهمة (تجهيز شركة)، فلا تُنفَّذ مهمة مرتين |
| `CACHE_STORE` | `database` (أو `redis`) | يجب أن يدعم الأقفال: المجدول يشغّل كل مهمة على خادم واحد بقفل فيه. `file` و`array` لا يصلحان مع أكثر من خادم |
| `SESSION_DRIVER` | `database` | |
| `SESSION_DOMAIN` | اتركه فارغاً | كوكي الجلسة لكل عنوان وحده. لا تضع `.superpowers.app` |
| `SESSION_SECURE_COOKIE` | `true` | |
| `LOG_LEVEL` | `warning` | |
| `LANDING_WHATSAPP_NUMBER` | رقمك بالصيغة الدولية، مثل `9705XXXXXXXX` | زر واتساب في صفحة الهبوط |
| `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | من مزود البريد | |
| `BACKUP_DISK` | `backups` (القرص الثالث) | نسخة خارج التخزين الأساسي |
| `BACKUP_KEEP_DAYS` | `14` | أيام الاحتفاظ بالنسخ |
| `HEALTH_TOKEN` | نص عشوائي طويل | يرى صاحبه تفاصيل `/health` |
| `INERTIA_DEVTOOLS_ENABLED` | `false` | |

لا تضع أي مفتاح أو كلمة مرور في ملفات المستودع: المستودع عام.

خلف بروكسي Laravel Cloud تُعرف عناوين https تلقائياً. ومع `APP_ENV=production` و`APP_URL` بـ https تُبنى كل الروابط والتحويلات بـ https. على خادم خاص خلف موازن أحمال ضع `TRUSTED_PROXIES` (القسم 15).

## 6. أوامر البناء والنشر

- **Build command:**
  ```
  composer install --no-dev --optimize-autoloader && npm ci && npm run build && php artisan optimize
  ```
- **Deploy command** (يعمل قبل تفعيل النسخة الجديدة؛ مهلته 15 دقيقة):
  ```
  php artisan migrate --force && php artisan tenants:migrate-all
  ```
  الأول يرحّل القاعدة المركزية، والثاني قواعد كل الشركات مع تقرير لكل شركة. لا تضع `storage:link` ولا `queue:restart`، فـ Laravel Cloud يتولاهما.

ثم اضغط **Deploy** وتابع السجل حتى ينجح.

## 7. عامل الطوابير والمجدول

1. فعّل **Scheduler** على البيئة: يشغّل `php artisan schedule:run` كل دقيقة. كل مهمة مجدولة تعمل على خادم واحد حتى لو كبرت البيئة لعدة نسخ.
2. أضف عامل طوابير. استعمل **Managed queue** إن كانت متاحة لك، أو **Background process** بالأمر:
   ```
   php artisan queue:work --tries=3 --timeout=840
   ```
   لا تجعل `--timeout` أكبر من `DB_QUEUE_RETRY_AFTER` (900).

## 8. النطاقات و DNS

1. في Laravel Cloud **Domains** أضف النطاق المركزي `superpowers.app`، وضع سجلات DNS التي يطلبها عند مزود النطاق.
2. أضف النطاق الشامل `*.superpowers.app` لعناوين الشركات. **(تحقّق)** دعم النطاقات الشاملة وطريقة شهادتها في خطتك.
   - إن لم يكن متاحاً، أضف نطاق كل شركة وحده (`ma.superpowers.app`) عند إنشائها.
3. **نطاق خاص لشركة** (مثل `pay.company.com`):
   - اكتبه في حقل «النطاق» عند إنشاء الشركة.
   - أضفه في Laravel Cloud **Domains**.
   - اطلب من الشركة سجل CNAME إلى عنوانك.
4. انتظر حتى تصبح الشهادات فعالة. افتح `https://superpowers.app/up`: يجب أن ترى صفحة «Application up».

## 9. أول حساب لمالك المنصة

من **Commands** في البيئة شغّل:

```
php artisan platform:admin owner@your-domain "اسمك" --role=owner
```

كلمة المرور تظهر **مرة واحدة**: احفظها في مدير كلمات المرور. ثم ادخل `https://superpowers.app/panel/login`.

## 10. أول شركة

1. من اللوحة: **الشركات ← شركة جديدة**. املأ الرمز (مثل `ma`)، الاسم، الخطة، ومدير الشركة.
2. التجهيز يعمل في الخلفية: إنشاء القاعدة، الجداول، الصلاحيات، المدير. لذلك يجب أن يعمل عامل الطوابير (الخطوة 7).
3. تظهر بيانات دخول المدير مرة واحدة. أرسلها للشركة.
4. الشركة تدخل من `https://ma.superpowers.app/login`، أو من `https://superpowers.app/login` بإدخال رمزها.

## 11. تطبيق الهاتف

### عنوان المنصة داخل التطبيق

التطبيق يسأل المنصة عن عنوان الشركة عبر `EXPO_PUBLIC_PLATFORM_API_URL`، والافتراضي `https://superpowers.laravel.cloud/api/v2`.

إن كان نطاقك مختلفاً: في GitHub **Settings → Secrets and variables → Actions → Variables** أضف المتغير `EXPO_PUBLIC_PLATFORM_API_URL` بقيمة `https://superpowers.app/api/v2`، قبل أول إصدار.

### مفاتيح التوقيع (مرة واحدة)

في GitHub **Settings → Secrets and variables → Actions → Secrets** أضف:

| السر | القيمة |
|---|---|
| `ANDROID_KEYSTORE_BASE64` | ملف المفتاح بترميز base64: `base64 -w0 release.jks` (على ماك: `base64 -i release.jks`) |
| `ANDROID_KEYSTORE_PASSWORD` | كلمة مرور ملف المفتاح |
| `ANDROID_KEY_ALIAS` | اسم المفتاح داخل الملف |
| `ANDROID_KEY_PASSWORD` | كلمة مرور المفتاح |

- يجب أن يكون نفس مفتاح تطبيق Flutter، ليُثبَّت التطبيق الجديد فوق القديم كتحديث.
- (اختياري، موصى به) أضف المتغير `ANDROID_CERT_SHA256`: بصمة الشهادة من `keytool -list -v -keystore release.jks`. يرفض سير العمل أي APK موقّع بمفتاح آخر.

### إصدار نسخة

1. ارفع `version` (مثل `2.0.1`) و`build` (رقم أكبر من السابق، ولا يقل عن 10) في `apps/mobile/src/config/build.json` وادمج ذلك في `main`.
2. أنشئ وسماً بنفس الإصدار وادفعه:
   ```
   git tag mobile-v2.0.1 && git push origin mobile-v2.0.1
   ```
   أو من GitHub **Actions → Mobile release → Run workflow**، فيُنشئ الوسم بنفسه.
3. سير العمل:
   - يتحقق من الإصدار؛
   - يبني التطبيق ويوقعه؛
   - يتحقق من التوقيع واسم الحزمة `com.abuzayed.powercollect`؛
   - ينشر إصداراً على GitHub فيه `powercollect.apk` و`release.json`.
4. ليظهر الإصدار في زر التحميل في الموقع: استبدل محتوى `resources/mobile/release.json` بملف `release.json` المرفق بالإصدار (أو المعروض في ملخص سير العمل)، وادمجه في `main`.

## 12. المراقبة

- **`/health`** (على أي عنوان): يعيد 200 إن كان كل شيء يعمل و503 إن توقف شيء. أضفه في خدمة مراقبة (UptimeRobot أو Better Stack أو غيرها) كل 5 دقائق.
  - مع الترويسة `X-Health-Token: <HEALTH_TOKEN>` (ترويسة فقط، لا في العنوان) يعرض تفاصيل الفحوص: القاعدة المركزية، الطابور، المهام الفاشلة، المجدول، آخر نسخة احتياطية.
- **في اللوحة:** يرى المالك أعلى كل صفحة تنبيهاً إن:
  - توقف المجدول؛
  - فشلت النسخة الاحتياطية أو تأخرت؛
  - تكدّس الطابور؛
  - فشلت مهام خلفية خلال 24 ساعة.
- **السجل:** كل سطر داخل شركة يحمل رمزها (`tenant`)، ولا يحوي أرقام المشتركين ولا نصوص رسائلهم.

## 13. النسخ الاحتياطي والاسترجاع

### النسخ اليومي

كل ليلة 02:30 ينسخ `backup:run`:

- قاعدة كل شركة وملفاتها الخاصة والعامة، في مجلد الشركة؛
- القاعدة المركزية، في مجلد `backups` العام؛
- ثم يرسلها إلى `BACKUP_DISK` ويحذف ما هو أقدم من `BACKUP_KEEP_DAYS`.
- الشركة الموقوفة لا تُنسخ كل ليلة لأن بياناتها لا تتغير، وتبقى آخر نسخها دون حذف حتى تعود.

**(تحقّق)** نسخ MySQL يحتاج أداة `mysqldump` في خادم Laravel Cloud.

- إن لم تكن موجودة يفشل النسخ، ويظهر ذلك في `/health` وفي اللوحة.
- عندها اعتمد على النسخ الاحتياطي المدمج في Laravel MySQL، واسأل الدعم عن إضافة الأداة.

### استرجاع شركة واحدة (دون المساس بغيرها)

من **Commands**:

```
php artisan backup:restore ma --list                    # نسخ الشركة ma المتاحة
php artisan backup:restore ma --force                   # آخر نسخة كاملة: القاعدة والملفات
php artisan backup:restore ma --stamp=20261007-023000 --force
php artisan backup:restore ma --only=files --force      # الملفات فقط (أو --only=database)
```

- أثناء الاسترجاع تُغلق الشركة للصيانة:
  - موقعها وتطبيقها يردّان «الشركة قيد الصيانة لدقائق» (503)؛
  - مهامها الخلفية تنتظر؛
  - المجدول يتجاوزها؛
  - ثم تُفتح تلقائياً بعد الانتهاء، نجح الاسترجاع أو فشل.
- قبل الاستبدال يأخذ الأمر **نسخة أمان** من الشركة كما هي الآن:
  - تظهر في `--list` بنوع «safety»؛
  - لا تُعدّ «آخر نسخة» أبداً؛
  - إن فشل الاسترجاع يطبع الأمر الذي يعيد الشركة بها كما كانت.
- مع `--without-safety-backup` لا نسخة أمان، ولا رجوع عمّا كان قبل الاسترجاع.
- قبل حذف أي جدول يتحقق من النسخة: كاملة، ولا تحوي أوامر تحتاج صلاحيات خاصة (GTID). نسخ MySQL تُصنع بـ `--set-gtid-purged=OFF` لهذا السبب.
- بعد استرجاع القاعدة يرحّلها لإصدار الكود الحالي.
- إن لم تكن النسخة على الخادم يجلبها من `BACKUP_DISK`. لا تجعل `BACKUP_DISK` قرصاً عاماً: الأمر يرفضه.

### استرجاع القاعدة المركزية

يدوياً. حمّل الملف `backups/powercollect-<الوقت>-database.sql.gz` من الـ Bucket ثم:

```
gunzip -c powercollect-<الوقت>-database.sql.gz | mysql -h <الخادم> -u <المستخدم> -p <القاعدة_المركزية>
```

## 14. قائمة التحقق قبل الإطلاق

- [ ] `APP_DEBUG=false`، `APP_ENV=production`، و`APP_URL` بـ https.
- [ ] `SESSION_DOMAIN` فارغ، و`SESSION_SECURE_COOKIE=true`.
- [ ] Buckets مربوطة باسم `local` و`public` (و`backups`). رفع شعار شركة يبقى بعد نشر جديد.
- [ ] أمر النشر فيه `tenants:migrate-all`، وآخر نشر نجح لكل الشركات.
- [ ] المجدول مفعّل وعامل الطوابير يعمل، و`/health` يعيد 200.
- [ ] شغّلت `php artisan backup:run` مرة يدوياً ونجح، وجرّبت `backup:restore <شركة تجريبية> --force`.
- [ ] حساب المالك أُنشئ وكلمة مروره محفوظة، وحسابات الدعم والمالية بأدوارها فقط.
- [ ] `LANDING_WHATSAPP_NUMBER` صحيح، وطلب تجريبي من صفحة الهبوط وصل للوحة.
- [ ] البريد يرسل (جرّب نسيان كلمة المرور في شركة تجريبية).
- [ ] شركة تجريبية: دخول، مشترك، قراءة، دفعة، إيصال، ثم من تطبيق الهاتف برمز الشركة.
- [ ] أسرار التوقيع مضافة في GitHub، وإصدار `mobile-v…` نجح، و`release.json` في الموقع محدّث.
- [ ] خدمة المراقبة تراقب `/health`.
- [ ] تشغيل الإصدار من GitHub Actions ناجح (فحوص `Tests` خضراء على `main`).

## 15. الفروق على خادم خاص (VPS / Laravel Forge)

الكود لا يعتمد على Laravel Cloud، فيعمل على أي استضافة بنفس الإعدادات، مع هذه الفروق:

- **الملفات:** قرص الخادم دائم، فيكفي `local` و`public` العاديان مع `php artisan storage:link` مرة واحدة. ضع `BACKUP_DISK` على S3 أو R2 ليخرج النسخ عن الخادم.
- **المجدول:** سطر cron:
  ```
  * * * * * cd /path && php artisan schedule:run >> /dev/null 2>&1
  ```
  في Forge: **Scheduler**.
- **العامل:** Supervisor أو Forge **Daemons** بالأمر `php artisan queue:work --tries=3 --timeout=840`، وأعد تشغيله بعد كل نشر (`php artisan queue:restart`).
- **النشر:** في سكربت النشر:
  ```
  php artisan migrate --force && php artisan tenants:migrate-all && php artisan optimize
  ```
- **النطاق الشامل:** `server_name superpowers.app *.superpowers.app;` في nginx، وشهادة شاملة عبر تحقق DNS (Let's Encrypt بـ DNS challenge، أو Cloudflare).
- **MySQL:**
  - مستخدم القاعدة يحتاج صلاحية `CREATE` لإنشاء قواعد الشركات، أو أنشئها مسبقاً.
  - ثبّت `mysql-client` ليعمل `mysqldump` للنسخ الاحتياطي.
- **خلف موازن أحمال أو Cloudflare:** ضع `TRUSTED_PROXIES` بعناوينه. بدونه لا يُعرف أن الاتصال https، ويتشارك كل الزوار حدود الدخول نفسها.
  - لا تضع `*` إلا إذا كان الخادم لا يُصل إليه إلا عبر الموازن. وإلا يستطيع أي أحد تزوير عنوانه (`X-Forwarded-For`) وتجاوز حدود محاولات الدخول.
- **الكاش:** `CACHE_STORE=database` أو `redis` (يدعمان الأقفال)، خاصة مع أكثر من خادم.
- **قاعدة شركة على خادم آخر:** ممكن من سجلها (`tenancy_db_host` وغيره)، أو بـ `tenants:create --db-host=...`.
