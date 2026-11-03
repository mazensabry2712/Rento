# 18. Screen Field Mapping — Flutter / API / Database

هذا الملف هو المرجع الموحد لأسماء الحقول في الشاشات الحالية. أي تغيير يجب أن يحدث هنا وفي DOC/09 مع إبلاغ فريق Flutter.

## 1. User Roles
القيم المسموحة: student، tenant، owner. admin غير مسموح في Register.

## 2. Login
| UI | API key | Type |
|---|---|---|
| البريد | email | string/email |
| كلمة المرور | password | string |
| تذكرني | remember_me | boolean |

## 3. Registration
Common fields: full_name، gender (male/female)، email، phone، national_id (14 digits)، password، password_confirmation.
Student only: governorate، college، verification_document.
Tenant only: governorate.
Owner: لا حقول إضافية.

بعد نجاح Register يعود المستخدم بحالة status=pending دون token. على Flutter عرض شاشة «طلبك قيد المراجعة». Login لا ينجح إلا عندما status=approved؛ pending وblocked يرجعان 403 مع code ثابت لكل حالة.

## 4. Password Management
| Screen | API keys |
|---|---|
| Forgot Password | email |
| Verify OTP | email, otp_code |
| Reset Password | email, reset_token, new_password, new_password_confirmation |
| Change Password | current_password, new_password, new_password_confirmation |

OTP أربعة أرقام. الصلاحية المستهدفة 5 دقائق، وإعادة الإرسال بعد 60 ثانية. 00:56 مثال وقت متبقٍ في UI. كلمة المرور الجديدة 8 أحرف على الأقل وبها حرف ورقم.

## 5. Edit Profile
| UI | API key | Editable |
|---|---|---|
| الصورة الشخصية | avatar | yes |
| الاسم | full_name | yes |
| الهاتف | phone | yes |
| الرقم القومي | national_id | no / readonly |

PATCH /api/v1/profile يرسل full_name وphone فقط. رفع الصورة يتم عبر POST /api/v1/profile/avatar مع multipart key avatar. لا يرسل national_id أو role.

## 6. Add Property
Common: title، monthly_price، rooms_count، bathrooms_count، property_type (student/tenant)، district، notes اختياري، latitude، longitude.
location_map اسم عنصر UI وليس مفتاح API؛ يرسل Flutter latitude وlongitude رقمية.
Student only: capacity وhousing_type (boys/girls). عقار tenant لا يرسل الحقلين.

## 7. API / DB mapping
| Concept | Field |
|---|---|
| مالك العقار | user_id من التوكن |
| حالة الحساب | users.status: pending / approved / blocked |
| آخر دخول ناجح | users.last_login_at؛ NULL تعني لم يدخل |
| حالة العقار الأساسية | properties.status: pending / approved / cancelled |
| حالة الموافقة القديمة | is_approved Boolean للتوافق الداخلي فقط |
| حقل الحالة القديم | approval_status Alias مؤقت يساوي status |
| التوفر | availability_status |
| رابط العقار | slug عند تفعيل Deep Links |
| الصور | property_photos / property_id |
| المرافق | amenity_property |

## 8. أسماء قديمة لا تستخدم في العقد الجديد
- monthly_rent يستبدل بـ monthly_price.
- target_audience يستبدل بـ property_type.
- target_gender لا يستخدم بدل housing_type.
- bathrooms_count حقل مطلوب جديد.
- notes للملاحظات العامة؛ utility_notes منفصل إن استُخدم لمعلومات الكهرباء والمياه والصيانة.
- properties هو اسم جدول العقارات المستهدف.

## 9. الحالة التنفيذية الحالية في main
- Profile PATCH يحدث الاسم والهاتف فقط؛ POST /profile/avatar يستقبل الصورة منفصلة.
- Change Password endpoint موجود ويتحقق من current_password.
- Verify OTP يستخدم otp_code، وReset يستخدم new_password/new_password_confirmation.
- قاعدة password_reset_otps تهاجر إلى password_resets مع purpose=password_reset، مع الحفاظ على سجلات OTP.
- properties وproperty_photos وamenities والجداول الوسيطة موجودة عبر migrations.
- جميع الحسابات الجديدة pending ولا تحصل على token حتى اعتماد الإدارة.
- Admin APIs تعرض حسابات المستخدمين وتسمح بالاعتماد والحظر مع سبب؛ Block يسحب كل Tokens.
- last_login_at يسجل آخر دخول ناجح ويسمح للإدارة بمعرفة الحسابات التي لم تدخل.
- حالة العقار status تقتصر على pending / approved / cancelled؛ Availability تظل available / rented مستقلة عنها.
- Owner APIs وAdmin moderation APIs ومراجعة مستندات الطلاب وAmenity APIs موجودة.
- صور العقارات خاصة قبل الموافقة؛ رابطها العام لا يعمل إلا للعقار المعتمد.
- المحافظات والكليات ترجع من Lookup APIs، ويجب أن تطابق قيم التسجيل القائمة المسموح بها.

تحديث التوثيق لا يغني عن تشغيل migrations في بيئة التشغيل أو مطابقة Flutter على Base URL الفعلي.