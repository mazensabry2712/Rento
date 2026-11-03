# 15. Flutter ↔ Backend Integration

## مصدر الحقيقة
- تفاصيل الشاشات: DOC/02.
- الحسابات والأمان: DOC/03.
- إضافة العقار: DOC/04.
- الحقول الموحدة: DOC/18.
- Endpoints: DOC/09.

## Flutter مسؤول عن
- Role Selection والتنقل.
- إظهار/إخفاء كلمات المرور.
- مؤقت إعادة إرسال OTP.
- عرض national_id readonly مع Lock Icon.
- اختيار avatar والملفات.
- Dropdown للمحافظة والكلية.
- الخريطة وإرسال latitude/longitude.
- إظهار capacity وhousing_type عند property_type=student.
- عرض Loading/Error/Validation states.

## Laravel مسؤول عن
- تحقق الأدوار والتسجيل.
- إصدار وإبطال Sanctum tokens.
- OTP وReset وChange Password.
- حفظ Profile والصورة وحماية national_id.
- ملكية العقار والصلاحيات.
- التحقق من حقول الطالب الشرطية.
- حفظ الموقع والصور والمرافق.
- مراجعة الإعلان وتحديد ظهوره العام.

## Naming Convention
Accounts: full_name, role, gender, email, phone, national_id, password, password_confirmation.
Registration dropdowns: governorate, college.
Password: otp_code, reset_token, current_password, new_password, new_password_confirmation.
Profile: avatar, avatar_url, full_name, phone, national_id.
Property: title, monthly_price, rooms_count, bathrooms_count, property_type, district, notes, latitude, longitude.
Student-only Property: capacity, housing_type.

لا تستخدم monthly_rent أو target_audience أو target_gender كأسماء بديلة في عقد الشاشات الحالية. أي أسماء قديمة في الكود تسجل كـ compatibility gap وتعدل بتنسيق الطرفين.

## Uploads
- Student registration: multipart/form-data عند verification_document.
- Profile: multipart/form-data عند avatar.
- Property photos: multipart مع category.
- Flutter لا يرسل storage_path أو avatar_path.
- API يعيد avatar_url وروابط الصور العامة.
- مستند الطالب يظل خاصًا.

## Authentication
- Authorization: Bearer token.
- تخزينه في Flutter Secure Storage.
- Backend يقرأ role من الحساب ولا يثق في قيمة العميل.
- Change Password يتحقق من current_password.
- Reset Password يحتاج OTP ثم reset_token.

## Errors
401 مصادقة، 403 صلاحية، 404 غير موجود، 409 تعارض، 422 validation، 429 rate limit. لا تعرض Stack Trace للمستخدم.

## Contract Changes
كل تغيير في key/type/nullability/validation/enum/pagination/media response يحدث في DOC/09 وDOC/18 ويبلغ به الطرف الآخر قبل الدمج.