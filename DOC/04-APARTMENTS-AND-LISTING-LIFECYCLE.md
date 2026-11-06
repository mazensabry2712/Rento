# 4. Property Management — Add Property & Approval

## صلاحية إضافة العقار
إضافة العقار متاحة لحساب Owner فقط. يستخرج Backend المالك من التوكن المصادق عليه ولا يقبل user_id من العميل.

رسالة أعلى شاشة Add Property:
«لن يظهر للطلاب/المستأجرين قبل الموافقة».

## نموذج Add Property — الحقول المشتركة
| حقل Flutter | المفتاح القياسي | القاعدة |
|---|---|---|
| عنوان الإعلان | title | مطلوب |
| السعر الشهري | monthly_price | رقم موجب بالجنيه المصري |
| عدد الغرف | rooms_count | عدد صحيح غير سالب؛ حد الاستوديو يحتاج تأكيدًا |
| عدد الحمامات | bathrooms_count | عدد صحيح غير سالب |
| نوع العقار | property_type | student أو tenant |
| الحي | district | نص الموقع/الحي |
| الملاحظات | notes | اختياري |
| اختيار الموقع | latitude وlongitude | إحداثيات رقمية |

location_map عنصر واجهة فقط؛ لا يرسل Flutter كائن خريطة، بل يرسل latitude وlongitude. district هو النص المطلوب في الشاشة. لا تضف address كحقل إلزامي دون وجوده في التصميم.

## حقول عقار الطلاب فقط
عندما property_type = student:
- capacity: عدد صحيح موجب ومطلوب.
- housing_type: boys أو girls ومطلوب.

عندما property_type = tenant لا تطلب الحقلين ولا تستخدمهما. يتحقق Backend من عدم وجود بيانات شرطية غير متوافقة.

## خطوات النموذج وحالة الإعلان
- زر Next ينقل إلى الخطوة التالية ولا يعتمد الإعلان.
- ينشئ Backend الإعلان بحالة status=pending، لكن يظل خارج قائمة مراجعة الإدارة طالما submitted_at فارغ.
- عند ضغط المالك على Submit يسجل Backend submitted_at، ويصبح الإعلان Pending جاهزًا لمراجعة الإدارة.
- لا يظهر الإعلان للعامة قبل status=approved.
- لا تستخدم draft أو rejected كقيم status في عقد API.

## الصور والمرافق
تظل متطلبات الصور والمرافق الموجودة ضمن المشروع كما هي:
- صور متعددة لكل عقار، مرتبطة بعقار واحد وفئة واحدة.
- الفئات: main، bedroom، bathroom، kitchen، elevator، other.
- الصور تدعم sort_order وis_cover.
- رفع الملفات multipart؛ لا يرسل العميل storage_path.
- تحفظ صور العقارات على private storage ولا تستخدم public disk قبل الموافقة.
- روابط المالك والإدارة تمر عبر endpoints محمية؛ الرابط العام لا يعرض الصورة إلا إذا كان العقار معتمدًا.
- Amenities منظمة بعلاقة Many-to-Many.

## نموذج بيانات العقار
جدول properties يرتبط بالمالك عبر user_id. الحقول تشمل بيانات العقار، status، submitted_at، cancellation_reason، cancelled_at، cancelled_by_user_id، reviewed_by_admin_id، reviewed_at، availability_status، slug وtimestamps. يحتفظ is_approved كحقل توافق داخلي مع منطق الصور القديم، لكن status هو الحقل الأساسي الذي يجب أن يعتمد عليه Flutter.

## دورة المراجعة
- is_approved حقل Boolean في قاعدة البيانات؛ true يعني Approved.
- عند is_approved=false وreviewed_at فارغ تكون الحالة Pending.
- عند is_approved=false وreviewed_at موجود وrejection_reason موجود تكون الحالة Rejected.
- يعيد API approval_status كقيمة مشتقة: pending / approved / rejected.
- عند إعادة إرسال إعلان مرفوض، يصفر Backend reviewed_at وrejection_reason ويعيد is_approved=false.
- لا يستطيع المالك اعتماد إعلانه.
- Availability مستقلة عن الموافقة، وقيمها available / rented.
- Availability لا تظهر في نموذج الإضافة الأول.
- بعد موافقة الإدارة يمكن للمالك أو الإدارة تغيير التوفر وفق الصلاحية.

## التعديل والحذف
- المالك يعدل عقاراته فقط.
- تعديل البيانات الجوهرية لعقار منشور قد يعيده للمراجعة وفق سياسة يعتمدها المنتج.
- يفضل الاحتفاظ بسجل تدقيق لقرارات الإدارة والتغييرات.
- تبقى سياسة Soft Delete/Archive حسب قرار المنتج.

## بيانات المالك في Property Response
شاشة تفاصيل العقار تحتاج رقم هاتف المالك لتفعيل الاتصال وWhatsApp. عقد الاستجابة المستهدف داخل `owner`:
- `id`
- `full_name`
- `phone`

لا تعرض البريد الإلكتروني في استجابة تفاصيل العقار. يجب تحميل علاقة `owner` في Endpoint التفاصيل قبل تحويل العقار إلى `PropertyResource`.

**حالة التنفيذ عند مراجعة main:** `GET /api/v1/properties/{id}` يحمّل علاقة `owner`، و`PropertyResource` يعيد `phone` بالفعل، لكنه يعيد أيضًا `email`؛ لذلك يظل حذف البريد الإلكتروني من هذا الـ Resource بندًا أمنيًا مطلوبًا. مسارات قائمة البحث لا تحمّل علاقة المالك حاليًا، وبالتالي لا تفترض أن بطاقة القائمة تحتوي بيانات المالك.
