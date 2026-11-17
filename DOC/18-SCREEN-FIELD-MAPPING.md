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

PATCH /api/v1/profile يرسل full_name وphone، ويمكنه إرسال governorate اختياريًا. رفع الصورة يتم عبر POST /api/v1/profile/avatar مع multipart key avatar. لا يرسل national_id أو role.

Login Request يضيف fcm_token اختياريًا، وLogin Response يعيده داخل data عند إرساله. Logout Request يرسل fcm_token الخاص بالجهاز الحالي كي يحذفه Backend مع إبطال Sanctum Token.

## 6. Add Property
Common: title، monthly_price، rooms_count، bathrooms_count، property_type (student/tenant)، has_elevator، floor_number، governorate، city، district، address_description اختياري، notes اختياري، latitude، longitude.
- المحافظة: GET /api/v1/lookups/governorates.
- المدينة: GET /api/v1/lookups/cities?governorate={selectedGovernorateValue}؛ لا تعرض Flutter مدن محافظة أخرى.
- يرسل Flutter قيمتي governorate وcity من حقل value، وليس label.
- address_description نص اختياري nullable لوصف الوصول إلى عنوان الشقة (حد أقصى 1,000 حرف).
- `has_elevator`: Toggle/Radio بنعم أو لا، ويرسل `true` أو `false`.
- `floor_number`: Dropdown للأدوار: `-2` بدروم ثانٍ، `-1` بدروم، `0` أرضي، ومن `1` إلى `200` للأدوار العلوية. لا ترسل قيمة العرض العربية؛ أرسل الرقم فقط.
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
| قيمة التأمين | `deposit.amount` | Number، required، مبلغ ثابت بالجنيه المصري |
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

- لا تعرض أو ترسل Flutter حالة تفعيل التأمين أو طريقة الحساب أو أساس الحساب أو الأقساط أو حالة الاسترداد.
- قيمة التأمين مطلوبة عند إنشاء العقار. الشروط اختيارية.
- في تعديل العقار يمكن إرسال القيمة وحدها أو الشروط وحدها؛ أي حقل غير مرسل يحتفظ بقيمته.
- Property Details ونتائج البحث والمفضلة ولوحة الإدارة تعرض `deposit.amount` بالجنيه المصري و`deposit.terms` فقط، مع `deposit.currency = EGP`.
- Booking يحفظ Snapshot من المبلغ والشروط وقت إرسال الطلب. تغيير بيانات العقار لاحقًا لا يغير Snapshot الطلبات السابقة.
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
