# 11. Security & Privacy

## Authentication
- Sanctum Bearer tokens.
- حفظ التوكن في Flutter Secure Storage.
- Rate limits على login وOTP وChange Password والرفع.
- منع التسجيل العام بدور admin.

## National ID
- 14 رقمًا ويخزن مشفرًا.
- غير قابل للتعديل من Edit Profile.
- يعرض لصاحب الحساب فقط بوضع readonly إذا سمحت سياسة العرض.
- لا يظهر في قوائم المستخدمين أو البحث.
- لا يسجل في Logs أو Analytics.

## Avatar
- تحقق من MIME الفعلي والحجم.
- اسم ملف عشوائي.
- لا تقبل avatar_path أو storage_path من العميل.
- يعاد avatar_url فقط.
- رفع الصورة يتم عبر POST /api/v1/profile/avatar، وتستبدل الصورة القديمة بعد نجاح التخزين.
- امنع الملفات التنفيذية أو HTML المتخفية كصور.

## Passwords and OTP
- تخزين كلمات المرور باستخدام hashing آمن.
- تحقق current_password في Change Password.
- الجديدة 8 أحرف على الأقل وبها حرف ورقم.
- OTP وreset_token يخزنان Hash فقط، بوقت انتهاء ومحاولات وإعادة إرسال محدودة.
- لا تكشف هل البريد مسجل.
- لا تسجل كلمات المرور أو الرموز أو reset tokens.

## Student Documents
- private storage.
- تحقق من MIME والحجم والمحتوى.
- وصول الإدارة المصرح لها فقط.
- لا تعرض رابطًا عامًا.

## Property Ownership and Approval
- user_id يملؤه Backend من التوكن.
- كل Owner API تتحقق من الملكية.
- المالك لا يعتمد عقاره بنفسه.
- Pending وRejected لا يظهران للعامة.
- لا يقبل العميل تغيير approval_status أو is_approved.
- سجل قرارات الإدارة.

## API and Upload Safety
- Validation server-side.
- تحقق latitude/longitude.
- capacity وhousing_type لعقار student فقط.
- رفع صور العقارات عبر multipart إلى private storage.
- صور العقار غير المعتمد لا تعرض عبر مسار عام؛ المالك صاحب العقار والإدارة فقط يستطيعان معاينتها عبر مسارات محمية.
- بعد الموافقة فقط يصبح رابط الصورة العام متاحًا.
- HTTPS خارج بيئة localhost.