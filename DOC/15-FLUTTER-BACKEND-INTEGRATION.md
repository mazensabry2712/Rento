# 15. Flutter ↔ Backend Integration

## توزيع المسؤوليات

### Flutter
- عرض الشاشات والتنقل.
- إظهار/إخفاء كلمة المرور.
- OTP timer وحقول إدخال الكود.
- عرض Validation errors وحالات Loading/Error.
- حفظ Access Token في Secure Storage.
- فتح Deep Links والتنقل لتفاصيل الشقة.
- طلب صلاحيات الإشعارات وإرسال Device Token.

### Laravel Backend
- التحقق من البيانات والمصادقة والصلاحيات.
- قواعد الأدوار والتسجيل.
- تخزين الملفات والبيانات.
- مراجعة الإعلانات وحالاتها.
- البحث والفلاتر والترتيب والمشاهدات.
- إدارة المفضلة والبلاغات والتقييمات.
- إنشاء الإشعارات وإرسالها عبر القناة المعتمدة.

## Naming Convention
استخدم مفاتيح ثابتة بين الطرفين:
`full_name`, `gender`, `national_id`, `governorate_id`, `college_id`, `verification_document`, `beds_count`, `rooms_count`, `capacity`, `target_gender`, `approval_status`, `availability_status`.

لا تغير اسم الحقل بين الشاشات دون اتفاق.

## Uploads
- `multipart/form-data` للصور ومستند الطالب.
- صور الشقة ترسل مع category.
- Flutter لا يرسل storage_path كقيمة قابلة للتحكم.
- API يعيد URL مناسبًا للصورة العامة ورابطًا مؤقتًا/مقيدًا للمستند الخاص.
- اتفق هل الصور ترفع دفعة واحدة أم ملفًا ملفًا، وكيف يعالج التطبيق فشل جزء من الرفع.

## Authentication
- بعد Login/Register يعيد Backend token وبيانات المستخدم اللازمة.
- يرسل Flutter التوكن في Authorization Bearer.
- Logout يبطل التوكن الحالي.
- لا يستخدم Role المرسل من التطبيق كدليل صلاحية بعد المصادقة؛ الخادم يستخرج الدور من الحساب.

## Errors
- 401: تسجيل الدخول مطلوب.
- 403: لا توجد صلاحية.
- 404: المورد غير موجود/غير متاح.
- 409: تعارض حالة (إذا استخدم).
- 422: أخطاء Validation.
- 429: Rate limit.

لا تعرض Flutter Stack Trace للمستخدم.

## Environments
استخدم Base URL منفصلًا لـ local/development وstaging وproduction. لا تضع أسرار Firebase أو API keys في Git.

## Contract Changes
أي تغيير في أسماء الحقول أو أنواعها أو Required/Optional أو Status أو Pagination أو Upload response يجب أن يحدّث هذا المستند ويبلغ فريق Flutter قبل الدمج.
