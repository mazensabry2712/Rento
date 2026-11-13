# 2. Functional Requirements — المتطلبات الوظيفية

هذا المستند يوثق شاشات Flutter التي أرسلها صاحب المنتج. راجع DOC/18 لتطابق أسماء الحقول.

## 1. Welcome / Role Selection
الاختيارات: student (أنا طالب)، tenant (أنا مستأجر)، owner (أنا مالك عقار)، broker (أنا سمسار). لا يحتاج الاختيار Endpoint مستقلًا؛ Flutter يرسل role المختار في Register. Backend يرفض أي دور آخر.

## 2. Login
الحقول: email، password، remember_me (Boolean). عناصر الواجهة: إظهار/إخفاء password، رابط Forgot Password، ورابط Sign Up.
Endpoint: POST /api/v1/auth/login.

## 3. Sign Up
**Student:** full_name، gender (male/female)، email، phone، national_id (14 رقمًا)، password، password_confirmation، governorate (Dropdown)، college (Dropdown)، verification_document (صورة أو PDF).

**Tenant:** full_name، gender، email، phone، national_id، password، password_confirmation، governorate (Dropdown).

**Owner / Broker:** الحقول المشتركة نفسها: full_name، gender، email، phone، national_id، password، password_confirmation. السمسار يأخذ نفس صلاحيات المالك في العقارات والحجوزات والصور والتوفر. لا يطلب governorate أو college أو verification_document من أي منهما.
Endpoint: POST /api/v1/auth/register.

## 4. Password Management
- Forgot Password: email. POST /api/v1/auth/password/forgot.
- Verify OTP: otp_code من 4 أرقام. مؤقت إعادة الإرسال يعرض الوقت المتبقي؛ المثال المرئي 00:56. Backend يفرض إعادة إرسال بعد 60 ثانية. POST /api/v1/auth/password/verify-otp.
- Reset Password: new_password وnew_password_confirmation، 8 أحرف على الأقل وتحتوي حرفًا ورقمًا. يتطلب reset_token يصدر بعد OTP. POST /api/v1/auth/password/reset.
- Change Password: current_password وnew_password وnew_password_confirmation. POST /api/v1/auth/password/change؛ يتطلب مستخدمًا مصادقًا عليه.

Change Password مستقلة عن Forgot/Reset Password.

## 5. Edit Profile
avatar صورة شخصية قابلة للرفع والاستبدال؛ full_name الاسم بالكامل؛ phone رقم الهاتف؛ national_id يظهر 14 رقمًا للقراءة فقط مع Lock Icon. يدعم Backend أيضًا governorate اختيارية إذا أرسلتها Flutter لتحديث محافظة المستخدم. زر Save Changes يرسل الحقول القابلة للتعديل فقط.
GET/PATCH /api/v1/profile. يستخدم PATCH multipart/form-data عند رفع avatar. لا يقبل Backend national_id في PATCH.

## 6. Add Property — Owner & Broker
تنبيه أعلى الشاشة: «لن يظهر للطلاب/المستأجرين قبل الموافقة».

**الحقول المشتركة:** title عنوان الإعلان؛ monthly_price السعر الشهري بالجنيه؛ rooms_count عدد الغرف؛ bathrooms_count عدد الحمامات؛ property_type student أو tenant؛ district الحي؛ notes ملاحظات اختيارية؛ location_map عنصر UI يحدد الموقع ويُرسل إلى API كـ latitude وlongitude.

**عقار Student فقط:** capacity سعة الأفراد، وhousing_type بقيمة boys أو girls. عقار tenant لا يطلب الحقلين.

زر Next ينقل للخطوة التالية ولا يعني اعتماد الإعلان. Availability لا تظهر في شاشة الإضافة الأولى. عند الإرسال النهائي يدخل الإعلان Pending ولا يظهر قبل موافقة الإدارة.

## 7. Database Scope
- users: حسابات student وtenant وowner وbroker وبيانات المحافظة والكلية ومستند التحقق والصورة الشخصية.
- properties: عقارات مرتبطة بالمالك عبر user_id وبيانات السعر والغرف والحمامات والنوع والموقع والحقول الشرطية والحالة.
- password_resets: سجلات OTP واستعادة كلمة المرور، مع إمكانية دعم email_verification عند اعتماد رحلته.
- جداول مساندة للصور والمرافق كما في DOC/08.

## 8. Booking Requests — طلبات الحجز

توجد شاشتان في Flutter تستخدمان بيانات تجريبية بحسب ملف Backend API Plan:
- My Bookings للطالب والمستأجر.
- Owner Requests للمالك.

### الطالب والمستأجر
- إنشاء طلب حجز لعقار متاح ومعتمد.
- الحقول: `property_id` مطلوب، و`notes` اختياري. لا يحدد مقدم الطلب مدة الإيجار.
- عرض قائمة الطلبات وحالة كل طلب.
- عرض تفاصيل الطلب والعقار وبيانات التواصل مع المالك.
- إلغاء الطلب إذا كانت حالته `pending` فقط.

### المالك
- عرض الطلبات الواردة لعقاراته فقط.
- فلترة الطلبات حسب الحالة والعقار.
- عرض مقدم الطلب سواء كان `student` أو `tenant`، بما يشمل الاسم والهاتف والدور والمحافظة.
- قبول أو رفض الطلب المعلّق فقط.

المحافظة المعروضة للمالك تُقرأ من `users.governorate` لحساب مقدم الطلب؛ الحقل موجود لكل من الطالب والمستأجر. لا يحتاج ذلك إلى عمود محافظة جديد في جدول الحجز.

الحالات المستهدفة: `pending` و`approved` و`rejected` و`cancelled`.

## 9. Notifications & Push Notifications

شاشة Notifications تعرض إشعارات المستخدم المحفوظة في قاعدة البيانات، وعدد غير المقروء، وحالة القراءة. أحداث الإشعار الأساسية:
- `booking_received`: للمالك عند إنشاء طلب جديد.
- `booking_approved` و`booking_rejected`: لمقدم الطلب عند قرار المالك.
- `booking_cancelled`: للمالك عند إلغاء مقدم الطلب.
- `property_approved` و`property_rejected`: للمالك بعد قرار الإدارة.

اختير Firebase Cloud Messaging (FCM) كقناة Push. يرسل Flutter `fcm_token` مع Login، ويرسله مع Logout لحذف Token الجهاز الحالي من Backend. يجب دعم أكثر من جهاز للمستخدم نفسه، وعدم حذف Tokens الأجهزة الأخرى عند تسجيل الخروج من جهاز واحد.

## 10. المراحل الأخرى
تبقى Reports وViews وReviews وAds وLegal Tips وDeep Links وViewing Appointments والميزات المتقدمة حسب المستندات الحالية وخطة التنفيذ؛ لا تعتبر ضمن Booking Requests أو Notifications لمجرد وجودها في خارطة الطريق.