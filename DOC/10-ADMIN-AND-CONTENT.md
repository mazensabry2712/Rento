# 10. Admin & Content Management

## طريقة التنفيذ
يمكن استخدام Admin Package جاهز بدل بناء اللوحة يدويًا. لا توجد حزمة محددة معتمدة في هذا المستند. قبل الاختيار، تحقق من توافق Laravel 13 وPHP والترخيص والصيانة والاعتماديات وإمكانية حماية كل إجراء واختباره.

## مهام الإدارة
- مراجعة مستندات الطلاب.
- مراجعة إعلانات العقارات الجديدة والتعديلات التي تحتاج مراجعة.
- Approve / Reject مع سبب.
- تغيير Availability وفق الصلاحية.
- إدارة المستخدمين والـ Lookup data والـ Amenities.
- البلاغات والإعلانات والنصائح القانونية وفق المراحل الموجودة أصلًا.

## مراجعة العقار
قائمة المراجعة تعرض: عنوان الإعلان، المالك، monthly_price، property_type، rooms_count، bathrooms_count، district، latitude/longitude، capacity وhousing_type لعقار الطلاب، الصور والمرافق والملاحظات وتاريخ الإرسال.

الإجراءات: Approve، Reject مع reason، فتح التفاصيل، وتسجيل admin_id وreviewed_at والقرار وسبب الرفض.
لا يقبل Backend is_approved أو approval_status من Flutter كعملية اعتماد.

## مراجعة مستند الطالب
- عرض بيانات الحساب الضرورية فقط.
- فتح المستند من خلال مسار محمي.
- Approve / Reject مع سبب.
- تسجيل reviewer ووقت المراجعة والقرار.

كل Admin routes محمية في Backend، وإخفاء الأزرار في واجهة Package ليس بديلًا عن Authorization.