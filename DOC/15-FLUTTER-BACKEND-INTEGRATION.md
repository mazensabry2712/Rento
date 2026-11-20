# 15. Flutter ↔ Backend Integration

## مصدر الحقيقة
- تفاصيل الشاشات: DOC/02.
- الحسابات والأمان: DOC/03.
- إضافة العقار وبيانات تواصل المالك: DOC/04.
- الإشعارات والمعاينات: DOC/07.
- الحقول الموحدة: DOC/18.
- Endpoints وRequest/Response: DOC/09.
- DOC يوضح العقد المستهدف والفجوات؛ لا يعني وجود Endpoint في DOC أنه منفذ بالفعل.

## Flutter مسؤول عن
- Role Selection والتنقل.
- إظهار/إخفاء كلمات المرور.
- مؤقت إعادة إرسال OTP.
- عرض national_id readonly مع Lock Icon.
- اختيار avatar والملفات.
- Dropdown للمحافظة والكلية.
- الخريطة وإرسال latitude/longitude.
- اختيار وجود المصعد (نعم/لا) وإرسال `has_elevator` كـ Boolean.
- اختيار الدور وإرسال `floor_number` كرقم؛ استخدم `floor_label` من الاستجابة لعرض الاسم العربي.
- إظهار capacity وhousing_type عند property_type=student.
- جلب FCM Token من Firebase SDK وإرساله مع Login وLogout.
- تخزين Sanctum Bearer Token في Flutter Secure Storage.
- عرض My Bookings للطالب والمستأجر، وOwner Requests للمالك والسمسار باستخدام APIs بدل Mock Data.
- تمرير Booking ID الحقيقي إلى Booking Detail بدل البيانات الثابتة.
- عرض المحافظة القادمة في tenant.governorate لكل من student وtenant في شاشة المالك.
- عرض owner.phone في تفاصيل العقار وتفعيل Call/WhatsApp بناءً عليه.
- عرض Database Notifications والعداد وحالة القراءة.
- عرض Loading/Error/Validation states.

## Laravel مسؤول عن
- تحقق الأدوار والتسجيل.
- إصدار وإبطال Sanctum tokens.
- حفظ/حذف FCM Token الخاص بالجهاز الحالي وربطه بالمستخدم.
- OTP وReset وChange Password.
- حفظ Profile والصورة والمحافظة الاختيارية القادمة من Flutter، وحماية national_id.
- ملكية العقار والصلاحيات، مع معاملة owner وbroker كمديري عقار متكافئين على كل مسارات الإدارة والرفع.
- التحقق من حقول الطالب الشرطية.
- حفظ الموقع والصور والمرافق.
- مراجعة الإعلان وتحديد ظهوره العام.
- إنشاء وإدارة Booking Requests والتحقق من ملكية العقار والحالة.
- إرجاع governorate لمقدم الطلب من users table.
- حفظ Database Notifications وإرجاعها للمستخدم المستلم فقط.
- إرسال Push عبر FCM بعد إعداد Backend credentials.

## Naming Convention
Accounts: full_name, role, gender, email, phone, national_id, password, password_confirmation.
Registration dropdowns: governorate, college.
Login: email, password, remember_me, device_name?, fcm_token?.
Logout: fcm_token?.
Password: otp_code, reset_token, current_password, new_password, new_password_confirmation.
Profile: avatar, avatar_url, full_name, phone, governorate?, national_id.
Property: title, monthly_price, rooms_count, bathrooms_count, property_type, district, notes, latitude, longitude, has_elevator?, floor_number?. `has_elevator` Boolean، و`floor_number` عدد صحيح من -2 إلى 200. استجابة العقار تعرض أيضًا `floor_label`. دورا owner وbroker يستخدمان نفس API والحقول لإدارة العقار والصور والتوفر.
Student-only Property: capacity, housing_type.
Booking: property_id, notes?, status, tenant, governorate.
Notification: id, title, body, type, is_read, created_at, data, unread_count.
Device token: fcm_token.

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
- Login يقبل fcm_token اختياريًا ويرجعه في data عند إرساله، وفق العقد المستهدف.
- Logout يرسل fcm_token للجهاز الحالي كي يحذفه Backend، ثم يتعامل مع نجاح إبطال Sanctum Token.
- عدم وجود FCM Token لا يمنع Login أو Logout.
- Backend يقرأ role من الحساب ولا يثق في قيمة العميل.
- Change Password يتحقق من current_password.
- Flutter الحالي وفق ملف العميل يستخدم POST /api/v1/profile/change-password؛ يضيف Backend Alias مع إبقاء /api/v1/auth/password/change.
- Reset Password يحتاج OTP ثم reset_token.

## Booking Flow
- الطالب/المستأجر يرسل POST /bookings بحقل property_id فقط؛ notes اختياري عند الحاجة. لا توجد مدة إيجار في نموذج الطلب أو Payload.
- يعرض GET /bookings طلبات مقدم الطلب الحالي فقط.
- Booking Detail يطلب GET /bookings/{id} باستخدام المعرف الحقيقي.
- إلغاء Pending فقط من خلال DELETE /bookings/{id}.
- المالك يستخدم GET /owner/bookings، ثم approve/reject للطلب الذي يخص أحد عقاراته.
- شاشة المالك تعرض بيانات الطالب/المستأجر بما فيها governorate.
- لا تستنتج move_in_date قبل اعتماده في العقد.

## Notifications & Push
- GET /notifications يعرض Database Notifications وunread_count.
- PATCH /notifications/{id}/read وPATCH /notifications/read-all لتحديث القراءة.
- يستقبل Flutter إشعارات Push عبر FCM بعد إعداد صلاحيات Firebase في التطبيق وتكوين Backend credentials.
- Database Notifications وPush Notifications مساران متكاملان وليسا نفس التخزين.

## Errors
401 مصادقة، 403 صلاحية/حالة لا تسمح بالعملية، 404 غير موجود، 409 تعارض، 422 validation، 429 rate limit. لا تعرض Stack Trace للمستخدم.

## Contract Changes
كل تغيير في key/type/nullability/validation/enum/pagination/media response يحدث في DOC/09 وDOC/18 ويبلغ به الطرف الآخر قبل الدمج.

## 2026-11-20 — Flutter room-bed selection contract

The mobile app may now show every active room's physical bed inventory and let the requester choose specific beds or reserve a whole room. This is an additive API contract; preserve the older room booking payload during the mobile rollout.

### Load room inventory

Use the existing property-detail request:

`GET /api/v1/properties/{id}`

For each active `rooms[]` entry, read:
- `id`, `room_number`, `name`, `pricing_unit`, `monthly_price`, `bed_price`, `beds_count`.
- `beds[]`: `id`, `bed_number`, `status` and `is_available`.
- `whole_room`: base price, discount percentage, discount amount and final price.
- `available_beds`, `reserved_beds`, and the room facilities.

There is no separate endpoint to fetch one room's beds; the stable bed ID returned in property details is sent back when creating the booking.

### Create a selected-bed request

`POST /api/v1/bookings` JSON:
```json
{
  "property_id": 150,
  "room_id": 25,
  "booking_mode": "bed",
  "bed_ids": [101]
}
```

Allow selecting one or more available bed IDs (up to 50). Disable beds where `is_available=false`. The server remains authoritative: availability can change after the detail response, so handle HTTP 422 by refreshing property details and asking the user to select again.

### Create an exclusive whole-room request

```json
{
  "property_id": 150,
  "room_id": 25,
  "booking_mode": "whole_room"
}
```

Show the returned `whole_room.final_price` as the preview amount. The server calculates and snapshots the price; never calculate or submit a trusted final price from Flutter.

### Backward compatibility

Existing app builds may continue sending `property_id`, `room_id` and `beds_count` without `booking_mode` or `bed_ids`. The server assigns available beds automatically for `pricing_unit=bed`, and treats a `pricing_unit=room` request as a whole-room booking. Keep both paths working until the supported Flutter versions have adopted explicit bed selection.

### History and audience

Booking list/detail responses include `booking_mode`, selected bed IDs/numbers, room information and the stored `rent` snapshot when available. Student-housing boys/girls restrictions remain server-enforced; client-side hiding is only a usability aid, not authorization.
