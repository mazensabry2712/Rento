# SMS Ark — توثيق المشروع

مرجع المنتج والـ Backend والربط مع Flutter. هذه الملفات تصف التصميم المستهدف ولا تعني أن الميزات منفذة بالفعل.

## الفهرس
- [01 — نظرة عامة](01-PROJECT-OVERVIEW.md)
- [02 — المتطلبات الوظيفية](02-FUNCTIONAL-REQUIREMENTS.md)
- [03 — الحسابات والصلاحيات](03-AUTH-ROLES-AND-PROFILES.md)
- [04 — إدارة الشقق](04-APARTMENTS-AND-LISTING-LIFECYCLE.md)
- [05 — البحث والخرائط](05-SEARCH-FILTERS-AND-MAPS.md)
- [06 — التفاعل والتقييمات](06-FAVORITES-REPORTS-VIEWS-REVIEWS.md)
- [07 — الإشعارات والمعاينات](07-NOTIFICATIONS-AND-VIEWINGS.md)
- [08 — تصميم قاعدة البيانات](08-DATABASE-DESIGN.md)
- [09 — عقد الـ API](09-API-CONTRACT.md)
- [10 — لوحة الإدارة والمحتوى](10-ADMIN-AND-CONTENT.md)
- [11 — الأمان والخصوصية](11-SECURITY-AND-PRIVACY.md)
- [12 — خارطة الميزات المتقدمة](12-ADVANCED-ROADMAP.md)
- [13 — القرارات والنقاط المفتوحة](13-DECISIONS-AND-OPEN-QUESTIONS.md)
- [14 — خطة التنفيذ](14-IMPLEMENTATION-PLAN.md)
- [15 — تكامل Flutter](15-FLUTTER-BACKEND-INTEGRATION.md)
- [16 — ملاحظات الاجتماعات](16-MEETING-NOTES.md)
- [17 — المصطلحات](17-GLOSSARY.md)

## حالة الريبو وقت إعداد الوثائق
- Repository: `mazensabry2712/sms_ark`
- Branch: `main`
- Framework: Laravel 13 وفق `composer.json`
- PHP constraint: `^8.3` في Composer
- Frontend client: Flutter
- Backend style المستهدف: REST JSON API
- المشروع كان Laravel Skeleton عند الفحص؛ هذه الوثائق خطة ومواصفات، وليست قائمة بميزات منفذة.

## طريقة قراءة الوثائق
- **MVP**: نسخة الإطلاق الأولى.
- **Advanced / Later**: ميزات مؤجلة.
- **Proposed**: اقتراح هندسي يحتاج اعتمادًا عند تأثيره على تجربة المنتج.
- **Open decision**: نقطة لم تحسمها الملاحظات.
- لا تجعل أي حقل Required قبل مطابقته مع شاشة Flutter واعتماد المنتج.
- افصل دائمًا حالة مراجعة الإعلان عن حالة توفر الشقة.

## المبدأ
نصمم قاعدة بيانات قابلة للتوسع، لكن ننفذ الـ MVP فقط في البداية. لا نضيف Dependencies أو تعقيدات معمارية قبل وجود احتياج واضح.
