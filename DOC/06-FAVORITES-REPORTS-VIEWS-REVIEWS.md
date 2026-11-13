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
- النافذة قابلة للضبط من RENTO_VIEW_DEDUP_MINUTES، والافتراضي 1440 دقيقة (24 ساعة).
- لا يخزن التنفيذ عنوان IP أو Session ID؛ ويظل شكل استجابة تفاصيل العقار ومسارات API دون تغيير.

## Apartment Reviews — Implemented 2026-11-08

- الأدوار المسموح لها بالتقييم: `student` و`tenant` فقط، مع Bearer Token وحساب معتمد.
- لا يستطيع المالك تقييم عقاره، ولا يمكن تقييم عقار غير معتمد أو مؤرشف.
- أهلية التقييم تبدأ بعد قبول المالك لطلب الحجز (`bookings.status=approved`). هذا يثبت قبول الطلب فقط ولا يدّعي إثبات اكتمال مدة الإيجار؛ عند إضافة دورة إتمام إيجار مؤكدة يمكن تشديد شرط الأهلية دون تغيير شكل Review API.
- تقييم واحد لكل مستخدم لكل عقار، ويجب أن يكون مرتبطًا بحجز يخص المستخدم نفسه. قيد Unique في قاعدة البيانات يحمي من التكرار.
- `rating` عدد صحيح من 1 إلى 5، و`comment` اختياري حتى 2,000 حرف.
- التقييم الجديد يبدأ `pending` ولا يظهر للعامة قبل موافقة الإدارة. الحالات: `pending` / `approved` / `rejected`.
- متوسط التقييم والعدد في العقار يحسبان من التقييمات `approved` فقط.
- لا يوجد تعديل أو حذف ذاتي للتقييم في MVP؛ قرارات الاعتماد والرفض تسجل المشرف ووقت المراجعة، والرفض يتطلب سببًا.
- لا يوجد تقييم مستقل للمالك أو الإعلان في MVP.

### API
- `GET /api/v1/properties/{property}/reviews` — قائمة التقييمات المنشورة مع `summary.average` و`summary.count` وPagination.
- `GET /api/v1/bookings/{booking}/review` — أهلية مقدم الطلب وحالة تقييمه الحالي للعقار.
- `POST /api/v1/bookings/{booking}/review` — إرسال تقييم مرتبط بحجز مقبول.
- Admin: `GET /api/v1/admin/reviews`, `GET /api/v1/admin/reviews/{id}`, `POST /api/v1/admin/reviews/{id}/approve`, `POST /api/v1/admin/reviews/{id}/reject`.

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
- Admin inbox supports global status summaries, filters by status/property/governorate/date, and search across report/property/reporter/owner details and report text.
- Admin details endpoint returns the property, owner, reporter contact, report description, admin note and resolution audit context.
- Status values: open / under_review / resolved / dismissed.
- A manual admin flag has reporter_id = null and a backend-populated created_by_admin_id.
- Resolution/dismissal records resolved_by_admin_id and resolved_at. Moving a report back to open/under_review clears those resolution fields.
- Reporter identity and contact details are returned only by admin routes; no owner-facing report endpoint exists.
- Duplicate-report prevention remains intentionally unimplemented because its policy is not approved yet.

## Remaining Engagement Work

- Apartment Views deduplication is implemented with user_id + property_id and a configurable time window (1440 minutes by default).
- Apartment Reviews are implemented: one review per student/tenant per property after an owner-approved booking, pending moderation, and public visibility only after admin approval. The approved-booking condition records owner acceptance; it does not verify completion of the rental term. A verified lease-completion requirement remains a future policy decision.