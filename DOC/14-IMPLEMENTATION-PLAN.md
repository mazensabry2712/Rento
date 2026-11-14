> **Historical implementation log — not the current status source.** This file contains phase-by-phase notes and snapshots from November 2026, including older statements that later became outdated as Reviews, CMS, Admin and booking/deposit capabilities were delivered. Use [DOC/23 — Master Roadmap](23-MASTER-ROADMAP.md) and [DOC/24 — Master Task Tracker](24-MASTER-TASK-TRACKER.md) for current plan and status. Keep this file for implementation history; new status changes must be made in the Master Task Tracker.

# 14. Implementation Plan

## طريقة العمل
- التطوير على `main`.
- مرجع أسماء الحقول: DOC/18.
- عقد API: DOC/09.
- لا تعتبر الميزة مكتملة بمجرد تثبيت Package أو إنشاء Route.
- كل Feature تحتاج Validation وAuthorization واختبارات Feature تغطي الأدوار والحالات السلبية.
- عند تغيير أي Contract يتم تحديث DOC/09 وDOC/18 وإبلاغ Flutter.
- يظل الكود هو المرجع لما تم تنفيذه، بينما توثق المستندات المتطلبات والعقد المستهدف والفجوات بوضوح.

## Phase 0 — Foundation & Quality Baseline
- مراجعة Laravel 13 وهيكل المشروع والإعدادات وقاعدة البيانات.
- توحيد بيئة الاختبارات وCI.
- معالجة الاختبارات الفاشلة قبل إضافة Features جديدة.

## Phase 1 — Accounts, Profiles & Security
**الموجود في main:** Register حسب الدور، Login/Logout/Me باستخدام Sanctum، حالات الحساب، OTP Forgot/Verify/Reset، Change Password، Profile وAvatar، Student Verification، Lookups، وإدارة المستخدمين Admin.

**إغلاق فجوات هذه المرحلة:** Login/Logout يدعمان `fcm_token` اختياريًا، مع حفظ Token الجهاز وإرجاعه عند الإرسال وحذف الجهاز الحالي فقط عند Logout. تمت إضافة Alias `POST /api/v1/profile/change-password` بجانب المسار الأصلي، مع اختبارات لكليهما.

معايير الإغلاق:
- تغطية Login بدون FCM Token ومع FCM Token.
- تغطية Logout مع Token صالح وToken غير موجود.
- عدم حذف Tokens الأجهزة الأخرى.
- تغطية Alias تغيير كلمة المرور والمسار الحالي.
- الحفاظ على قواعد الحسابات والـ OTP الحالية.

## Phase 2 — Property Management
**الموجود في main:** إنشاء وتعديل وأرشفة العقار للمالك، الصور والمرافق، Submit، مراجعة Admin، Availability، Property Search/Details.

**بيانات التواصل:** تفاصيل العقار تعرض `owner.id` و`owner.full_name` و`owner.phone` فقط. تم حذف `owner.email` من PropertyResource؛ بيانات البحث العامة لا تحمّل المالك.

معايير الإغلاق:
- اختبار `owner.phone` في Property Details.
- اختبار عدم تسريب البريد الإلكتروني في Response الموجه للمستخدم.
- لا تفترض أن Search cards تعرض owner؛ Search الحالي لا يحمل العلاقة.

## Phase 3 — Search, Discovery & Favorites
**الموجود في main:** Public Search وفلاتره وترتيبه وPagination وFavorites API.

قرارات Favorites المعتمدة:
- الأدوار المسموح لها: student وtenant وowner.
- Favorite Response يعرض من بيانات المالك `full_name` و`phone` فقط.
- لا يعرض Favorite Response `owner.id` أو `owner.email`.
- Resource خاص بالمفضلة حتى لا يغير شكل Property Responses الأخرى.

## Phase 4 — Booking Requests
**تم التنفيذ والتحقق عبر GitHub Actions في 2026-11-06.**

تنفيذ Student/Tenant:
- `POST /api/v1/bookings`
- `GET /api/v1/bookings`
- `GET /api/v1/bookings/{id}`
- `DELETE /api/v1/bookings/{id}` للطلبات Pending فقط.

تنفيذ Owner:
- `GET /api/v1/owner/bookings`
- `PATCH /api/v1/owner/bookings/{id}/approve`
- `PATCH /api/v1/owner/bookings/{id}/reject`

قواعد أساسية:
- الطالب والمستأجر كلاهما مقدم طلب؛ تخزن هوية المستخدم في `tenant_id` حسب العقد الحالي.
- المالك يرى طلبات عقاراته فقط.
- يعرض المالك `tenant.governorate` من `users.governorate` سواء كان مقدم الطلب student أو tenant.
- يطلب الحجز لعقار معتمد ومتاح.
- كل انتقال قبول/رفض يتحقق من الملكية والحالة الحالية Pending.
- لا تضاف `move_in_date` قبل تأكيد Flutter؛ ولا يحول القبول العقار إلى rented تلقائيًا دون قرار منتج.

معايير الإغلاق:
- تمت إضافة Feature Tests للأدوار الثلاثة، الملكية، المحافظة، الفلاتر، Pagination، حالات الانتقال، الإلغاء، الطلبات غير المسموحة وعزل البيانات.
- تغطي الاختبارات منع الوصول لطلبات مستخدم أو مالك آخر. يظل اختبار التزامن الفعلي على محرك قاعدة الإنتاج مطلوبًا.

## Phase 5 — Database Notifications & FCM Push
**تم تنفيذ Database Notifications وFCM token lifecycle وFCM HTTP v1 sender في 2026-11-06؛ Backend CI ناجح، وتوصيل Push الفعلي ينتظر Firebase credentials واختبار جهاز.**

Database Notifications:
- استخدام Laravel Database Notifications القياسية.
- تنفيذ `GET /api/v1/notifications` مع unread_count وفلتر is_read والـ pagination.
- تنفيذ تعليم إشعار واحد كمقروء وتعليم الكل كمقروء.
- حصر كل Notification وعمليات القراءة في المستخدم المستلم.

الأحداث:
- booking_received للمالك.
- booking_approved وbooking_rejected لمقدم الطلب.
- booking_cancelled للمالك.
- property_approved وproperty_rejected للمالك.

FCM:
- إضافة جدول `user_fcm_tokens` متعدد الأجهزة؛ قيمة Token مشفرة و`token_hash` فريد لمنع التكرار ونقل الملكية عند انتقال التثبيت لحساب آخر.
- Login يقبل fcm_token اختياريًا، ويعيده فقط إذا أرسله العميل؛ Logout يحذف Token الجهاز المرسل فقط.
- إضافة FCM HTTP v1 sender يستخرج OAuth access token من Service Account ويخزن access token مؤقتًا؛ إرسال Push يتم عبر Queue.
- لا تزال إضافة Firebase credentials وتشغيل Queue Worker واختبار توصيل Push على أجهزة فعلية خارج اختبار Backend.

معايير الإغلاق:
- اختبارات إنشاء الإشعار عند الحدث الصحيح وعدم إنشائه عند فشل العملية.
- unread_count وis_read وقراءة الإشعار.
- منع الوصول إلى إشعارات الآخرين.
- حفظ وحذف FCM Token للجهاز الصحيح فقط.
- اختبار FCM credentials/Push على بيئة اختبار.

## Phase 6 — Reports & Engagement Extensions
**Property Reports, Manual Admin Flags and deduplicated Property Views implemented in 2026-11-06; Reviews and Deep Links remain pending.**
- Implemented user property reports, admin inbox filters, manual admin flags, status workflow, and resolution audit fields.
- Views use authenticated user_id + property_id as the identity key; the window defaults to 1440 minutes and is configurable via RENTO_VIEW_DEDUP_MINUTES.
- Reviews remain pending confirmation of eligible roles, confirmed-rental requirement, and moderation rules.
- Deep-link fallback remains pending final domain and app-link setup.
These features remain separate from Booking and do not affect its completion status.

## Phase 6 Verification — Property Reports — 2026-11-06
- GitHub Actions run **#123** completed successfully: **131 passed, 646 assertions, 0 failures**. [Run 42178703714](https://github.com/mazensabry2712/sms_ark/actions/runs/42178703714).
- CI verified the property_reports migration, requester role/ownership checks, approved-property restriction, admin inbox filtering, manual flags, status updates, and resolution audit fields.
- User-local verification reported on 2026-11-06 for Reports: **131 passed, 646 assertions, 0 failures**. Views deduplication has since been implemented; Reviews and Deep Links remain pending.
## Phase 7 — CMS & Advanced Roadmap
- Ads Tab وLegal Tips وAdmin controls.
- Viewing Appointments منفصلة عن Booking Requests.
- بقية DOC/12: الفلاتر المتقدمة، Roommate Matching، الفيديو، خريطة المنطقة، التقييمات المتقدمة، SaaS، والوسيط وفق قرارات المنتج.

## Current Verification Snapshot
- Current `main` baseline: commit `853b163efcfa0e936a87020c84ed7a01be086f4a`.
- Local verification reported by the developer on 2026-11-06: **96 passed, 444 assertions, 0 failures** (`php artisan test --compact`).
- GitHub Actions run **#114** for the same commit completed successfully: [Run 42171707496](https://github.com/mazensabry2712/sms_ark/actions/runs/42171707496).
- The two previous failures are resolved: profile tests now match the intentionally editable optional `governorate` field, and literal LIKE wildcard escaping is aligned with SQL `ESCAPE '!'`.
- This historical snapshot predates the Booking, Notifications, FCM, Reports, and Views implementations documented below; it is not the current verification status.

## Booking Verification — 2026-11-06
- Latest verified `main` before this documentation update: `0b023d39415facb8cdb3082ddfaa6a069184101e`.
- GitHub Actions run **#118** completed successfully: **110 passed, 520 assertions, 0 failures**. [Run 42174599079](https://github.com/mazensabry2712/sms_ark/actions/runs/42174599079).
- The successful CI run includes the Booking API, Booking feature tests, and the Postman collection changes already present on `main`.
- The user-local test suite has not yet been rerun against this Booking implementation. Real database-engine concurrency checks remain a release verification item beyond the SQLite CI run.

## Phase 5 Verification — 2026-11-06
- Added Feature Tests for notifications list/filter/unread count, read-one/read-all ownership, all six notification event types, optional FCM login/logout compatibility, token encryption/ownership transfer, and per-device logout.
- GitHub Actions run **#121** completed successfully: **122 passed, 591 assertions, 0 failures**. [Run 42177422274](https://github.com/mazensabry2712/sms_ark/actions/runs/42177422274).
- The successful CI run verifies migrations, Notification API access isolation, all six database notification triggers, optional Login/Logout FCM token compatibility, token encryption/ownership transfer, and device-specific logout.
- The user-local suite has not yet been rerun against this phase. Real-device Push delivery remains unverified until the client's Firebase Service Account is configured and a Queue Worker is running.

## Current Main Verification — 2026-11-06
- Backend code commit verified: `04d50e3ccbc8a7dec7076c423a8cccaefed6a0fe`.
- GitHub Actions run **#140** passed: **142 tests, 704 assertions, 0 failures**. [Run 42189506648](https://github.com/mazensabry2712/sms_ark/actions/runs/42189506648).
- This pass adds the Flutter password-change alias, standard API validation envelopes, canonical approved-property filtering, the `min_rooms` filter, owner-contact privacy regression tests, and Postman assertions for Booking, Notifications, FCM logout, and Reports.
- Commits after the verified backend code commit update documentation and the local Postman environment only. Local Herd/MySQL and real-device FCM delivery remain separate release checks.

## Quality Gates
Feature tests، Authorization لكل دور، validation للحقول الشرطية، حماية الملفات والبيانات، مراجعة أداء الاستعلامات، مراجعة API Contract مع Flutter، اختبار Postman، والتأكد من عدم تغيير سلوك Features قائمة.
