> **Historical record — superseded for current status.** This audit began on 2026-11-03 against the early `sms_ark` starter state. It must not be read as a description of the current RENTO repository. The current implementation baseline, test evidence, open gaps and release checks are maintained in [DOC/24 — Master Task Tracker](24-MASTER-TASK-TRACKER.md), with the current roadmap in [DOC/23](23-MASTER-ROADMAP.md). The original findings are retained below as a dated engineering history; later appendices describe subsequent implementation progress.

# Phase 0 — Foundation Audit

**Audit date:** 2026-11-03  
**Repository:** `mazensabry2712/sms_ark`  
**Branch reviewed:** `main`  
**Reviewed commit:** `9ff25ef75cdf2c0498d763670a653625cdf33ed6`

> هذا تقرير فحص Static للملفات الموجودة على GitHub. لا يدّعي تشغيل المشروع محليًا أو الاتصال بقاعدة بياناتك الفعلية.

## 1. Executive Summary

| Area | Finding | Status |
|---|---|---|
| Laravel | Laravel Framework locked at v13.40.0 | Verified from composer.lock |
| PHP | Composer constraint `^8.3`; AGENTS.md says PHP 8.5 | Runtime not verified |
| Flutter integration | لا توجد ملفات Flutter في هذا الريبو | Needs Flutter repo/screens |
| API | لا يوجد routes/api.php أو API route registration | Not started |
| Authentication | Web guard فقط؛ Sanctum غير موجود في lock | Not started |
| Database | `config:show database.default` returned `mysql` locally after the developer changed the setting | Active local driver verified; MySQL connection after the switch still needs re-check |
| Migrations | جداول Laravel الافتراضية فقط | No product schema |
| Admin | لا توجد لوحة إدارة أو حزمة Admin | Not started |
| Tests | اختباران افتراضيان فقط | Needs product test coverage |
| Deep links | لا توجد صفحة fallback أو app-link setup | Not started |

**الخلاصة:** الريبو لا يزال Laravel starter skeleton. لا يوجد حاليًا Domain Model أو Business Features تخص سكن الطلاب والشقق. هذه نقطة بداية نظيفة وليست مشكلة بحد ذاتها.

## 2. Repository & Runtime Inventory

### Composer / PHP

من `composer.json`:
- PHP: `^8.3`
- Laravel Framework: `^13.17`
- Laravel Tinker: `^3.0`

الإصدارات المقفولة في `composer.lock`:
| Package | Locked version |
|---|---|
| laravel/framework | v13.40.0 |
| laravel/tinker | v3.0.2 |
| laravel/boost (dev) | v2.10.4 |
| pestphp/pest (dev) | v5.3.5 |
| pestphp/pest-plugin-laravel (dev) | v5.0.1 |
| laravel/pint (dev) | v1.32.1 |

غير موجود في lock الحالي:
- `laravel/sanctum`
- `spatie/laravel-permission`
- `filament/filament`

لا نضيف أي حزمة في Phase 0. عند البدء في Phase 1 نراجع توافق الحزمة وإصدارها مع Laravel 13 قبل التثبيت.

**PHP runtime الفعلي لم يتم التحقق منه.** تعليمات AGENTS.md تذكر PHP 8.5، وComposer يسمح بإصدارات PHP من 8.3 فما فوق ضمن major 8. لا يمكن الجزم بإصدار PHP المستخدم على جهازك من ملفات GitHub.

### Node / Frontend toolchain

من `package.json`:
- Tailwind CSS: `^4.0.0`
- Vite: `^8.0.0`
- Laravel Vite Plugin: `^3.1`
- JavaScript entry: `resources/js/app.js` وهو فارغ حاليًا.
- CSS entry يستخدم Tailwind 4.

الـ Frontend الموجود داخل هذا الريبو هو Laravel/Vite starter assets، وليس تطبيق Flutter.

## 3. Laravel Application Structure

### Routes & bootstrap

- `routes/web.php` يحتوي فقط على GET `/` ويرجع Laravel welcome view.
- لا يوجد `routes/api.php`.
- `bootstrap/app.php` يسجل web routes وconsole routes وhealth endpoint `/up` فقط.
- لا توجد API endpoints أو versioning أو middleware groups خاصة بتطبيق Flutter حتى الآن.

### Models & authentication

- يوجد Model واحد: `App\\Models\\User`.
- الحقول الحالية في Model: name, email, password.
- يستخدم Laravel Notifiable وHasFactory.
- إعداد `config/auth.php` يحتوي Web session guard فقط.
- لا توجد أدوار Student/Tenant/Owner/Admin في قاعدة البيانات بعد.
- لا توجد Policies أو role middleware خاصة بالمشروع.

### Existing migrations

الموجود حاليًا 3 ملفات migrations افتراضية:
1. إنشاء users وpassword_reset_tokens وsessions.
2. إنشاء cache وcache_locks.
3. إنشاء jobs وjob_batches وfailed_jobs.

لا توجد جداول:
- apartments
- cities / governorates / colleges / universities
- favorites / reports / views / reviews
- amenities / apartment_photos
- notifications الخاصة بالمنتج
- student verification documents

### Seeders

`DatabaseSeeder` ينشئ Test User ثابتًا بعنوان `test@example.com`. قبل أي Seed على Production يجب مراجعة هذا السلوك وعدم نشر حساب تجريبي عام.

### Tests

الموجود:
- Feature test يتأكد أن الصفحة الرئيسية ترجع 200.
- Unit test افتراضي يتأكد أن true تساوي true.

Pest مهيأ، لكن التغطية الحالية لا تختبر تسجيل المستخدمين أو API أو الصلاحيات أو قواعد الشقق. في التحقق المحلي بتاريخ 2026-11-03، نجح `php artisan test --compact` بنتيجة 2 passed و2 assertions؛ الاختباران ما زالا اختبارات Laravel starter الافتراضية.

## 4. Configuration Findings

### Database

- `config/database.php` يحتوي SQLite كقيمة fallback، و`.env.example` يستخدم SQLite.
- إعدادات MySQL/MariaDB موجودة في config.
- `phpunit.xml` يستخدم SQLite in-memory للاختبارات.
- بعد تعديل إعداد البيئة المحلية، نفّذ المطور `php artisan config:show database.default` وكانت النتيجة `mysql`؛ إذن Laravel يحلّ الاتصال المحلي الحالي إلى MySQL.

ملف `.env` الفعلي مستثنى من Git ولا يمكن فحصه من الريبو؛ هذا التأكيد يخص البيئة المحلية فقط ولا يثبت إعداد الإنتاج أو الاستضافة.

**Recommendation:** احتفظ بـ SQLite in-memory للاختبارات السريعة إن كانت متوافقة مع الاستعلامات، واعتمد MySQL/MariaDB لبيئة التشغيل المشتركة/الإنتاج إذا كانت بيئة الاستضافة ستستخدمها. يجب تأكيد نسخة محرك قاعدة البيانات الفعلية قبل تصميم تفاصيل schema أو الاعتماد على خصائص خاصة بمحرك معين.

### Timezone & Locale

- `config/app.php` يحدد timezone على `UTC`.
- اللغة الافتراضية `en`، ومصدرها APP_LOCALE.
- المشروع يستهدف مستخدمين في مصر، وميزات المعاينة ستحتاج توقيتًا واضحًا.

**Recommendation:** تخزين timestamps بطريقة UTC، وضبط منطقة العرض/التطبيق إلى `Africa/Cairo` قبل تطوير المواعيد والإشعارات المرتبطة بالوقت. لا نغير الإعداد في هذه المرحلة.

### Mail, Queue, Storage

الإعدادات الافتراضية:
- Mail: `log` في .env.example؛ لا يوجد SMTP فعلي مثبت في الريبو.
- Queue: `database`.
- Session: `database`.
- Cache: `database`.
- Broadcast: `log`.
- Filesystem default: `local`.
- يوجد Local private disk وPublic disk في config/filesystems.php.

**Implications:**
- OTP عبر البريد لن يصل إلى المستخدمين قبل إعداد SMTP أو مزود بريد.
- Queue database تحتاج تشغيل Worker في بيئة التشغيل كي تنفذ المهام المؤجلة.
- مستندات الطلاب ينبغي أن تظل على Private disk.
- صور الشقق العامة يمكن استخدام Public disk لها أو تخزين متوافق مع CDN بعد اختيار البيئة.
- Push Notifications تحتاج مزودًا منفصلًا مثل Firebase Cloud Messaging بعد اعتماده وربط Flutter.

## 5. Architecture Recommendation

### Recommended: API-first Laravel + minimal Web surface

لا أوصي بأن يكون المشروع API-only حرفيًا؛ لأن هناك احتياجين للويب:
1. صفحة fallback للـ Deep Link عندما يفتح المستخدم رابط شقة ولا يكون تطبيق Flutter مثبتًا.
2. لوحة إدارة يستخدمها فريق المراجعة والمحتوى.

التقسيم المقترح:
- `/api/v1/*`: REST JSON API لتطبيق Flutter.
- `/apartments/{slug}`: صفحة عامة خفيفة لتفاصيل الشقة/توجيه التطبيق كـ Deep Link fallback.
- `/admin/*`: لوحة إدارة Server-rendered باستخدام Blade.
- لا ننشئ Frontend SPA جديدًا داخل Laravel؛ Flutter يبقى تطبيق المستخدم النهائي.

### Admin Dashboard

**Recommendation:** لوحة Blade بسيطة باستخدام Tailwind/Vite الموجودين، دون إضافة Filament أو حزمة Admin في الوقت الحالي. هذا يكفي كبداية لمراجعة الشقق والبلاغات والإعلانات والنصائح والمستخدمين. يمكن إعادة تقييم الحزم إذا توسعت صلاحيات الإدارة بشكل ملحوظ.

### Authentication & Roles

- استخدام Sanctum لتوكنات Flutter هو الخيار المقترح، لكنه غير مثبت حاليًا.
- الأدوار العامة: `student`, `tenant`, `owner`.
- Admin دور داخلي لا يمكن اختياره في التسجيل العام.
- في MVP، حقل role مضبوط مع Policies/Middleware قد يكفي؛ لا حاجة تلقائية لإضافة Spatie Permission ما دام نموذج الصلاحيات محدودًا. يعاد تقييمه عند ظهور صلاحيات دقيقة ومتعددة للإدارة أو SaaS.

### API Contract

- Prefix مقترح: `/api/v1`.
- استخدم Laravel API Resources لثبات شكل البيانات.
- اتفق مع Flutter على Response envelope وPagination وأسماء الحقول وحالات الأخطاء قبل تنفيذ أول endpoint.
- لا تنشئ API contract نهائيًا قبل مراجعة مصدر Flutter الفعلي؛ المستندات الحالية مبنية على وصف الشاشات النصي.

### Database

- قاعدة علائقية مناسبة للعلاقات بين المستخدمين والشقق والصور والمرافق والتقييمات.
- لا ننشئ schema business في Phase 0.
- نفصل دائمًا `approval_status` عن `availability_status`.
- نفصل `users.gender` عن `apartments.target_gender`.
- نفصل `beds_count` عن `rooms_count` وعن `capacity` إذا اعتمدت السعة.

## 6. Decisions for Phase 1

| ID | Decision | Recommendation | State |
|---|---|---|---|
| P0-01 | Backend architecture | API-first + Web fallback + Blade Admin | Recommended; implementation not started |
| P0-02 | API version | `/api/v1` | Recommended |
| P0-03 | Flutter auth | Sanctum personal access tokens | Recommended; package not installed |
| P0-04 | Admin UI | Minimal Blade dashboard | Recommended; no package installed |
| P0-05 | Permission strategy | Role field + Policies initially | Recommended |
| P0-06 | Production database | MySQL/MariaDB after environment confirmation | Pending environment check |
| P0-07 | Timezone | Persist UTC; application display Africa/Cairo | Recommended; not configured |
| P0-08 | Student documents | Private storage | Required design principle |
| P0-09 | Apartment photos | Public/image storage after approval policy | To implement in apartment phase |
| P0-10 | Push provider | FCM or alternative | Pending Flutter app details |
| P0-11 | Deep link domain | Public web fallback + Android/iOS association | Pending domain/app identifiers |

## 7. Local Environment Verification — 2026-11-03

تم تنفيذ الأوامر من جهاز المطور داخل `C:\\Herd\\sms_ark`، والنتائج وصلت من PowerShell.

### Runtime & tools

| Check | Actual result | Status |
|---|---|---|
| PHP CLI | 8.4.27 — Laravel Herd PHP 8.4 | Pass |
| Composer | 2.10.1 | Pass |
| Laravel | 13.40.0 | Matches lock |
| Node.js | v26.4.0 | Pass |
| npm | 11.17.0 | Pass |

PHP 8.4.27 يحقق Composer constraint `^8.3`، ولا يوجد تعارض مع متطلبات المشروع المعلنة.

### Composer dependencies

الأمر `composer show --direct` نجح، وأظهر:
- laravel/framework 13.40.0
- laravel/tinker 3.0.2
- laravel/boost 2.10.4
- laravel/pint 1.32.1
- pestphp/pest 5.3.5
- pestphp/pest-plugin-laravel 5.0.1
- fakerphp/faker 1.24.1
- laravel/pail 1.2.7
- laravel/pao 1.1.5
- mockery/mockery 1.6.15
- nunomaduro/collision 8.9.5

لا يظهر Sanctum أو Spatie Permission أو Filament ضمن الحزم المثبتة، كما ظهر في فحص lock file.

### Routes

`php artisan route:list` نجح وأظهر 5 routes:
- GET / — صفحة Laravel الترحيبية.
- POST /_boost/browser-logs — route تابع Laravel Boost.
- GET/HEAD storage/{path}.
- PUT storage/{path}.
- GET/HEAD up — Health check.

لا توجد Routes خاصة بمنتج SMS Ark أو API حتى الآن.

### Database migrations

`php artisan migrate:status` نجح وأظهر أن ملفات Laravel الثلاثة الافتراضية فقط قد نُفذت في Batch 1:
- create_users_table.
- create_cache_table.
- create_jobs_table.

بعد التحويل إلى MySQL، أظهر `migrate:status` أولًا أن قاعدة `sms_ark` غير موجودة. بعدها شغّل المطور `php artisan migrate`، ووافق على سؤال Laravel بإنشاء قاعدة البيانات. سجل Laravel الرسائل `Preparing database`, ثم `Creating migration table ... DONE` وشغّل الـ 3 migrations الافتراضية بنجاح. بذلك تأكد إنشاء قاعدة البيانات والاتصال بها وتنفيذ migrations الأساسية. لم يتم بعد إرسال نتيجة `migrate:status` منفصلة بعد هذا التنفيذ.

### Tests

`php artisan test --compact` نجح:
- Tests: 2 passed.
- Assertions: 2.
- Duration: 0.80s.

هذه اختبارات Laravel الافتراضية فقط، وليست تغطية لخصائص SMS Ark.

### NPM dependencies & build

`npm ls --depth=0` عرض:
- @tailwindcss/vite 4.3.4
- concurrently 10.0.6
- laravel-vite-plugin 3.2.0
- tailwindcss 4.3.4
- vite 8.3.5

كما عرض:
- `UNMET OPTIONAL DEPENDENCY @laravel/multiplex@^0.4.1`

وهي Optional Dependency، ولم تمنع البناء.

`npm run build` **نجح** وأنشأ Vite production manifest وملفات CSS/JS والخطوط. ظهر تحذير أن تحسين font fallbacks يحتاج optional package `fontaine` أو تعطيل optimizedFallbacks. التحذير لم يفشل الـ Build؛ لا نضيف package أو نغير config لمجرد إخفائه في Phase 0.

### Summary of local verification

| Item | Result |
|---|---|
| PHP / Composer / Laravel versions | Verified |
| Composer direct dependencies | Verified |
| Existing routes | Verified |
| Existing migrations status | Verified — all 3 default migrations show `[1] Ran` on MySQL |
| Automated tests | Verified — 2 passed (2 assertions) on 2026-11-03 |
| Node / npm versions | Verified |
| NPM package tree | Completed with one unmet optional dependency |
| Production asset build | Passed with non-fatal fontaine warning |

## 8. Remaining Verification

### Local — MySQL database and migrations

بعد ظهور خطأ `1049 Unknown database 'sms_ark'`، شغّل المطور `php artisan migrate` ووافق على إنشاء قاعدة البيانات. Laravel أنشأ قاعدة `sms_ark`، ثم أنشأ جدول `migrations` ونفّذ بنجاح ملفات Laravel الأساسية الثلاثة:
- `0001_01_01_000000_create_users_table`
- `0001_01_01_000001_create_cache_table`
- `0001_01_01_000002_create_jobs_table`

تم التحقق بعد التنفيذ باستخدام `php artisan migrate:status`، وظهرت الملفات الثلاثة كلها بحالة `[1] Ran`. كما نجح `php artisan test --compact` بنتيجة `2 passed (2 assertions)`.

لم يتم تنفيذ أي Business migrations خاصة بسمسارك حتى الآن. لا تنفّذ `migrate:fresh` أو `db:wipe`؛ لا داعي لمسح قاعدة البيانات.

### Flutter integration

مصدر Flutter أو رابط ريبو Flutter لم يكن ضمن `sms_ark` وقت الفحص. يلزم الاطلاع على:
- Models / request DTOs.
- API service / Dio client أو ما يعادله.
- أسماء الحقول والـ enums الفعلية في الشاشات.
- رفع الملفات والصور.
- Deep-link routing.
- Firebase/Push setup إن وجد.

لا نعتبر أسماء الحقول أو API response contract نهائية قبل مطابقتها مع مصدر Flutter الفعلي.

### Product / architecture approvals

التوصيات التالية تحتاج اعتمادًا قبل أن تتحول لتنفيذ:
- API-first + minimal Web surface.
- `/api/v1`.
- Sanctum لتوكنات Flutter.
- Blade Admin.
- MySQL/MariaDB للإنتاج بعد معرفة بيئة الاستضافة الفعلية.
- Africa/Cairo للعرض مع UTC لتخزين timestamps.
- مزود Push والدومين النهائي للـ Deep Links.

## 9. Phase 0 Exit Criteria

| Item | Result |
|---|---|
| Repository/static source audit | Done |
| Framework/dependency inventory | Done |
| Local PHP/Composer/Node/npm verification | Done |
| Existing route/model/migration review | Done |
| Existing migrations status | Done — MySQL reports all 3 default migrations as `[1] Ran` |
| Automated tests | Done — 2 passed |
| Vite production build | Done — passed with non-fatal warning |
| Active local database driver | Verified — `mysql` |
| MySQL connectivity | Verified — Laravel created the database and connected successfully |
| Default Laravel migrations | Verified — 3 completed successfully |
| Post-migration `migrate:status` output | Received — all 3 show `[1] Ran` |
| Latest automated tests | Verified — 2 passed (2 assertions) |
| Flutter screen/source contract verification | Pending Flutter source |
| Final approval of recommended architecture | Pending product owner |
| Start Phase 1 | After remaining checks and approvals |

**Phase 0 status: Local environment, MySQL connection/database, all 3 default migrations, and the 2 existing automated tests are verified. Flutter source/API contract review and architecture approvals remain before formal closure.**



---

## Implementation Status — Phase 1 & Phase 2 (2026-11-04)

### Phase 1 delivered in code
- Student / Tenant / Owner registration with role-specific required fields.
- Governorate and college validation against the configured Lookup values.
- Login / Logout / Me and Sanctum token authentication.
- Forgot Password OTP, `otp_code` verification, Reset Password using the documented field names, and authenticated Change Password.
- Profile name/phone update, separate avatar upload, encrypted readonly National ID.
- Student verification document upload and Admin approve/reject with private file access.
- Lookup endpoints for governorates and the initial Assiut-focused college options.

### Phase 2 delivered in code
- Migrations/models for properties, property photos, amenities and the property-amenity pivot.
- Owner-only property draft/create/list/show/update/archive/submit endpoints.
- Conditional student property fields: capacity and housing_type.
- Multiple categorized property photo uploads and amenity assignment.
- Private property-photo storage with owner/Admin access; public image access only after approval.
- Admin APIs for property approval/rejection and amenity management.
- Availability updates only after approval.
- Environment-configured AdminUserSeeder; it refuses to promote an existing non-admin account.

### Automated verification
GitHub Actions passed with **55 tests and 280 assertions**, including Lookup validation and Admin seeder safety. All three new Phase 1/2 migrations also completed in the CI database. Latest verified run: [41732291995](https://github.com/mazensabry2712/sms_ark/actions/runs/41732291995).

### Target-environment handoff
1. Set SMS_ARK_ADMIN_NAME, SMS_ARK_ADMIN_EMAIL and SMS_ARK_ADMIN_PASSWORD in .env (password minimum 12 characters), then run `php artisan db:seed --class=AdminUserSeeder`.
2. Run `php artisan migrate --force` against the target database. Back up production data before deployment; the OTP-table migration renames the existing table and preserves its rows.
3. Configure SMTP; .env.example still defaults to MAIL_MAILER=log.
4. Run `php artisan storage:link` for public profile avatars. Student documents and property photos remain private.
5. A visual Admin Panel package has **not** been installed; protected Admin APIs and the seeder are present.
6. The current college lookup is an initial Assiut-focused list, not a complete nationwide college directory; confirm it against the final Flutter dropdown data.

### Deliberately not started
Phase 3 Search & Discovery and later phases remain out of this handoff. Public property listing/detail/search, Favorites, Reports, Views, Reviews, Notifications, CMS and advanced features remain for later phases.
