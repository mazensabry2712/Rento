# 8. Database Design — Logical Schema

> التصميم التالي يطابق تفاصيل الشاشات المرسلة. وجوده في DOC لا يعني أن كل الجداول والأعمدة مطبقة في قاعدة البيانات الحالية.

## users
يحفظ حسابات student وtenant وowner، مع admin داخلي.

| العمود | المعنى |
|---|---|
| id | Primary key |
| full_name | الاسم بالكامل |
| role | student / tenant / owner / admin |
| gender | male / female |
| email | بريد فريد |
| phone | رقم الهاتف |
| national_id | رقم قومي مشفر |
| password | Password Hash |
| governorate | قيمة اختيار المحافظة للطالب والمستأجر |
| college | قيمة اختيار الكلية للطالب |
| avatar_path | مسار الصورة الشخصية |
| email_verified_at | وقت تأكيد البريد عند تفعيل الرحلة |
| timestamps | created_at / updated_at |

قواعد: لا يقبل admin في التسجيل العام؛ national_id مشفر ولا يقبل التعديل؛ avatar_path داخلي ويعاد avatar_url؛ governorate وcollege هما مفاتيح عقد الشاشة الحالي ويمكن تطبيعهما مستقبلًا إلى Lookup IDs مع تنسيق Flutter.

## student_profiles وuser_documents
يمكن إبقاء معلومات الطالب ومستنداته بجداول تابعة:
- student_profiles: user_id، college أو college_id، verification_status، verified_at، verified_by_admin_id، rejection_reason.
- user_documents: user_id، document_type، disk، storage_path، original_name، mime_type، size_bytes، review_status، reviewed_by_admin_id، reviewed_at، rejection_reason.
المستندات في private storage ولا تعرض كرابط عام.

## properties
يرتبط العقار بالمالك عبر user_id؛ Backend يستخرج القيمة من المستخدم المصادق عليه ولا يثق بقيمة العميل.

| العمود | المعنى |
|---|---|
| id | Primary key |
| user_id | FK إلى users.id |
| title | عنوان الإعلان |
| monthly_price | السعر الشهري EGP |
| rooms_count | عدد الغرف |
| bathrooms_count | عدد الحمامات |
| property_type | student أو tenant |
| district | الحي/الموقع النصي |
| notes | ملاحظات اختيارية |
| latitude | Latitude |
| longitude | Longitude |
| capacity | مطلوب لعقار student فقط |
| housing_type | boys أو girls لعقار student فقط |
| is_approved | Boolean، default false؛ true بعد موافقة الإدارة |
| rejection_reason | سبب الرفض |
| reviewed_by_admin_id | المسؤول الذي راجع العقار |
| reviewed_at | وقت المراجعة |
| approval_status | قيمة API مشتقة من is_approved وreviewed_at وrejection_reason |
| availability_status | available / rented |
| slug | رابط فريد عند تفعيل Deep Links |
| timestamps | created_at / updated_at |

is_approved هو حقل قاعدة البيانات الأساسي: true يعني Approved. عند false وreviewed_at فارغ تكون الحالة Pending؛ وعند false وreviewed_at موجود وrejection_reason موجود تكون Rejected. يعيد API approval_status كقيمة مشتقة (pending / approved / rejected). يعاد ضبط reviewed_at وrejection_reason عند إعادة الإرسال. لا تظهر Pending أو Rejected للعامة.

## property_photos
id، property_id، category (main/bedroom/bathroom/kitchen/elevator/other)، disk (local/private افتراضيًا)، storage_path، sort_order، is_cover، timestamps.
كل صورة مرتبطة بعقار واحد وفئة واحدة. لا يقبل API storage_path من Flutter. تظل الصور خاصة قبل الموافقة.

## amenities وamenity_property
- amenities: id، name_ar، name_en، icon، is_active.
- pivot: property_id، amenity_id، unique pair.

## password_resets
جدول مستهدف لإدارة OTP واستعادة كلمة المرور، ويمكن توسيعه لتأكيد البريد عند اعتماد رحلة Email Verification.
أعمدة مقترحة: id، email، purpose (password_reset أو email_verification)، otp_hash، expires_at، sent_at، attempts، verified_at، reset_token_hash، reset_token_expires_at، timestamps.

قواعد: Hash فقط للرموز، صلاحية ومحاولات وإعادة إرسال محدودة، ولا تكشف هل البريد مسجل. لا توجد شاشة مستقلة لتأكيد البريد ضمن الشاشات الحالية؛ purpose=email_verification اختياري عند اعتماد الرحلة.

حالة التنفيذ: تمت إضافة migration تنقل الجدول السابق password_reset_otps إلى password_resets وتضيف purpose بقيمة password_reset افتراضيًا، مع الاحتفاظ ببيانات OTP الموجودة. الـ API الحالي يستخدم otp_code حسب عقد Flutter.

## الجداول الأخرى
تبقى جداول Favorites وReports وViews وReviews وNotifications وAds وLegal Tips والمعاينات كما في المستندات 06 و07 و10 دون توسيع في هذا التحديث.

## العلاقات والقيود
- User 1—N Properties.
- Property 1—N PropertyPhotos.
- Property N—N Amenities.
- User 1—1 StudentProfile عند student.
- User 1—N UserDocuments.
- unique email.
- Foreign keys وindexes على user_id وis_approved وproperty_type وmonthly_price.
- capacity وhousing_type مطلوبان فقط عند property_type=student.
- rooms_count وbathrooms_count لا يقبلان السالب.
- latitude بين -90 و90 وlongitude بين -180 و180.
- استخدم transactions في إنشاء العقار مع الصور والمرافق وفي مراجعة الإعلان.