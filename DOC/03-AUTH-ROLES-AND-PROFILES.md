# 3. Authentication, Roles, Profiles & Password Security

## الأدوار
الأدوار العامة: student وtenant وowner. admin دور داخلي ولا يقبل في Register.

## Sign Up — الحقول المشتركة
| Field | القاعدة |
|---|---|
| full_name | مطلوب |
| gender | male أو female |
| email | بريد صالح وفريد |
| phone | مطلوب ويخزن كنص |
| national_id | 14 رقمًا ويخزن مشفرًا |
| password | 8 أحرف على الأقل وبها حرف ورقم |
| password_confirmation | يطابق password |

**Student:** يضيف governorate وcollege من Dropdown، وverification_document صورة أو PDF.
**Tenant:** يضيف governorate من Dropdown فقط.
**Owner:** لا يرسل governorate أو college أو verification_document.

يمكن أن تكون خيارات Dropdown من Lookup APIs. تحافظ الشاشة على أسماء governorate وcollege؛ تحويل القيم إلى IDs يحتاج تحديث العقد وتنسيق Flutter.

## Login / Logout / Me
- POST /api/v1/auth/login: email وpassword وremember_me.
- POST /api/v1/auth/logout: إبطال التوكن الحالي.
- GET /api/v1/auth/me: بيانات الحساب العامة.
- يستخدم التطبيق Sanctum Bearer Token.
- لا ترجع كلمة المرور أو الرقم القومي الخام في استجابات عامة.

## Edit Profile
| الحقل | المفتاح | الصلاحية |
|---|---|---|
| الصورة الشخصية | avatar | رفع/استبدال |
| الاسم | full_name | تعديل |
| الهاتف | phone | تعديل |
| الرقم القومي | national_id | قراءة فقط |

Endpoints: GET/PATCH /api/v1/profile، وPOST /api/v1/profile/avatar لرفع الصورة.
- PATCH يقبل full_name وphone فقط.
- POST /profile/avatar يقبل ملف avatar باستخدام multipart/form-data.
- national_id لا يقبل في PATCH ولا يتغير من Profile API.
- يعرض لصاحب الحساب نفسه فقط وفق سياسة العرض؛ لا يظهر في قوائم المستخدمين.
- API يعيد avatar_url ولا يكشف مسار التخزين.
- لا يسمح بتغيير role أو email من هذا المسار.

## Change Password
Endpoint: POST /api/v1/auth/password/change.
Request: current_password، new_password، new_password_confirmation.
- يتحقق Backend من كلمة المرور الحالية.
- الجديدة 8 أحرف على الأقل وبها حرف ورقم.
- التأكيد يطابق الجديدة.
- لا يرجع Backend أي كلمة مرور.
- المقترح إبطال توكنات الأجهزة الأخرى والإبقاء على التوكن الحالي.
- تطبق Rate Limits لمحاولات الفشل.

## Forgot Password / OTP / Reset
- Forgot: POST /api/v1/auth/password/forgot مع email.
- Verify: POST /api/v1/auth/password/verify-otp مع email وotp_code (4 digits).
- Reset: POST /api/v1/auth/password/reset مع email وreset_token وnew_password وnew_password_confirmation.
- reset_token قصير العمر ويصدر فقط بعد نجاح OTP.
- سياسة التنفيذ الحالية: OTP صالح 5 دقائق، إعادة إرسال بعد 60 ثانية، بحد أقصى 5 محاولات.
- لا تكشف هل البريد مسجل، ويلزم SMTP صالح لإرسال الرسائل فعليًا.

## Student Verification
- مستند الطالب يحفظ في Private Storage.
- الحالات: pending / approved / rejected.
- تحفظ بيانات المراجع ووقت المراجعة وسبب الرفض.
- إعادة الرفع تعيد الحالة إلى pending.
- تحقق الطالب مستقل عن مراجعة العقار.

## صلاحيات مختصرة
| العملية | Student | Tenant | Owner | Admin |
|---|---:|---:|---:|---:|
| التسجيل بدوره | ✓ | ✓ | ✓ | — |
| تصفح العقارات | ✓ | ✓ | ✓ | ✓ |
| تعديل حقول ملفه المسموحة | ✓ | ✓ | ✓ | حسب الصلاحية |
| Change Password | ✓ | ✓ | ✓ | حسب الصلاحية |
| رفع مستند طالب | ✓ | — | — | مراجعة |
| إضافة عقار | — | — | ✓ | حسب الصلاحية |
| اعتماد عقار | — | — | — | ✓ |

كل قواعد التحقق والصلاحيات تنفذ على Backend، ولا يعتمد على Flutter validation وحده.