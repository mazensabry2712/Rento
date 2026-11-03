# 16. Meeting Notes — Consolidated

هذا الملف يجمع متطلبات المنتج وتفاصيل الشاشات المرسلة. التفاصيل التنفيذية في DOC/18.

## الأدوار
student، tenant، owner. Admin دور داخلي ولا يظهر في التسجيل العام.

## Welcome / Role Selection
- أنا طالب: student.
- أنا مستأجر: tenant.
- أنا مالك عقار: owner.

## Login
email، password مع إظهار/إخفاء، remember_me، رابط Forgot Password ورابط Sign Up.

## Sign Up — Student
full_name، gender، email، phone، national_id (14 رقمًا)، password، password_confirmation، governorate Dropdown، college Dropdown، verification_document صورة أو PDF.

## Sign Up — Tenant
full_name، gender، email، phone، national_id، password، password_confirmation، governorate Dropdown.

## Sign Up — Owner
full_name، gender، email، phone، national_id، password، password_confirmation. لا governorate ولا college.

## Password Management
- Forgot Password: email.
- Verify OTP: otp_code أربعة أرقام؛ مؤقت إعادة الإرسال يعرض الوقت المتبقي، والمثال 00:56.
- Reset: new_password وnew_password_confirmation؛ 8 أحرف على الأقل وحرف ورقم.
- Change: current_password وnew_password وnew_password_confirmation.

## Edit Profile
avatar، full_name، phone، national_id readonly مع Lock Icon، وزر حفظ التغييرات.

## Add Property — Owner
تنبيه: «لن يظهر للطلاب/المستأجرين قبل الموافقة».
الحقول المشتركة: title، monthly_price، rooms_count، bathrooms_count، property_type (student/tenant)، district، notes اختياري، latitude، longitude.
عقار student فقط: capacity وhousing_type (boys/girls).
location_map عنصر UI؛ يرسل API الإحداثيات فقط.
Availability لا تظهر في أول نموذج الإضافة. الإعلان ينتظر موافقة الإدارة.

## ملاحظات المنتج السابقة — دون تغيير
- البحث حسب الميزانية والمدينة والقسم.
- عدد الأسرة للطالب وعدد الغرف للمستأجر؛ العلاقة بين الأسرة والسعة تحتاج DEC-01.
- Favorites، Reports، Views، Amenities، Notifications.
- صور العقار: الحمام والمطبخ والغرف والأسانسير.
- Deep Link لكل عقار.
- Featured Marker.
- Available / Rented.
- نصائح قانونية وملاحظات الكهرباء والمياه والصيانة.
- Tenant Review للعقار.
- Ads Tab.
- المقارنة مستبعدة من MVP.
- المدن الأولية أسيوط وأسيوط الجديدة.
- الخدمة مجانية في البداية وفق الملاحظات؛ لا تفعل الدفع قبل اعتماد الرحلة التجارية.