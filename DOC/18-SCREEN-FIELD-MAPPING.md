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

PATCH يرسل full_name وphone وavatar فقط. لا يرسل national_id أو role.

## 6. Add Property
Common: title، monthly_price، rooms_count، bathrooms_count، property_type (student/tenant)، district، notes اختياري، latitude، longitude.
location_map اسم عنصر UI وليس مفتاح API؛ يرسل Flutter latitude وlongitude رقمية.
Student only: capacity وhousing_type (boys/girls). عقار tenant لا يرسل الحقلين.

## 7. API / DB mapping
| Concept | Field |
|---|---|
| مالك العقار | user_id من التوكن |
| موافقة العقار في DB | is_approved Boolean |
| حالة المراجعة في API | approval_status مشتق من is_approved وبيانات المراجعة |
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

## 9. الفجوات بين DOC والكود الحالي في main
حتى آخر مراجعة Static:
- Profile endpoint الحالي لا يرفع avatar.
- Change Password endpoint غير موجود.
- Verify OTP الحالي يستخدم otp بدل otp_code.
- Reset الحالي يستخدم password/password_confirmation بدل new_password/new_password_confirmation.
- لا توجد properties table أو property endpoints في الكود.
- الكود الحالي يستخدم password_reset_otps وليس password_resets.
- التسجيل الحالي يخزن governorate كنص وcollege كنص في StudentProfile.

تحديث المستندات لا يغير الكود أو قاعدة البيانات. تعامل مع هذه البنود كمهام مواءمة تنفيذية عند تنفيذ الشاشات.