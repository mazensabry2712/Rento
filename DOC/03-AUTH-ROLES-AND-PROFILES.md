# 3. Authentication, Roles & Profiles

## اختيار الدور
شاشة البداية تعرض Student / Tenant / Owner بقيم `student`, `tenant`, `owner`. يتحقق Backend من الدور، ولا يسمح بإنشاء Admin من التسجيل العام.

## الحقول المشتركة
| Field | Type | Validation |
|---|---|---|
| `full_name` | string | Required |
| `gender` | enum/string | `male` أو `female` |
| `email` | string | بريد صالح وفريد |
| `phone` | string | Required، يخزن كنص |
| `national_id` | string | 14 رقمًا، لا يعامل كعدد حسابي |
| `password` | string | 8 أحرف على الأقل ويحتوي حرفًا ورقمًا |
| `password_confirmation` | string | يطابق password |

## الحقول حسب الدور

### Student
- الحقول المشتركة.
- `governorate_id`: مطلوب حسب وصف الشاشة.
- `college_id`: مطلوب.
- `verification_document`: صورة أو PDF للمؤهل أو كارنيه الجامعة أو خطاب القبول.

### Tenant
- الحقول المشتركة.
- `governorate_id`: مطلوب حسب وصف الشاشة.
- لا توجد كلية أو مستند تحقق طالب في الوصف الحالي.

### Owner
- الحقول المشتركة.
- لا يوجد `governorate_id` في التسجيل وفق ملاحظة الميتنج.

يجب حسم ما إذا كانت محافظة Student/Tenant هي محل الإقامة أم المحافظة المرغوبة للبحث. بيانات العقار مستقلة في كل الأحوال.

## Login
المدخلات `email`, `password`, و`remember_me` اختياري Boolean. إظهار/إخفاء كلمة المرور سلوك واجهة. لا تعتبر قيمة remember_me وحدها سياسة أمان؛ اربطها بعمر التوكن/الجلسة.

## Forgot Password / OTP
1. طلب استعادة باستخدام البريد.
2. إصدار OTP مكوّن من 4 أرقام وإرساله للبريد المسجل.
3. التحقق من `otp_code`.
4. إصدار reset proof قصير العمر.
5. إرسال `new_password` و`new_password_confirmation`.
6. إبطال OTP بعد الاستخدام.

قيم أولية مقترحة تحتاج اعتمادًا: صلاحية 5 دقائق، إعادة إرسال بعد 60 ثانية، حد أقصى 5 محاولات. خزّن Hash للـ OTP، وطبق Rate Limiting. البريد `osoz@gmail.com` في الوصف مثال للشاشة وليس عنوانًا ثابتًا.

## Student Verification
الحالات المقترحة: `pending`, `approved`, `rejected`. احتفظ بمسار خاص للملف، ووقت الرفع، ومراجع الإدارة، وسبب الرفض. تحقق الطالب مستقل عن موافقة إعلان الشقة.

## Profile & Permissions
- لا يسمح بتغيير `role` من Profile API.
- تحديث البريد/الهاتف قد يحتاج إعادة تحقق.
- لا ترجع password أو OTP أو national ID الخام.
- Owner لا يحتاج محافظة في تسجيله، لكن عقاره له موقع مستقل.

## Role permissions
| العملية | Student | Tenant | Owner | Admin |
|---|---:|---:|---:|---:|
| البحث والعرض | ✓ | ✓ | ✓ | ✓ |
| المفضلة | ✓ | ✓ | ✓ | — |
| رفع شقة | — | — | ✓ | حسب الصلاحية |
| تعديل شقته | — | — | ✓ | ✓ |
| تغيير توفر شقته | — | — | ✓ | ✓ |
| الإبلاغ | ✓ | ✓ | ✓ | — |
| تقييم الشقة | يحتاج اعتمادًا | ✓ مبدئيًا | — | — |
| مراجعة الإعلانات | — | — | — | ✓ |
| إدارة البلاغات والمحتوى | — | — | — | ✓ |

النص الأساسي خص التقييم بالمستأجر؛ لذلك المقترح Tenant فقط في MVP حتى اعتماد أهلية الطالب.

## Validation
استخدم Form Requests. تحقق من college_id للطالب فقط، وgovernorate_id للطالب/المستأجر فقط، ونوع/حجم/محتوى الملفات. لا تعتمد على Flutter validation وحده.
