# 18. Screen Field Mapping — Flutter / API / Database

هذا الملف هو المرجع الموحد لأسماء الحقول في الشاشات الحالية. أي تغيير يجب أن يحدث هنا وفي DOC/09 مع إبلاغ فريق Flutter.

## 1. User Roles
القيم المسموحة في Register: student، tenant، owner، broker. قيمة admin لا يسمح بها في التسجيل العام.

## 2. Login
| UI | API key | Type |
|---|---|---|
| البريد | email | string/email |
| كلمة المرور | password | string |
| تذكرني | remember_me | boolean |
| Firebase device token | fcm_token | string؛ optional عند عدم توفر إذن Push |

## 3. Registration
Common fields: full_name، gender (male/female)، email، phone، national_id (14 digits)، password، password_confirmation.
Student only: governorate، college، verification_document.
Tenant only: governorate.
Owner وBroker: نفس بيانات التسجيل العامة دون حقول إضافية خاصة بالدور، ولا يرسلان governorate أو college أو verification_document.

بعد نجاح Register يعود المستخدم بحالة status=pending دون token. على Flutter عرض شاشة «طلبك قيد المراجعة». Login لا ينجح إلا عندما status=approved؛ pending وblocked يرجعان 403 مع code ثابت لكل حالة.

## 4. Password Management
| Screen | API keys |
|---|---|
| Forgot Password | email |
| Verify OTP | email, otp_code |
| Reset Password | email, reset_token, new_password, new_password_confirmation |
| Change Password | current_password, new_password, new_password_confirmation |

Both `POST /api/v1/auth/password/change` and the Flutter-compatible alias `POST /api/v1/profile/change-password` call the same controller.

OTP أربعة أرقام. الصلاحية المستهدفة 5 دقائق، وإعادة الإرسال بعد 60 ثانية. 00:56 مثال وقت متبقٍ في UI. كلمة المرور الجديدة 8 أحرف على الأقل وبها حرف ورقم.

## 5. Edit Profile
| UI | API key | Editable |
|---|---|---|
| الصورة الشخصية | avatar | yes |
| الاسم | full_name | yes |
| الهاتف | phone | yes |
| المحافظة | governorate | yes / optional |
| الرقم القومي | national_id | no / readonly |

PATCH /api/v1/profile يرسل full_name وphone، ويمكنه إرسال governorate و`smoking_status` اختياريًا. حقل `smoking_status` يقبل `smoker` أو `non_smoker` للطالب فقط، ويظهر لصاحب الحساب فقط داخل `student_profile`. رفع الصورة يتم عبر POST /api/v1/profile/avatar مع multipart key avatar. لا يرسل national_id أو role.

Login Request يضيف fcm_token اختياريًا، وLogin Response يعيده داخل data عند إرساله. Logout Request يرسل fcm_token الخاص بالجهاز الحالي كي يحذفه Backend مع إبطال Sanctum Token.

## 6. Add Property
Common: title، monthly_price، rooms_count، bathrooms_count، property_type (student/tenant)، `air_conditioning`، has_elevator اختياري، floor_number مطلوب، governorate، city، district، address_description مطلوب، notes اختياري، latitude، longitude. `air_conditioning` مطلوب للعقار العادي `tenant`: `normal` أو `air_conditioned`. لا يُرسل لسكن الطلبة لأن اختيار التكييف فيه يكون على مستوى الغرفة باستخدام `has_ac`. `monthly_price` مطلوب للعقار العادي `tenant`، لكنه اختياري ويقبل `null` لعقار الطلبة `student`.
- المحافظة: GET /api/v1/lookups/governorates.
- المدينة: GET /api/v1/lookups/cities?governorate={selectedGovernorateValue}؛ لا تعرض Flutter مدن محافظة أخرى.
- يرسل Flutter قيمتي governorate وcity من حقل value، وليس label.
- `address_description` مطلوب عند إنشاء إعلان جديد (من 5 إلى 1,000 حرف)، ويُراجع مرة أخرى قبل إرسال المسودة للمراجعة. يمكن أن تظل قيمته null في السجلات القديمة فقط.
- `has_elevator`: Toggle/Radio بنعم أو لا، ويرسل `true` أو `false`.
- `floor_number`: Dropdown مطلوب عند إنشاء إعلان جديد: `-2` بدروم ثانٍ، `-1` بدروم، `0` أرضي، ومن `1` إلى `200` للأدوار العلوية. لا ترسل قيمة العرض العربية؛ أرسل الرقم فقط. قد تكون القيمة null في العقارات القديمة فقط.
- في الواجهة المحدّثة لا تسمح بحفظ نموذج Add Property قبل اختيار المصعد والدور. يظل الحقلان اختياريين في API لقبول طلبات النسخ القديمة؛ والقيمة `null` في الاستجابة تعني أن العقار لم يحدد المعلومة بعد.
location_map اسم عنصر UI وليس مفتاح API؛ يرسل Flutter latitude وlongitude رقميتين مطلوبتين مع طلب إنشاء/تعديل العقار. المالك والسمسار يحددان نقطة الشقة على الخريطة، ويحفظها Backend مع الإعلان.
Student only: capacity وhousing_type (boys/girls). عقار tenant لا يرسل الحقلين.

## 7. Search & Discovery

`GET /api/v1/properties` accepts: `q`, `district`, `governorate`, `city`, `property_type`, `min_price`, `max_price`, `min_rooms`, `capacity`, `min_capacity`, `max_capacity`, `housing_type`, `include_rented`, `sort`, `per_page`.

`min_rooms` compares with `properties.rooms_count`. المحافظة والمدينة تظهران مع بيانات العقار. الإحداثيات ووصف العنوان لا يظهران إلا لصاحب الإعلان (Owner/Broker)، والإدارة، أو مقدم طلب الإيجار بعد حالة approved. Backend يعيد `location_visible` كقيمة Boolean، ويعيد `address_description` و`latitude` و`longitude` بقيم null قبل إتاحة الموقع.

Backend visibility by authenticated role: `tenant` sees regular apartments only (`property_type=tenant`); `student` sees both regular apartments and student housing (`property_type=student`). `owner` and `broker` do not see their own listings in public discovery. Guests retain the current public-search behavior. `housing_type` remains the boys/girls category inside student housing.

## 8. API / DB mapping
| Concept | Field |
|---|---|
| مالك العقار | user_id من التوكن |
| حالة الحساب | users.status: pending / approved / blocked |
| آخر دخول ناجح | users.last_login_at؛ NULL تعني لم يدخل |
| حالة العقار الأساسية | properties.status: pending / approved / cancelled |
| المصعد | properties.has_elevator: Boolean أو null |
| الدور | properties.floor_number: -2 إلى 200 أو null؛ `floor_label` نص عرض عربي محسوب في PropertyResource |
| حالة الموافقة القديمة | is_approved Boolean للتوافق الداخلي فقط |
| حقل الحالة القديم | approval_status Alias مؤقت يساوي status |
| التوفر | availability_status |
| رابط العقار | slug عند تفعيل Deep Links |
| الصور | property_photos / property_id |
| المرافق | amenity_property |

## 9. أسماء قديمة لا تستخدم في العقد الجديد
- monthly_rent يستبدل بـ monthly_price.
- target_audience يستبدل بـ property_type.
- target_gender لا يستخدم بدل housing_type.
- bathrooms_count حقل مطلوب جديد.
- notes للملاحظات العامة؛ utility_notes منفصل إن استُخدم لمعلومات الكهرباء والمياه والصيانة.
- properties هو اسم جدول العقارات المستهدف.

## 10. الحالة التنفيذية الحالية في main

> هذا المستند خاص بحقول وواجهات تطبيق Flutter العام. واجهات Company Workspace وPlatform Console داخلية ولها Authorization/Resources منفصلة؛ لا تعني إضافة هذه الوحدات أن Flutter يرسل Company ID أو Platform Role ضمن تسجيل الدخول العام. راجع DOC/21 وDOC/31.
- Profile PATCH يحدث الاسم والهاتف، ويقبل governorate اختيارية؛ POST /profile/avatar يستقبل الصورة منفصلة.
- Change Password endpoint موجود ويتحقق من current_password.
- Verify OTP يستخدم otp_code، وReset يستخدم new_password/new_password_confirmation.
- قاعدة password_reset_otps تهاجر إلى password_resets مع purpose=password_reset، مع الحفاظ على سجلات OTP.
- properties وproperty_photos وamenities والجداول الوسيطة موجودة عبر migrations.
- جميع الحسابات الجديدة pending ولا تحصل على token حتى اعتماد الإدارة.
- Admin APIs تعرض حسابات المستخدمين وتسمح بالاعتماد والحظر مع سبب؛ Block يسحب كل Tokens.
- last_login_at يسجل آخر دخول ناجح ويسمح للإدارة بمعرفة الحسابات التي لم تدخل.
- حالة العقار status تقتصر على pending / approved / cancelled؛ Availability تظل available / rented مستقلة عنها.
- Owner وBroker APIs وAdmin moderation APIs ومراجعة مستندات الطلاب وAmenity APIs موجودة.
- صور العقارات خاصة قبل الموافقة؛ رابطها العام لا يعمل إلا للعقار المعتمد.
- المحافظات والكليات ترجع من Lookup APIs، ويجب أن تطابق قيم التسجيل القائمة المسموح بها.

تحديث التوثيق لا يغني عن تشغيل migrations في بيئة التشغيل أو مطابقة Flutter على Base URL الفعلي.

## 11. Booking Requests
| Screen | API key | Type / Notes |
|---|---|---|
| اختيار العقار | property_id | integer، required في إنشاء Booking |
| رسالة للمالك | notes | string، optional |
| حالة الطلب | status | pending / approved / rejected / cancelled |
| مقدم الطلب في Owner Requests | tenant.id | integer؛ معرف المستخدم مقدم الطلب |
| الاسم | tenant.full_name | string |
| الهاتف | tenant.phone | string |
| الدور | tenant.role | student أو tenant |
| المحافظة | tenant.governorate | قيمة users.governorate لكل من student وtenant |
| العقار | property.id / property.title | ملخص العقار |
| رقم هاتف المالك | owner.phone | string في Booking Detail |

Endpoints المستهدفة:
- POST /api/v1/bookings
- GET /api/v1/bookings
- GET /api/v1/bookings/{id}
- DELETE /api/v1/bookings/{id}
- GET /api/v1/owner/bookings (Owner أو Broker)
- PATCH /api/v1/owner/bookings/{id}/approve (Owner أو Broker)
- PATCH /api/v1/owner/bookings/{id}/reject (Owner أو Broker)

move_in_date غير معتمد بعد؛ لا ترسله Flutter ولا تتوقعه من Response حتى يصدر قرار مشترك.

## 12. Notifications & FCM
| Field | Location | Meaning |
|---|---|---|
| id | notification | Notification identifier |
| title | notification.data.title | عنوان الإشعار |
| body | notification.data.body | نص الإشعار |
| type | notification.type أو data.type حسب Resource | نوع الحدث |
| is_read | derived from read_at | حالة القراءة |
| created_at | notification | وقت الإنشاء |
| data | notification.data | booking_id/property_id وأي روابط داخلية آمنة |
| unread_count | top-level response | عدد غير المقروء للمستخدم الحالي |
| fcm_token | Login/Logout request | Token الجهاز الحالي |

Notification types:
booking_received, booking_approved, booking_rejected, booking_cancelled, property_approved, property_rejected.

حالة التنفيذ: Notification API والأحداث الستة وFCM device token lifecycle وFCM HTTP v1 sender موجودة في Backend. وصول Push الفعلي ينتظر Firebase credentials وتشغيل Queue Worker واختبار جهاز.

## 13. Owner Contact Fields
في Property Details، الحقول المستهدفة داخل owner: id وfull_name وphone. في Favorite Response فقط: full_name وphone دون id أو email.

## 14. Notification & FCM Implementation Notes — 2026-11-06
- Notification list: `GET /api/v1/notifications`; `is_read=0|1` filters; unread_count always reflects all unread notifications for the current user.
- Read operations: `PATCH /api/v1/notifications/{id}/read` and `PATCH /api/v1/notifications/read-all`.
- FCM token is optional in Login and Logout to preserve old clients. Login response adds `data.fcm_token` only when a non-empty token is submitted.
- Logout removes only the matching token belonging to the current user. Other device tokens remain registered.
- Firebase Admin credentials stay on the backend; Push dispatch is queued and requires a running worker.

## Deposit Fields — Add Property / Property Details / Booking

في شاشة إضافة العقار يوجد حقلا تأمين فقط:

| Field | API key | Type / Requirement |
|---|---|---|
| قيمة التأمين على مستوى العقار | `deposit.amount` | Number، optional؛ يقبل `null` في عقارات الطلبة لتعطيل تأمين العقار، وعند عدم تحديد عرض مع وجود إيجار يستخدم Backend إيجار شهر واحد كقيمة افتراضية |
| شروط التأمين | `deposit.terms` | String، optional، حتى 2,000 حرف |

Request:

```json
{
  "deposit": {
    "amount": 1500,
    "terms": "شروط التأمين المتفق عليها بين الطرفين."
  }
}
```

- لا تعرض أو ترسل Flutter إعدادات تفعيل/أقساط/استرداد غير موجودة في العقد الحالي.
- مبلغ التأمين على مستوى العقار اختياري عند الإنشاء، والشروط اختيارية. عند عدم تقديم مبلغ ثابت يستخدم Backend إيجار شهر واحد من القيمة المناسبة للحجز.
- في تعديل العقار يمكن إرسال القيمة وحدها أو الشروط وحدها؛ أي حقل غير مرسل يحتفظ بقيمته.
- إعداد تأمين السرير يتم من نموذج الغرفة في لوحة المالك أو مساحة الشركة باستخدام `deposit_per_bed_amount` و`deposit_per_bed_terms`. ترك المبلغ `null` يرجع إلى تأمين العقار، أما `0` فيعطّل التأمين لهذه الغرفة. يمكن أن يساوي مبلغ السرير إيجار شهر أو يقل عنه، ولا يجوز أن يزيد؛ الحد يُحسب من إيجار السرير المطبق، ويأخذ خصم حجز الغرفة كاملة في الاعتبار، كما يُقسّم إيجار الغرفة على عدد الأسرة عند التسعير بالغرفة.
- تفاصيل العقار تعيد `rooms[].deposit.per_bed_amount`, `currency`, `terms`, و`is_configured`. عند الحجز يحسب Backend إجمالي تأمين السرير = مبلغ السرير × عدد الأسرة المختارة، ويعيد `deposit.basis=per_bed` و`per_bed_amount` و`beds_count` مع الإجمالي.
- الحجز الكامل للغرفة يحسب التأمين على جميع الأسرة النشطة. Booking وRental يحتفظان بنسخة ثابتة من المبلغ والشروط وقت إنشاء الطلب؛ تعديل إعداد الغرفة لا يغيّر الطلبات السابقة.
- الإعدادات القديمة لكل فرد التي لا يمكن تحويلها تلقائيًا لا تُحوّل بالتخمين؛ يجب مراجعة المالك وإعادة إدخال مبلغ ثابت.


## Appendix — New product brief field mapping (proposed; not implemented)
The following mappings support the request dated 2026-11-17. They are proposals for upcoming API work, not currently available Flutter/API fields. Preserve all fields above until a coordinated additive migration is completed.

### Account and profile
| Screen field | Proposed API key | Type / rule |
|---|---|---|
| Google identity token | `id_token` | String; verify server-side, never trust email alone |
| University | `university_id` or `university` | Normalized lookup preferred |
| Faculty / College | `college` | Preserve existing mapping |
| Academic year | `academic_year` | Controlled enum/list once approved |
| Parent / Guardian phone | `guardian_phone` | Optional |
| Additional phone | `secondary_phone` | Optional for Student/Tenant/Owner/Broker |
| Identity document | `identity_document` | Private multipart file; never public media |
| Profile completion state | `profile_completion_required` | Server-calculated; never client-authoritative |

Religion is not mapped until legal/privacy review approves collection and use.

### Property
| Screen field | Proposed API key | Type / rule |
|---|---|---|
| Rent | `rent_amount` | Additive alias; keep `monthly_price` working |
| Deposit | `deposit_amount` | Server-calculated default equal to one applicable rental month; preserve existing `deposit_terms` and approved offers |
| Deposit offer | `deposit_offer_id` | Optional, Admin-approved offer; server validates eligibility |
| Audience | `audience` | Proposed `all`, `male_only`, `female_only`; independent from legacy `housing_type` |
| Governorate | `governorate` | Required on new property submissions after compatibility plan |
| District | `district` | Required on new property submissions |
| Detailed address | `address_description` or new private `full_address` | Clarify private vs public representation |
| Floor | `floor_number` | Preserve existing key |

### Room
| Screen field | Proposed API key | Type / rule |
|---|---|---|
| Room number | `room_number` | Required per room |
| Pricing mode | `pricing_unit` | `room` or `bed` |
| Room rent | `rent_amount` | Server-validated amount |
| Bed count | `beds_count` | Positive integer |
| Window / Balcony | `has_window` / `has_balcony` | Boolean |
| AC / Fan | `has_air_conditioner` / `has_fan` | Boolean |
| Bathroom | `has_private_bathroom` | Boolean |
| Desk / Wardrobe | `has_desk` / `has_wardrobe` | Boolean |
| Room photos | `photos[]` | Multiple private/authorized files linked to room and category |

### Owner screen
The single owner screen uses two client-side tabs: `my_listings` and `statistics`. The API must expose consistent owner-scoped counts/filters. “Students currently living with me” must not be presented until active Rental + check-in data exists; before then show accepted booking requests.

### Support / socials
Proposed public keys: `whatsapp_url`, `tiktok_url`, `facebook_url`, `instagram_url`, `support_email`, and optional `support_phone`. Ticket fields: `category`, `subject`, `message`, optional private `attachments[]`, and guest contact fields only if guest tickets are approved.

### Guest flow
Property search/detail are read-only guest capabilities. Booking, favorite, report, profile update, document upload and payment require the applicable authenticated account state. Flutter should not assume that a successful Google identity check bypasses profile completion or admin approval.



## Actual field mapping implemented on main — 2026-11-17

This section replaces the earlier "proposed; not implemented" appendix where the listed mappings now exist in backend code. Keep this as the Flutter-facing contract; do not rename existing keys.

### Account and profile

| Screen field | Actual API key | Rule |
|---|---|---|
| Google identity | `id_token` | Google ID token verified server-side; no email-only auto-link |
| Name/email | Google verified claims | Returned in onboarding grant, not editable from untrusted request values |
| Role | `role` | `student`, `tenant`, `owner`, `broker` |
| Gender | `gender` | `male` / `female` |
| Mobile | `phone` | Required Egyptian mobile |
| National ID | `national_id` | 14 digits; stored using existing protected model behavior |
| University | `university` | Required for Student; must match college mapping |
| College | `college` | Existing field retained; required for Student |
| Academic year | `academic_year` | `1`–`6` or `graduate` |
| حالة التدخين | `smoking_status` | اختياري للطالب فقط: `smoker` = مدخن، `non_smoker` = غير مدخن؛ يمكن تركه بدون تحديد |
| Parent phone | `guardian_phone` | Optional contact-only number |
| Additional phone | `secondary_phone` | Optional contact-only number |
| Identity card | `identity_document` / `document` | Private multipart upload; Student/Owner/Broker |
| Student verification | `verification_document` | Private multipart upload; Student only |
| Account status | `status` | `pending`, `approved`, `blocked`; document approval does not itself approve account |
| Identity status | `identity_verification_status` | `not_submitted`, `pending`, `approved`, `rejected` |

Guardian and secondary phone values are returned only to the account owner. A pending account with a rejected document can receive a temporary upload-only token; no other pending-account access is granted.

Religion is intentionally not collected and has no API field pending legal/privacy approval.

### Property and deposit

| Screen field | Actual API key | Rule |
|---|---|---|
| Monthly rent | `monthly_price` | Existing field retained; required for `tenant` listings and nullable for `student` listings. With room inventory it is derived from the lowest active room price |
| Deposit | `deposit.amount` | Optional owner-supplied offer; for `student` listings explicit `null` disables the property-level deposit. Otherwise the API defaults to one applicable month of rent |
| Deposit terms | `deposit.terms` | Optional free text |
| Deposit offer marker | `deposit.is_offer` | Response-only flag; not a client-authoritative field |
| Governorate/city/district | `governorate`, `city`, `district` | Required on create |
| Detailed address | `address_description` | Required on create and before submit; private in public guest resource |
| Floor | `floor_number` | Required on create and before submit |
| Air conditioning | `air_conditioning` | Required for regular `tenant` apartments: `normal` or `air_conditioned`. When rooms exist, the returned value is derived from active room `has_ac` values | 
| Student housing audience | `housing_type` | `boys` / `girls`; server checks matching Student gender |

### Room and media

| Screen field | Actual API key | Rule |
|---|---|---|
| Room name/number | `name` | Required |
| Price | `monthly_price` | Positive EGP monthly amount |
| Pricing unit | `pricing_unit` | `bed` or `room` |
| Beds | `beds_count` | Positive integer, at most 50 |
| Window/balcony | `has_window`, `has_balcony` | Boolean |
| AC/fan | `has_ac`, `has_fan` | Boolean |
| Private bathroom | `has_private_bathroom` | Boolean |
| Desk/wardrobe | `has_desk`, `has_wardrobe` | Boolean |
| Deposit per bed | `deposit_per_bed_amount` | Optional nullable fixed EGP amount on the room; null falls back to property deposit, zero disables it for that room |
| Per-bed deposit terms | `deposit_per_bed_terms` | Optional room-level terms, up to 2,000 characters |
| Room photos | `room_id`, `space_label`, `category`, `photos[]` | Multiple property/room photos; each photo remains attached to its property |

Booking requests for room-based listings require `room_id`; bed pricing uses `beds_count`. The server snapshots selected rent and deposit. Legacy listings without rooms keep the property-only booking path.

### Owner screen

The owner screen uses two client tabs: `my_listings` and `statistics`. Backend filters are `all`, `student_housing`, `hidden`, `pending_review`, and `rejected`. The statistics API distinguishes unique students with approved bookings from actual residents; do not label approved bookings as move-ins until Rental/check-in exists.

### Support / social links

| Screen field | Actual API key | Notes |
|---|---|---|
| WhatsApp | `contact.whatsapp` | Public endpoint returns HTTPS wa.me link; Admin may enter phone number or HTTPS URL |
| TikTok | `contact.tiktok` | HTTPS URL configured by Admin |
| Facebook | `contact.facebook` | HTTPS URL configured by Admin |
| Instagram | `contact.instagram` | HTTPS URL configured by Admin |
| Email | `contact.email` | Valid email configured by Admin |
| Support form | `name`, `email`, `phone`, `subject`, `message` | Email or phone required; public rate limit |
| Ticket status/reply | `status`, `admin_reply`, `replied_at` | User can see only own tickets |

### Payments and commissions

- Student v1 checkout amount is calculated server-side from configured base/discount values (default EGP 100 less EGP 50 = EGP 50). Checkout remains disabled until the payment policy and merchant configuration are approved.
- Kashier method lookup returns merchant-enabled methods; Fawry is not claimed available from sandbox results.
- v2 Student 25%, Owner 25%, Broker 15–20% values are descriptive/inactive by default. Broker offers require Admin review; collection is not active until payer, base, trigger and refund policies are approved.

 

## Company workspace — Room inventory fields (2026-11-17)

Company workspace screens use the same room payload as individual owners, but through workspace-scoped paths:

- `GET /api/v1/company/workspaces/{company}/properties/{property}/rooms`
- `POST /api/v1/company/workspaces/{company}/properties/{property}/rooms`
- `PATCH /api/v1/company/workspaces/{company}/properties/{property}/rooms/{room}`
- `DELETE /api/v1/company/workspaces/{company}/properties/{property}/rooms/{room}`

Read access requires `company.properties.view`; mutations require `company.properties.update` and are workspace-audited. Company photo uploads accept `room_id` and `space_label` on the existing company property photo endpoint. The room ID must belong to the exact company property being changed.

The UI should not expose property-level rent/capacity/room-count edits with conflicting values once room inventory exists. These values are derived from rooms; edit each room's `monthly_price`, `beds_count`, and `is_active` fields instead. Existing property-only listings without rooms retain the legacy edit form.

 

### Room inventory lifecycle

An existing room-based listing can add rooms even after bookings exist. A listing without any rooms cannot be converted to room-based inventory after legacy booking history has been created. Rooms with booking history cannot be deleted; rooms with linked photos require photo deletion first; the last room must remain. Inactive room photos are not shown in public property media and their public image URLs return 404. The owner/company management screens may still access their own inactive room data.


### Google onboarding and Favorites — 2026-11-17

Google onboarding clients should use `required_profile_fields` for common required fields and `role_required_profile_fields` for the selected role. Do not require university/college/year for Tenant, Owner or Broker. Upload requirements are returned separately in `identity_document_required_for` and `student_verification_document_required_for`.

Favorite lists apply public audience rules: Tenant accounts see only regular apartments, and Students see only student housing matching their gender. Company-managed favorites include the company contact information after loading the company relation; the primary account's personal phone is not substituted for the company's number. The favorite response still restricts owner data to `full_name` and `phone`.


 

### Search and Favorites display rules — 2026-11-17

When the user enables `include_rented`, search may include approved properties with zero remaining spaces or `availability_status=rented`. If the flag is off, only available properties with positive room-aware capacity are listed. The client can still combine the flag with explicit minimum/maximum remaining-capacity filters.

Owner-hidden properties disappear from the public Favorites list and cannot be newly saved. Their saved favorite record is retained so restoring the listing can make it reappear. Owners/Brokers cannot favorite their own listings.

 

### Registration and verification notifications — 2026-11-17

The registration multipart request may include `fcm_token` and optional `device_name`. This registers the device without granting the pending account a normal API token. Google profile completion supports the same FCM fields. Flutter should handle notification event types `identity_document_approved/rejected`, `student_verification_approved/rejected`, and `account_approved/account_blocked`. Rejection events include the Admin reason; no uploaded-document or national-ID data is sent in notification payloads.

 

### Pending verification retry screen — 2026-11-17

A restricted pending-login response contains `required_uploads` and `rejection_reasons`. Display the returned reason beside the matching upload field, then submit only the rejected file to its upload endpoint. The token expires after 30 minutes and cannot access normal application features. FCM registration may be sent on ordinary registration or Google profile completion to receive review notifications.

 

Room management must disable the deactivate action when pending or approved bookings exist; the API returns a conflict until those requests are resolved. For new Google onboarding, read `fcm_token_must_be_sent_on_complete`; when true, send the device's current FCM token again with the profile-completion request.

 

When a pending user signs in to re-submit a rejected document, Flutter may include the current `fcm_token` and `device_name`. The Backend saves this device to the pending user before issuing the restricted upload-only token; this lets the user receive the later account-approval notification without requiring an earlier FCM registration.


### Contact display rules — 2026-11-17

Do not assume a signed-in user can see owner/company phone numbers on Property Details. Search and public detail display name only. Show phone only for the listing Owner/Broker, Admin, approved booking requester, or authorized company workspace staff. Favorites are the explicit exception and continue to show owner display name plus phone, without owner email or personal account ID. The location_visible flag independently controls exact address and coordinates.


### Support ticket notification handling — 2026-11-17

Flutter should handle `support_ticket_replied` and `support_ticket_status_updated`, then open the current user's support ticket detail using the returned `ticket_id`. The API notification payload also includes the human-readable reference and latest status. Guest-submitted tickets do not receive account notifications.


### Rental lifecycle, check-in and check-out — 2026-11-17

Rental screens must keep Booking and Rental as separate records. After an approved Booking, the owner/Broker or authorized Company booking staff proposes a start date (and optional end date). The renter confirms or declines. The renter and listing party then exchange mutually confirmed handover records:

- **Check-in:** cleanliness, key handover, furniture/appliance condition, optional electricity/water meter readings, condition notes and private photos. The other rental party confirms or disputes. Only confirmation by the opposite party changes Rental to active.
- **Check-out:** key return, furniture completeness, damage-reported indicator, cleanliness, optional meter readings, condition notes and private photos. The other party confirms or disputes. Only mutual confirmation changes Rental to completed and releases Booking capacity.
- A disputed record does not advance Rental state. Only its original submitter can revise it; revision clears the prior dispute and asks the other party to respond again.
- Admin sees read-only rental/handover history and can download private handover photos through the Admin-protected endpoint. Company screens use the matching workspace routes and permissions.

Handover checklist keys are API fields; clients should display localized labels rather than exposing raw keys. Photos are uploaded separately after creating the handover and remain private. The API allows at most 10 photos per handover, in batches of up to 5 images, each up to 10 MB. The API exposes SHA-256 for integrity review. A damage flag is evidence only; it does not calculate or deduct a deposit.

## 2026-11-20 — Room seat selection / whole-room booking field mapping

| Screen / concept | API field | Database source | Notes |
|---|---|---|---|
| Property detail — room ID | `rooms[].id` | `property_rooms.id` | Send as `room_id` when creating a booking |
| Room number | `rooms[].room_number` | `property_rooms.room_number` | Display identifier |
| Pricing mode | `rooms[].pricing_unit` | `property_rooms.pricing_unit` | `bed` or `room` |
| Per-bed price | `rooms[].bed_price` | `property_rooms.monthly_price` when pricing_unit=bed | Null for room-priced inventory |
| Whole-room discount | `rooms[].whole_room.discount_percent` | `property_rooms.whole_room_discount_percent` | Percentage only applies to bed-priced rooms |
| Whole-room final price | `rooms[].whole_room.final_price` | Computed by Backend | Display only; server recalculates and snapshots |
| Total physical beds | `rooms[].beds_count` | `property_rooms.beds_count` | Active configured capacity |
| Selectable bed identifier | `rooms[].beds[].id` | `property_room_beds.id` | Send in `bed_ids[]`; never derive this ID from bed_number |
| Visible bed number | `rooms[].beds[].bed_number` | `property_room_beds.bed_number` | Human-readable label |
| Bed state | `rooms[].beds[].status` | Derived from pending/approved active bookings | `available` / `reserved` |
| Bed can be selected | `rooms[].beds[].is_available` | Derived by Backend | Boolean |
| Available count | `rooms[].available_beds` | Derived by Backend | Counts unreserved active beds |
| Reserved count | `rooms[].reserved_beds` | Derived by Backend | Includes pending and approved active bookings |
| Approved occupied count | `rooms[].occupied_beds` | Derived by Backend | Approved bookings only |
| Booking mode | `booking_mode` | `bookings.booking_mode` | `bed` / `whole_room`; null for legacy property-level |
| Selected beds on booking | `beds[].id`, `beds[].bed_number` | `booking_room_beds` + `property_room_beds` | Booking detail/history |
| Rent snapshot | `rent.amount`, `rent.base_amount`, `rent.discount_percent`, `rent.discount_amount`, `rent.bed_numbers` | `bookings.rent_snapshot` | Immutable booking-time calculation |
| Deposit snapshot | `deposit.amount`, `deposit.basis`, `deposit.per_bed_amount`, `deposit.beds_count`, `deposit.terms` | `bookings.deposit_snapshot` | Total per-bed deposit = configured amount × selected bed count; whole-room booking uses all active beds |

**Request mapping:** `booking_mode=bed` requires `bed_ids[]`; `booking_mode=whole_room` prohibits `bed_ids`. Both require `property_id` and `room_id`. Legacy clients may omit `booking_mode` and continue to use `beds_count` for automatic seat assignment.
