# 10. Admin & Content Management

## طريقة التنفيذ — محسومة في 8 نوفمبر 2026
لوحة إدارة داخل Laravel باستخدام Blade shell صغير + Vite + TypeScript عادي، بدون Vue أو React أو Inertia أو Admin Package. واجهة الإدارة داخل resources/js/admin، وواجهات API الإدارية محمية بـ Sanctum ودور admin. تفاصيل التنفيذ في DOC/21-ADMIN-INTERFACE.md.

## مهام الإدارة
- مراجعة حسابات التسجيل الجديدة لكل الأدوار.
- اعتماد الحسابات pending أو إيقاف الحسابات blocked مع سبب.
- متابعة من سجل الدخول ومن لم يسجل؛ last_login_at يوضح آخر دخول ناجح.
- مراجعة مستندات الطلاب.
- مراجعة إعلانات العقارات الجديدة والتعديلات التي تحتاج مراجعة.
- Approve / Reject مع سبب.
- تغيير Availability وفق الصلاحية.
- إدارة المستخدمين والـ Lookup data والـ Amenities.
- متابعة البلاغات والإشارات اليدوية على العقارات عبر Admin API: GET /api/v1/admin/reports، POST /api/v1/admin/reports، PATCH /api/v1/admin/reports/{id}/status؛ مع فلترة الحالة والعقار وتسجيل قرار المعالجة.
- الإعلانات والنصائح القانونية وفق المراحل الموجودة أصلًا.

## إدارة حسابات المستخدمين
- الحالات: pending / approved / blocked.
- حسابات Register تبدأ pending ولا تحصل على Token.
- يمكن البحث والتصفية بالدور والحالة وآخر دخول.
- Approve يفعّل الحساب أو يعيد تفعيله.
- Block يتطلب سببًا ويحذف جميع Tokens فورًا.
- تسجل status_changed_by_admin_id وstatus_changed_at وblocked_reason.
- لا يسمح بإدارة حسابات Admin من هذه الواجهات.

## مراجعة العقار
الحالات: pending / approved / cancelled. قائمة المراجعة تعرض: عنوان الإعلان، المالك، monthly_price، property_type، rooms_count، bathrooms_count، district، latitude/longitude، capacity وhousing_type لعقار الطلاب، الصور والمرافق والملاحظات وتاريخ الإرسال.

الإجراءات: Approve، Cancel مع reason، فتح التفاصيل، وتسجيل admin_id وreviewed_at والقرار وسبب الرفض.
لا يقبل Backend is_approved أو approval_status من Flutter كعملية اعتماد.

## مراجعة مستند الطالب
- تعرض الصفحة بيانات الطالب الضرورية: الاسم، رقم المستخدم، البريد، الهاتف، النوع الاجتماعي، الكلية، المحافظة وحالة الحساب والتحقق الدراسي.
- تدعم البحث برقم المستند أو المستخدم أو الاسم أو البريد أو الهاتف أو الكلية أو اسم الملف.
- الفلاتر: حالة المستند، المحافظة، وفترة تاريخ الرفع؛ والملخص يعرض إجمالي المستندات والمعلقة والمعتمدة والمرفوضة.
- تظهر بيانات الملف الأصلي ونوعه وحجمه وتاريخ رفعه، مع سجل المراجع ووقت القرار وسبب الرفض.
- فتح المستند يتم بجلب الملف من مسار محمي مع Bearer Token، دون رابط تخزين عام، مع منع التخزين المؤقت للملف في المتصفح.
- Approve / Reject مسموحان للمستند المعلّق فقط؛ الرفض يتطلب سببًا من 3 إلى 2000 حرف.
- يتم تحديث حالة المستند وملف الطالب وتسجيل reviewer ووقت القرار داخل معاملة واحدة. تمنع إعادة مراجعة المستند بعد اتخاذ قرار نهائي.
- عند رفع مستند بديل يُنشأ سجل جديد بحالة pending، وتظل المستندات السابقة محفوظة كسجل مراجعة؛ لذلك تعرض الصفحة حالة المستند وحالة تحقق ملف الطالب كلٌّ على حدة.

## Bootstrap حساب الإدارة
يوجد AdminUserSeeder لإنشاء/تحديث حساب إداري من متغيرات البيئة، دون فتح تسجيل Admin للعامة. عيّن RENTO_ADMIN_NAME وRENTO_ADMIN_EMAIL وRENTO_ADMIN_PASSWORD في .env، واختر كلمة مرور قوية لا تقل عن 12 حرفًا، ثم نفذ: php artisan db:seed --class=AdminUserSeeder. لا تضع بيانات الاعتماد في Git.

## حالة لوحة الإدارة — محدّثة 8 نوفمبر 2026
الواجهة المرئية موحّدة ومتصلة بالـ APIs، وتشمل نظرة عامة، المستخدمين، العقارات وصورها وحالات التوافر، الحجوزات، مستندات الطلاب، البلاغات، المرافق، العمولات والعروض، الإعلانات والنصائح القانونية، وسجل نشاط الإدارة.

تمت إضافة إدارة للعمولة بالجنيه المصري EGP، نسبة أو مبلغ ثابت، أساس الحساب والتكرار والطرف المتحمل، مع حملة إطلاق افتراضية بخصم 100% على العمولة لكل المستخدمين. إعداد العمولة الأساسية يبدأ غير مفعّل وبقيمة صفر حتى يحدد المشرف القيمة وشروطها.

الحاسبة تعرض قيمة العمولة والخصم فقط. لا تنشأ مطالبة مالية ولا تحصيل بسبب قبول Booking؛ يلزم إثبات إتمام الإيجار واعتماد وسيلة التحصيل أولًا. مراجعات Reviews لا تزال غير مفعّلة لعدم اعتماد سياسة الأهلية والمراجعة.

كل Admin API routes محمية في Backend. سجل النشاط يحتفظ بعمليات الكتابة الإدارية الناجحة دون حفظ كلمات المرور أو التوكنات أو محتويات الطلبات.
## Property Reports API — Implemented 2026-11-06

Admin API currently supports:
- Paginated report inbox with optional status/property filters.
- Manual flags with no fabricated reporter; the authenticated admin is recorded as creator.
- Status changes to open / under_review / resolved / dismissed, with optional admin note.
- Resolution audit data (resolved_by_admin_id, resolved_at).
- Reporter identity is only returned from admin routes. No owner-facing report API exposes reporter details.

The visual Admin Panel is now implemented in the Laravel application. See DOC/21-ADMIN-INTERFACE.md for the current modules and safe production rollout.