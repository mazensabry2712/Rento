# 14. Implementation Plan

## طريقة العمل
- التطوير على `main` وفق طريقة العمل المتفق عليها للمشروع.
- افحص الملفات المجاورة والـ conventions قبل كل تغيير.
- لا تضف Dependencies بلا حاجة وموافقة.
- نفذ Feature صغيرة قابلة للاختبار.
- لا تعتبر الميزة منجزة دون Backend tests ومطابقة عقد Flutter.
- راجع قاعدة البيانات قبل إنشاء Migrations.
- لا تغيّر أجزاء تعمل دون سبب.

## Phase 0 — Foundation Audit

**Current status:** Static audit and local developer environment checks completed successfully on 2026-11-03. The active local driver is MySQL, but MySQL reports that the configured database `sms_ark` does not exist. Create/confirm the intended database and verify migrations, review Flutter source/API contract, and approve architecture recommendations before formal closure.

التقرير التفصيلي: [00-PHASE-0-FOUNDATION-AUDIT.md](00-PHASE-0-FOUNDATION-AUDIT.md)

### Findings
- Laravel 13.40.0 مقفول في composer.lock، وPHP constraint هو `^8.3`.
- لا يوجد `routes/api.php` أو Sanctum أو API endpoints.
- قيمة `database.default` الفعالة محليًا أصبحت `mysql` بعد تعديل إعداد البيئة؛ أما config fallback و`.env.example` فما زالا يعرضان SQLite. ملف `.env` الحقيقي غير موجود في GitHub.
- توجد migrations الافتراضية فقط ولا يوجد Business Schema.
- Flutter source غير موجود في هذا الريبو.
- إعداد timezone الحالي UTC، وMail default في .env.example هو log.
- لا توجد لوحة إدارة أو حزمة Admin.

### Local verification received (2026-11-03)
- PHP 8.4.27 عبر Laravel Herd; Composer 2.10.1.
- Laravel 13.40.0 مطابق للـ lock file.
- Node 26.4.0 وnpm 11.17.0.
- route:list يعرض 5 routes افتراضية فقط؛ لا توجد API routes للمنتج.
- 3 migrations الافتراضية منفذة.
- Tests: 2 passed (2 assertions).
- npm dependency tree يعرض missing optional `@laravel/multiplex` فقط.
- `npm run build` ناجح، مع تحذير غير مؤثر عن optional `fontaine`.
- لم يتم تثبيت Dependencies أو تعديل كود التطبيق ضمن Phase 0. المطور غيّر إعداد قاعدة البيانات المحلية إلى MySQL خارج Git.

### Recommended architecture
- Laravel API-first تحت `/api/v1` لتطبيق Flutter.
- Web fallback لروابط الشقق العامة.
- لوحة Admin بسيطة باستخدام Blade/Tailwind الموجودين.
- Sanctum لتوثيق Flutter بعد مراجعة الحزمة وتثبيتها في Phase 1.
- Role field + Policies كبداية؛ لا نضيف حزمة صلاحيات إضافية دون احتياج.
- تأكيد MySQL/MariaDB وبيئة التشغيل الفعلية قبل اعتماد قاعدة الإنتاج.
- تخزين المستندات الخاصة في Private disk.

### Remaining exit checks
1. إنشاء/تأكيد قاعدة MySQL المقصودة (الإعداد الحالي `DB_DATABASE=sms_ark`) ثم إعادة `php artisan migrate:status` للتحقق من الاتصال وحالة migrations.
2. مراجعة مصدر Flutter الفعلي ومطابقة أسماء الحقول والـ response contract.
3. اعتماد توصيات API/Admin/Database/Deep Links.
4. بعد ذلك نغلق Phase 0 ونبدأ Phase 1.

تفاصيل نتائج الجهاز المحلي: [00-PHASE-0-FOUNDATION-AUDIT.md](00-PHASE-0-FOUNDATION-AUDIT.md).

## Phase 1 — Authentication & Profiles
- Roles.
- Registration validation حسب الدور.
- Login/logout/me.
- Sanctum أو المصادقة المعتمدة.
- Forgot Password OTP.
- Student document upload/review.
- Profile.
- Lookups للمحافظة/المدينة/الجامعة/الكلية.

الاختبارات: دور غير صالح، الحقول حسب الدور، بريد مكرر، OTP منتهي، Rate limits، صلاحيات المستند.

## Phase 2 — Apartment Management
- تصميم Migrations والعلاقات.
- Models/Factories.
- Owner create/update.
- صور مصنفة.
- Amenities.
- Location.
- Utility notes.
- Featured marker.
- Approval lifecycle.
- Availability lifecycle.

الاختبارات: منع تعديل شقة الغير، منع ظهور غير المعتمد، اعتماد الإدارة فقط، Availability ليست ضمن إنشاء الإعلان.

## Phase 3 — Search & Discovery
- قائمة الشقق.
- City/budget/beds/rooms/section filters.
- Sorting.
- Pagination.
- Map details.
- Deep link slug.

الاختبارات: الفلاتر المنفردة والمجتمعة، الفرز، Pagination، استبعاد غير المعتمد.

## Phase 4 — Engagement
- Favorites.
- Reports.
- Manual admin reports.
- Views مع deduplication.
- Apartment reviews.
- Deep-link fallback.

الاختبارات: التكرار والصلاحيات والتقييم الذاتي ومعالجة البلاغات والمشاهدات المكررة.

## Phase 5 — Notifications & CMS
- Database notifications.
- Push provider/device tokens عند اختياره.
- Ads Tab.
- Legal Tips CMS.
- Admin controls.

## Phase 6 — Advanced Roadmap
ترتيب مقترح: معاينات، فلاتر الجامعة/المحافظة، Roommate Matching، فيديو، خريطة المنطقة، تقييمات المالك/الإعلان، SaaS، المقارنة عند إعادة اعتمادها، ثم السمسرة بعد قرار تجاري.

## Quality Gates
- Pint.
- Feature tests وAuthorization/Validation tests.
- مراجعة N+1 واستعلامات البحث.
- مراجعة خصوصية الملفات.
- تحديث API docs.
- اختبار Flutter على الأجهزة المتاحة.
