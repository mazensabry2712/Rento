# 14. Implementation Plan

## طريقة العمل
- التطوير على main.
- مرجع أسماء الحقول: DOC/18.
- عقد API: DOC/09.
- Packages مسموحة بعد مراجعة توافقها وترخيصها وصيانتها.
- لا تعتبر الميزة مكتملة بمجرد تثبيت Package أو إنشاء Route.
- كل Feature تحتاج Validation وAuthorization واختبارات.
- المراحل الأخرى تظل كما هي ولا تتوسع بهذا التحديث.

## Phase 0 — Foundation Audit
التقرير التاريخي في 00-PHASE-0-FOUNDATION-AUDIT.md، مع ملحق يصف التقدم الذي حدث بعده.

## Phase 1 — Accounts, Profiles & Security
- Role Selection: student / tenant / owner.
- التسجيل حسب الدور وحقوله المحددة.
- Login/logout/me وSanctum.
- Forgot Password OTP وReset.
- Change Password باستخدام current_password.
- Edit Profile: avatar وfull_name وphone؛ national_id readonly.
- رفع ومراجعة مستند الطالب.
- Dropdown data للمحافظة والكلية.
- SMTP فعلي لاختبار وصول OTP.

معايير الإغلاق:
- Validation حسب الدور.
- عدم تغيير national_id أو role.
- اختبار avatar والمستند الخاص.
- اختبار OTP expiry/resend/attempts/reset.
- اختبار Change Password والتوكنات.
- مطابقة Flutter Contract.

## Phase 2 — Property Management
- properties schema وعلاقات المالك.
- Owner-only create/update/delete.
- Add Property: title, monthly_price, rooms_count, bathrooms_count, property_type, district, notes, latitude, longitude.
- Student only: capacity وhousing_type.
- الصور والمرافق.
- Draft وSubmit.
- Pending / Approved / Rejected.
- is_approved Boolean في جدول properties، وapproval_status قيمة API مشتقة من بيانات المراجعة.
- Admin Package مناسب أو لوحة خفيفة.
- Availability مستقلة عن Approval ولا تظهر في نموذج الإضافة الأول.

معايير الإغلاق:
- منع غير المالك من الإضافة.
- منع تعديل عقار الغير.
- التحقق من الحقول الشرطية للطالب.
- منع ظهور Pending/Rejected للعامة.
- الإدارة وحدها تعتمد العقار.
- اختبارات الصور والمرافق والمراجعة والتوفر.

## Phase 1 & Phase 2 — Implementation Status (2026-11-04)
تم تنفيذ Backend APIs الأساسية للحسابات والملف وكلمة المرور والتحقق من الطالب، وإدارة العقارات والصور والمرافق والمراجعة. CI على GitHub نجح بنتيجة 52 tests و270 assertions في آخر تشغيل تم التحقق منه.

المتبقي قبل اعتبار التسليم جاهزًا على بيئة التشغيل: تشغيل migrations على قاعدة البيئة المستهدفة، ضبط SMTP، تعيين بيانات Admin عبر متغيرات البيئة وتشغيل AdminUserSeeder، تنفيذ storage:link لصورة الملف الشخصي، وتنفيذ واجهة Admin Panel Package. راجع DOC/10 وDOC/11.

## Phase 3 — Search & Discovery
تبقى كما هي: قائمة العقارات المعتمدة، البحث والفلاتر، Sorting، Pagination، التفاصيل والخريطة والروابط حسب الخطة.

## Phase 4 — Engagement
تبقى كما هي: Favorites، Reports، Manual Admin Flags، Views مع deduplication، Reviews وDeep-link fallback.

## Phase 5 — Notifications & CMS
تبقى كما هي: Database/Push Notifications، Ads Tab، Legal Tips، Admin controls.

## Phase 6 — Advanced Roadmap
تبقى كما هي في DOC/12: المعاينات، الفلاتر المتقدمة، Roommate Matching، الفيديو، خريطة المنطقة، التقييمات المتقدمة، SaaS، والوسيط وفق قرار المنتج.

## Quality Gates
Feature tests، authorization لكل دور، validation للحقول الشرطية، حماية الملفات، مراجعة الأداء، مراجعة API Contract مع Flutter، والتحقق من Package قبل اعتمادها.