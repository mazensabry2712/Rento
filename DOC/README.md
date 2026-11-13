# RENTO — Project Documentation

هذا المجلد هو المرجع الموحد لمتطلبات المنتج وشاشات Flutter وتصميم قاعدة البيانات وعقد Backend وخطة التنفيذ. وجود بند هنا لا يعني أنه منفذ في الكود.

## ملفات الشاشات والعقد
- [02 — Functional Requirements](02-FUNCTIONAL-REQUIREMENTS.md): تفاصيل Welcome وLogin وSign Up وPassword Management وEdit Profile وAdd Property.
- [03 — Accounts & Security](03-AUTH-ROLES-AND-PROFILES.md): قواعد الحسابات والملف الشخصي وكلمات المرور.
- [04 — Property Management](04-APARTMENTS-AND-LISTING-LIFECYCLE.md): نموذج إضافة العقار والمراجعة.
- [07 — Notifications & Bookings](07-NOTIFICATIONS-AND-VIEWINGS.md): عقد الإشعارات المرتبطة بالحجز وFCM والمعاينات المتقدمة.
- [08 — Database Design](08-DATABASE-DESIGN.md): الجداول والحقول المستهدفة.
- [09 — API Contract](09-API-CONTRACT.md): Endpoints وRequest/Response.
- [18 — Screen Field Mapping](18-SCREEN-FIELD-MAPPING.md): مرجع موحد لأسماء حقول Flutter وAPI وDB.
- [14 — Implementation Plan](14-IMPLEMENTATION-PLAN.md): مراحل التنفيذ وحالة التحقق والفجوات الحالية.

## فهرس المستندات
| الملف | المحتوى |
|---|---|
| [00](00-PHASE-0-FOUNDATION-AUDIT.md) | تقرير التأسيس وملحق الحالة الحالية |
| [01](01-PROJECT-OVERVIEW.md) | نظرة عامة على المنتج |
| [02](02-FUNCTIONAL-REQUIREMENTS.md) | المتطلبات الوظيفية والشاشات |
| [03](03-AUTH-ROLES-AND-PROFILES.md) | الحسابات والملف الشخصي والأمان |
| [04](04-APARTMENTS-AND-LISTING-LIFECYCLE.md) | إضافة العقار والمراجعة |
| [05](05-SEARCH-FILTERS-AND-MAPS.md) | البحث والفلاتر والخرائط |
| [06](06-FAVORITES-REPORTS-VIEWS-REVIEWS.md) | المفضلة والبلاغات والمشاهدات والتقييمات |
| [07](07-NOTIFICATIONS-AND-VIEWINGS.md) | الإشعارات والمعاينات |
| [08](08-DATABASE-DESIGN.md) | تصميم قاعدة البيانات |
| [09](09-API-CONTRACT.md) | REST API Contract |
| [10](10-ADMIN-AND-CONTENT.md) | لوحة الإدارة والمحتوى |
| [11](11-SECURITY-AND-PRIVACY.md) | الأمان والخصوصية |
| [12](12-ADVANCED-ROADMAP.md) | خارطة الميزات المتقدمة |
| [13](13-DECISIONS-AND-OPEN-QUESTIONS.md) | القرارات والنقاط المفتوحة |
| [14](14-IMPLEMENTATION-PLAN.md) | خطة التنفيذ والمراحل |
| [15](15-FLUTTER-BACKEND-INTEGRATION.md) | تكامل Flutter والـ Backend |
| [16](16-MEETING-NOTES.md) | ملاحظات الاجتماعات والشاشات |
| [17](17-GLOSSARY.md) | قاموس المصطلحات |
| [18](18-SCREEN-FIELD-MAPPING.md) | خريطة حقول الشاشات |

## Postman
- [Postman Collection](../postman/Rento-API.postman_collection.json): اختبار الـAPI المنفذ، دورة موافقة الحسابات والعقارات، مراجعة مستند الطالب، والحظر.
- [Local Environment](../postman/Rento-Local.postman_environment.json): إعدادات Postman المحلية؛ أدخل كلمة مرور Admin محليًا ولا ترفعها إلى Git.
- [Postman Guide](../postman/README.md): خطوات الاستيراد وترتيب الاختبارات وقراءة OTP محليًا.

## هوية المنتج
- [RENTO Brand Identity](22-BRAND-IDENTITY.md): الاسم الرسمي RENTO، أسماء الإعدادات والكلاسات والملفات، وخطوات ترحيل اسم المستودع والبيئة المحلية.

## المشروع
- Current technical repository path: `mazensabry2712/sms_ark` (repository rename is a separate infrastructure step)
- Branch: main
- Backend: Laravel 13
- Client: Flutter
- API: REST JSON تحت /api/v1
- الأدوار العامة: student وtenant وowner. Admin دور داخلي.

## قواعد العمل
1. الكود يحدد ما نُفذ، والـ DOC يحدد العقد المستهدف.
2. DOC/18 هو مرجع أسماء الحقول القياسية.
3. لا تغيّر key أو type أو Required/Optional أو enum دون تحديث التوثيق وإبلاغ Flutter.
4. لا تقبل role أو user_id أو is_approved من العميل لمنح صلاحية.
5. لا تخلط users.gender مع property_type أو housing_type.
6. لا تخلط approval_status مع availability_status.
7. يمكن استخدام Packages جاهزة بعد التأكد من توافقها مع Laravel 13 والترخيص والصيانة والأمان؛ تثبيتها وحده لا يعني اكتمال الميزة.
8. بقية مراحل المنتج تظل كما هي في المستندات 05 و06 و07 و12 و14؛ المتطلبات الجديدة للحجز والإشعارات وFCM موثقة كعقد مستهدف حتى تنفيذها واختبارها.
9. Booking Requests وNotifications وFCM ليست منفذة في Backend لمجرد توثيقها؛ راجع الحالة التنفيذية في DOC/14 وDOC/18.
10. قرارات Favorites المعتمدة: Owner مسموح له، وFavorite Response يعرض owner.full_name وowner.phone فقط.