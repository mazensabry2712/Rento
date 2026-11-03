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
1. تثبيت PHP runtime وComposer وLaravel وإصدار قاعدة البيانات الفعلي.
2. مراجعة migrations والـ routes الحالية.
3. حسم هل المشروع API-only أم يحتاج صفحة Web للـ Deep Links.
4. اختيار Admin Dashboard.
5. اعتماد JSON response وAPI versioning.
6. مطابقة المستندات مع شاشات Flutter النهائية.

**Deliverable:** بيئة موثقة وعقد API أولي.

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
