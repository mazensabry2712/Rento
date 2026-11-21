# 3. Authentication, Roles, Profiles & Password Security

## الأدوار
الأدوار العامة: student وtenant وowner وbroker. دور broker يستخدم نفس صلاحيات owner في إدارة العقارات ورفع الصور وتغيير التوفر وإدارة طلبات الإيجار واستخدام المفضلة والبلاغات؛ يظل نوع الحساب broker لتمييزه في الإدارة. admin دور داخلي ولا يقبل في Register.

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
**Owner / Broker:** لا يرسل governorate أو college أو verification_document؛ وحقول التسجيل والصلاحيات الخاصة بإدارة العقار متطابقة بين الدورين.

يمكن أن تكون خيارات Dropdown من Lookup APIs. تحافظ الشاشة على أسماء governorate وcollege؛ تحويل القيم إلى IDs يحتاج تحديث العقد وتنسيق Flutter.

## دورة حالة الحساب Account Status
كل مستخدم جديد من الأدوار student وtenant وowner وbroker يبدأ بحالة users.status = pending. لا يصدر Register أي Bearer Token قبل موافقة الإدارة.

القيم المسموحة:
- pending: الحساب ينتظر مراجعة الإدارة ولا يسمح له بتسجيل الدخول.
- approved: الحساب معتمد ويسمح له باستخدام التطبيق.
- blocked: الحساب موقوف ولا يسمح له بتسجيل الدخول.

Login يقبل الحسابات approved فقط. الحساب pending يرجع HTTP 403 مع code=account_pending، والحساب blocked يرجع HTTP 403 مع code=account_blocked. جميع المسارات المحمية تتحقق من حالة الحساب أيضًا، لذلك لا تعمل Tokens القديمة بعد إيقاف الحساب. عند Block تُحذف كل Tokens الخاصة بالمستخدم.

يسجل last_login_at وقت آخر تسجيل دخول ناجح؛ NULL تعني أن الحساب لم يسجل دخولًا ناجحًا بعد. تحفظ status_changed_by_admin_id وstatus_changed_at وblocked_reason لمعرفة من غيّر الحالة ومتى وسبب الإيقاف.

الإدارة تتحكم في الحالات من:
- GET /api/v1/admin/users?status=pending|approved|blocked|all
- GET /api/v1/admin/users/{id}
- POST /api/v1/admin/users/{id}/approve
- POST /api/v1/admin/users/{id}/block مع reason مطلوب.

## Login / Logout / Me
- POST /api/v1/auth/register: ينشئ الحساب pending ولا يصدر token.
- POST /api/v1/auth/login: email وpassword وremember_me؛ الدخول متاح للحساب approved فقط.
- عقد FCM المستهدف: يرسل Flutter `fcm_token` اختياريًا مع Login؛ يحفظ Backend Token الجهاز ويرجعه داخل `data.fcm_token` عند إرساله.
- POST /api/v1/auth/logout: يرسل Flutter `fcm_token` الخاص بالجهاز الحالي؛ يحذف Backend هذا Token المرتبط بالمستخدم ثم يبطل Sanctum Token الحالي. لا تحذف Tokens الأجهزة الأخرى.
- GET /api/v1/auth/me: بيانات الحساب العامة.
- يستخدم التطبيق Sanctum Bearer Token بعد موافقة الإدارة.
- لا ترجع كلمة المرور أو الرقم القومي الخام أو FCM Tokens الخاصة بأجهزة أخرى في استجابات عامة.
- ترحّل الحسابات الموجودة قبل إضافة status إلى approved للحفاظ على إمكانية دخولها؛ AdminUserSeeder ينشئ الإدارة بحالة approved.

**حالة التنفيذ:** دعم `fcm_token` في Login وLogout وتخزين Tokens لكل جهاز متطلب مستهدف في الخطة، وليس ضمن الـ AuthController الحالي حتى تاريخ آخر مراجعة للكود.

## Edit Profile
| الحقل | المفتاح | الصلاحية |
|---|---|---|
| الصورة الشخصية | avatar | رفع/استبدال |
| الاسم | full_name | تعديل |
| الهاتف | phone | تعديل |
| المحافظة | governorate | تعديل اختياري إذا أرسلتها Flutter |
| الرقم القومي | national_id | قراءة فقط |

Endpoints: GET/PATCH /api/v1/profile، وPOST /api/v1/profile/avatar لرفع الصورة.
- PATCH يقبل full_name وphone، وgovernorate اختيارية (nullable، string بحد أقصى 100 حرف) عند إرسالها من Flutter.
- POST /profile/avatar يقبل ملف avatar باستخدام multipart/form-data.
- national_id لا يقبل في PATCH ولا يتغير من Profile API.
- يعرض لصاحب الحساب نفسه فقط وفق سياسة العرض؛ لا يظهر في قوائم المستخدمين.
- API يعيد avatar_url ولا يكشف مسار التخزين.
- لا يسمح بتغيير role أو email من هذا المسار.

## Change Password
Endpoint الحالي في Backend: POST /api/v1/auth/password/change.
ملف العميل أفاد أن Flutter يستخدم POST /api/v1/profile/change-password؛ لذلك يضاف Alias متوافق لهذا المسار مع الإبقاء على المسار الحالي لتجنب كسر أي عميل قديم.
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
| العملية | Student | Tenant | Owner | Broker | Admin |
|---|---:|---:|---:|---:|---:|
| التسجيل بدوره | ✓ | ✓ | ✓ | ✓ | — |
| تصفح العقارات | ✓ | ✓ | ✓ | ✓ | ✓ |
| عرض غرف وسراير العقار المنشور | ✓ (حسب نوع السكن) | ✓ (الشقق العادية فقط) | ✓ (العقارات العامة أو عقاراته) | ✓ (العقارات العامة أو عقاراته) | حسب الصلاحية |
| تعديل حقول ملفه المسموحة | ✓ | ✓ | ✓ | ✓ | حسب الصلاحية |
| Change Password | ✓ | ✓ | ✓ | ✓ | حسب الصلاحية |
| رفع مستند طالب | ✓ | — | — | — | مراجعة |
| إضافة/إدارة عقار وصوره وتوفره | — | — | ✓ | ✓ | حسب الصلاحية |
| إرسال/استقبال طلبات الإيجار بصفته مالكًا | — | — | ✓ | ✓ | حسب الصلاحية |
| اعتماد عقار | — | — | — | — | ✓ |

كل قواعد التحقق والصلاحيات تنفذ على Backend، ولا يعتمد على Flutter validation وحده.