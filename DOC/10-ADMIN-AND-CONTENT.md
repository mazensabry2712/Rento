# 10. Admin & Content Management

## طريقة التنفيذ
يمكن استخدام Admin Package جاهز بدل بناء اللوحة يدويًا. لا توجد حزمة محددة معتمدة في هذا المستند. قبل الاختيار، تحقق من توافق Laravel 13 وPHP والترخيص والصيانة والاعتماديات وإمكانية حماية كل إجراء واختباره.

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
- عرض بيانات الحساب الضرورية فقط.
- فتح المستند من خلال مسار محمي.
- Approve / Reject مع سبب.
- تسجيل reviewer ووقت المراجعة والقرار.

## Bootstrap حساب الإدارة
يوجد AdminUserSeeder لإنشاء/تحديث حساب إداري من متغيرات البيئة، دون فتح تسجيل Admin للعامة. عيّن SMS_ARK_ADMIN_NAME وSMS_ARK_ADMIN_EMAIL وSMS_ARK_ADMIN_PASSWORD في .env، واختر كلمة مرور قوية لا تقل عن 12 حرفًا، ثم نفذ: php artisan db:seed --class=AdminUserSeeder. لا تضع بيانات الاعتماد في Git.

## حالة لوحة الإدارة
واجهات Admin API لمراجعة العقارات ومستندات الطلاب وإدارة المرافق موجودة. واجهة Admin Panel المرئية باستخدام Package لم تُثبّت بعد؛ اختيارها وتوصيلها بالـ APIs/Models خطوة منفصلة قبل تسليم لوحة إدارة جاهزة للمستخدم النهائي.

كل Admin routes محمية في Backend، وإخفاء الأزرار في واجهة Package ليس بديلًا عن Authorization.
## Property Reports API — Implemented 2026-11-06

Admin API currently supports:
- Paginated report inbox with optional status/property filters.
- Manual flags with no fabricated reporter; the authenticated admin is recorded as creator.
- Status changes to open / under_review / resolved / dismissed, with optional admin note.
- Resolution audit data (resolved_by_admin_id, resolved_at).
- Reporter identity is only returned from admin routes. No owner-facing report API exposes reporter details.

A visual Admin Panel is still a separate roadmap task; these endpoints do not claim that a dashboard UI has been built.