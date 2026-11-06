# 6. Favorites, Reports, Views, Reviews & Deep Links

## Favorites
- الأدوار المسموح لها باستخدام المفضلة: `student` و`tenant` و`owner`، مع اشتراط تسجيل الدخول واعتماد الحساب. دور `admin` غير مشمول.
- يمكن للمالك حفظ العقارات الأخرى في المفضلة مثل الطالب والمستأجر.
- علاقة فريدة لكل `user_id + property_id`، وتكرار الإضافة لا ينشئ سجلًا مكررًا.
- قائمة المفضلة تعرض بيانات العقار، وتقتصر بيانات المالك داخل هذه الاستجابة على `full_name` و`phone` فقط؛ لا تعرض `id` أو `email`.
- التعامل مع العقار المحذوف أو غير المعتمد في قائمة المفضلة دون أخطاء، مع السماح بإزالته من المفضلة حتى لو لم يعد ظاهرًا في القائمة العامة.

## Reports / Flags
مساران:
1. مستخدم يضغط Report على الشقة ويحدد سببًا مع وصف اختياري.
2. Admin يضيف شكوى/بلاغ يدويًا من لوحة الإدارة وفق ملاحظة الميتنج.

حقول مقترحة: apartment_id، reporter_id (nullable للبلاغ اليدوي)، created_by_admin_id، reason، description، status، admin_note، resolved_by_admin_id، resolved_at. حالات مقترحة: Open / Under Review / Resolved / Dismissed.

لا تكشف هوية المبلّغ للمالك افتراضيًا. ضع سياسة لمنع البلاغات المكررة أو المسيئة.

## Apartment Views — Implemented
- يعرض API حقل properties.views_count كما هو دون تغيير في Response.
- تفاصيل العقار الحالية تتطلب مستخدمًا مسجلًا وحسابه معتمدًا؛ لذلك مفتاح منع التكرار هو user_id + property_id.
- تسجل property_views صفًا واحدًا لكل مستخدم وعقار، مع last_viewed_at وقيد unique على الزوج property_id + user_id.
- أول فتح للتفاصيل يُحتسب. إعادة فتح العقار من المستخدم نفسه لا تزيد العداد خلال نافذة منع التكرار؛ بعد انتهاء النافذة تُحتسب مشاهدة جديدة ويُحدّث last_viewed_at.
- النافذة قابلة للضبط من SMS_ARK_VIEW_DEDUP_MINUTES، والافتراضي 1440 دقيقة (24 ساعة).
- لا يخزن التنفيذ عنوان IP أو Session ID؛ ويظل شكل استجابة تفاصيل العقار ومسارات API دون تغيير.

## Apartment Reviews
المتطلب الأساسي: المستأجر يقيّم الشقة ويكتب Review تظهر للمستأجرين.

حقول مقترحة: apartment_id، reviewer_id، rating، review_text، moderation_status، timestamps. مقياس 1–5 مقترح ويحتاج مطابقة Flutter.

قواعد تحتاج اعتمادًا:
- مراجعة واحدة لكل مستخدم لكل شقة.
- منع المالك من تقييم شقته.
- يفضل ربط المراجعة بتجربة إيجار مؤكدة عند توفر آلية حجز/إثبات لتقليل التقييمات الوهمية.
- MVP يقتصر على Tenant مبدئيًا؛ أهلية Student تحتاج قرارًا.
- تقييم المالك والإعلان ميزة متقدمة منفصلة.

## Deep Links
رابط مقترح: `https://<app-domain>/apartments/<slug>`.
- slug فريد ومستقر.
- يفتح التطبيق إذا كان مثبتًا، وإلا يفتح صفحة ويب احتياطية.
- شاشة التفاصيل تجلب البيانات من API.
- لا يعرض الرابط بيانات خاصة.
- إعلان غير معتمد أو محذوف يعرض حالة مناسبة ولا يكشف تفاصيل غير مصرح بها.
- Android App Links وiOS Universal Links تحتاج إعداد domain association عند تحديد الدومين النهائي.

## Ads Tab
تبويب الإعلانات منفصل عن إعلانات الشقق. يلزم حسم هل هي إعلانات تجارية، بانرات تديرها الإدارة، أم ترويج مدفوع من الملاك. في MVP يمكن إدارة وعرض محتوى إعلاني دون بوابة دفع.

## Reports / Flags — Implemented 2026-11-06

- User reports are accepted only for currently approved, published, non-archived properties.
- Requester roles: student, tenant, and owner. The backend derives reporter_id from the authenticated user.
- reason is free text (3–120 characters); description is optional (up to 2,000 characters). A fixed reason catalogue was not defined in the source requirements, so the API does not invent one.
- User reports start as open. The requester response does not expose the reporter identity.
- Admin inbox supports status and property filters, manual administrative flags, and status updates.
- Status values: open / under_review / resolved / dismissed.
- A manual admin flag has reporter_id = null and a backend-populated created_by_admin_id.
- Resolution/dismissal records resolved_by_admin_id and resolved_at. Moving a report back to open/under_review clears those resolution fields.
- Reporter identity is returned only by admin routes; no owner-facing report endpoint exists.
- Duplicate-report prevention remains intentionally unimplemented because its policy is not approved yet.

## Remaining Engagement Work

- Apartment Views deduplication is implemented with user_id + property_id and a configurable time window (1440 minutes by default).
- Apartment Reviews are not yet implemented. Student eligibility, confirmed-rental requirement, and moderation rules remain open.