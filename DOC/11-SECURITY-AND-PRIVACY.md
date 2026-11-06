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

## Booking Authorization
- مقدم الطلب يجب أن يكون المستخدم المصادق عليه بدور student أو tenant؛ Backend يحدد `tenant_id` من التوكن.
- المالك لا يرى إلا Bookings المرتبطة بعقارات يملكها.
- قبول/رفض الطلب يتحقق من ملكية العقار ومن أن الحالة ما زالت pending.
- مقدم الطلب لا يقرأ أو يلغي طلب مستخدم آخر.
- المحافظة التي يراها المالك تُقرأ من User المرتبط بالطلب؛ لا يثق Backend في governorate مرسلة ضمن Booking Request.
- لا تسمح بتعديل الحالات النهائية أو تكرار الانتقال من pending دون قواعد واضحة.

## Notifications Privacy
- كل استعلام Notification محصور في المستخدم المصادق عليه.
- لا يمكن قراءة أو تعليم إشعار مستخدم آخر كمقروء.
- يحدد Backend المستلم من Booking أو Property event، ولا يقبل recipient user_id من Flutter.
- لا تتضمن بيانات Notification الرقم القومي أو بيانات حساسة غير لازمة.

## FCM Tokens
- تعامل مع `fcm_token` باعتباره معرف جهاز حساسًا؛ لا تطبعه في Logs ولا تعرض Tokens أجهزة أخرى في API.
- اربط Token بالمستخدم المصادق عليه فقط.
- Logout يحذف Token المرسل الخاص بالمستخدم الحالي، ولا يحذف جميع أجهزته.
- لا تضع Firebase service-account credentials في Flutter أو Repository؛ تحفظ في بيئة Backend آمنة.

## Owner Contact Data
- يسمح بعرض `owner.phone` في تفاصيل العقار وفق متطلب شاشة الاتصال.
- لا تعرض البريد الإلكتروني في الاستجابات العامة/الموجهة للتواصل مع المالك دون حاجة منتجية صريحة.
- Favorite Response يظل أضيق: `owner.full_name` و`owner.phone` فقط، دون `id` أو `email`.
