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
| code | كود إعلان مطلوب (NOT NULL) وفريد (UNIQUE) وثابت يولده Backend تلقائيًا لكل سجل، سواء `property_type=student` أو `tenant` |
| user_id | FK إلى users.id |
| title | عنوان الإعلان |
| monthly_price | السعر الشهري EGP |
| has_elevator | Boolean nullable؛ true يوجد مصعد، false لا يوجد مصعد، وNULL غير محدد/سجل قديم |
| floor_number | SmallInteger nullable؛ -2 بدروم ثانٍ، -1 بدروم، 0 أرضي، و1 إلى 200 أدوار علوية |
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

## property_code_registry

سجل دائم لأكواد الإعلانات الصادرة، مستقل عن دورة حياة سجل العقار:

| العمود | المعنى |
|---|---|
| id | Primary key متزايد يُستخدم لتكوين الكود |
| property_id | FK nullable وunique إلى properties؛ يصبح NULL عند الحذف النهائي |
| code | كود RNT- متزايد وفريد على مستوى المنصة |
| timestamps | وقت حجز الكود وربطه |

لا يُحذف سجل الكود عند حذف العقار، لذلك لا يعاد إصدار كود قديم. Migration تعبئ السجل لكل الإعلانات الحالية، ثم يقوم Model event بحجز كود تلقائي لكل إعلان جديد.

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

## bookings
جدول مستهدف لطلبات الحجز من الطالب أو المستأجر. اسم `tenant_id` في العقد يشير إلى مقدم الطلب، سواء كان دوره `student` أو `tenant`.

| العمود | المعنى |
|---|---|
| id | Primary key |
| property_id | FK إلى properties.id |
| tenant_id | FK إلى users.id؛ مقدم الطلب student أو tenant |
| status | pending / approved / rejected / cancelled |
| duration_months | عمود legacy nullable محفوظ مؤقتًا للسجلات السابقة فقط؛ لا يُقبل في API ولا يُكتب أو يُعرض في الطلبات الجديدة |
| notes | رسالة اختيارية للمالك؛ nullable |
| timestamps | created_at / updated_at |

قواعد:
- Backend يحدد `tenant_id` من المستخدم المصادق عليه، ولا يقبلها من Flutter.
- المالك يرى الطلبات المرتبطة بعقاراته فقط.
- طلب جديد مسموح فقط لعقار معتمد ومتاح.
- الإلغاء مسموح للطلب Pending فقط.
- المالك يقبل أو يرفض الطلب Pending فقط.
- المحافظة لا تُخزن مرة أخرى في bookings؛ يسترجعها Backend من `users.governorate` لمقدم الطلب.
- `move_in_date` غير موجود في Request أو أعمدة قاعدة البيانات التي حددها العميل؛ لا يضاف قبل تأكيد شاشة Flutter ومتطلب المنتج.

حالة التنفيذ (2026-11-06): تمت إضافة جدول `bookings` بالحقول أعلاه، مع فهارس للمستخدم وتاريخ الإنشاء وللعقار والحالة. لم تتم إضافة قيد يمنع تعدد Pending لنفس المستخدم والعقار لأن DEC-17 لم يُحسم.

## notifications — Laravel Database Notifications
استخدم جدول Laravel القياسي بدل تصميم جدول مخصص مكرر:

| العمود | المعنى |
|---|---|
| id | UUID أو المعرف الذي يوفره Laravel |
| type | اسم Notification class |
| notifiable_type / notifiable_id | المستخدم المستلم |
| data | JSON يتضمن title/body/type ومراجع Booking أو Property |
| read_at | NULL أو وقت القراءة |
| created_at / updated_at | timestamps |

يُعرض `is_read` في API كقيمة مشتقة من `read_at`، ويحسب `unread_count` لكل مستخدم.

## user_fcm_tokens
جدول مستهدف لحفظ FCM Token لكل جهاز:

| العمود | المعنى |
|---|---|
| id | Primary key |
| user_id | FK إلى users.id |
| fcm_token | Firebase device token؛ unique |
| timestamps | created_at / updated_at |

يسمح بأكثر من صف للمستخدم الواحد. Logout يحذف Token المرسل من المستخدم الحالي فقط ولا يحذف Tokens الأجهزة الأخرى.

## property_views

سجل لمنع تكرار مشاهدات العقار حسب المستخدم:

| العمود | المعنى |
|---|---|
| id | Primary key |
| property_id | FK إلى properties.id مع cascade عند الحذف الفعلي |
| user_id | FK إلى users.id مع cascade عند الحذف |
| last_viewed_at | وقت آخر مشاهدة تم احتسابها |
| created_at / updated_at | timestamps |

قيد unique على property_id + user_id؛ يوجد صف واحد لكل مستخدم وعقار، ولا يتم تخزين IP أو Session ID. نافذة منع التكرار الافتراضية 1440 دقيقة ويمكن تغييرها من RENTO_VIEW_DEDUP_MINUTES. عند انتهاء النافذة يتم تحديث last_viewed_at وزيادة properties.views_count مرة أخرى.

## Reviews — Implemented 2026-11-08
جدول `reviews` مرتبط بالحجز والعقار والمراجع:

| العمود | المعنى |
|---|---|
| booking_id | FK فريد إلى bookings؛ الحجز الذي يثبت أهلية إرسال التقييم |
| property_id | FK إلى العقار محل التقييم |
| user_id | FK إلى الطالب أو المستأجر الذي أرسل التقييم |
| rating | عدد صحيح من 1 إلى 5 |
| comment | تعليق اختياري حتى 2,000 حرف |
| status | pending / approved / rejected؛ الافتراضي pending |
| reviewed_by_admin_id | المشرف الذي اتخذ قرار المراجعة، nullable |
| reviewed_at | وقت قرار المراجعة، nullable |
| rejection_reason | سبب الرفض، nullable |
| timestamps | created_at / updated_at |

قيود وفهارس:
- Unique على `booking_id` وUnique على `property_id + user_id`.
- Index على `property_id + status + created_at`.
- لا ينشر API العام إلا السجلات ذات `status=approved`؛ متوسط التقييم والعدد يعتمدان على هذه السجلات فقط.
- حذف الحجز أو العقار أو المستخدم يحذف التقييم المرتبط به، بينما حذف المشرف يترك التقييم ويحذف مرجع المشرف فقط.

## الجداول الأخرى
تغطي الجداول Favorites وReports وproperty_views وAds وLegal Tips والمعاينات حسب المستندات 06 و07 و10. Property Reports تظل مسارًا مستقلًا عن Booking الأساسي.

## العلاقات والقيود
- User 1—N Properties.
- Property 1—1 permanent property_code_registry entry; registry entries survive hard deletion with property_id = NULL.
- Property 1—N PropertyPhotos.
- Property N—N Amenities.
- User 1—N Bookings عبر bookings.tenant_id (مقدم الطلب student أو tenant).
- Property 1—N Bookings عبر bookings.property_id.
- User 1—N Database Notifications عبر notifiable morph relation.
- User 1—N FCM Tokens عبر user_fcm_tokens.
- User 1—1 StudentProfile عند student.
- User 1—N UserDocuments.
- unique email وunique fcm_token.
- Foreign keys وindexes على user_id وis_approved وproperty_type وmonthly_price.
- capacity وhousing_type مطلوبان فقط عند property_type=student.
- rooms_count وbathrooms_count لا يقبلان السالب.
- latitude بين -90 و90 وlongitude بين -180 و180.
- استخدم transactions في إنشاء العقار مع الصور والمرافق وفي مراجعة الإعلان.
## Property Reports — Implemented 2026-11-06

Table: property_reports

- property_id: required FK to properties.
- reporter_id: nullable FK to users; null for manual admin flags.
- created_by_admin_id: nullable FK to users; populated for manual admin flags.
- reason: required string (max 120).
- description: nullable text.
- status: open / under_review / resolved / dismissed; defaults to open.
- admin_note: nullable text.
- resolved_by_admin_id and resolved_at: nullable resolution audit fields.
- Duplicate reports are not blocked until the product defines the policy.

## Deposit Configuration — Property & Booking

تضاف الحقول التالية إلى جدول `properties`:
- `deposit_enabled`: Boolean default false، لتوافق العقارات القديمة.
- `deposit_calculation_type`: fixed أو percentage.
- `deposit_value`: مبلغ ثابت بالجنيه أو نسبة من monthly_price.
- `deposit_basis`: property أو per_person.
- `deposit_installments`: JSON يحوي label وpercentage لكل دفعة، ومجموع النسب 100%.
- `deposit_refundable`: Boolean default true.
- `deposit_terms`: شروط الاسترداد والخصم، nullable.

ويضاف إلى جدول `bookings` حقل JSON nullable باسم `deposit_snapshot` يحفظ إعداد التأمين المحسوب وقت إنشاء الطلب. بذلك لا تتغير الطلبات السابقة عند تعديل إعداد العقار، وتظل السجلات القديمة المتوافقة مع nullable.

لا ينفذ هذا التصميم تحصيلًا ماليًا أو تحويلات أو تقسيم عمولة للمنصة.

## 2026-11-20 — Room seat inventory tables

The seat-level booking feature extends the existing `property_rooms` and `bookings` tables. These are implemented by migration `2026_11_20_000002_add_room_seat_booking_and_full_room_discount.php`; do not treat this logical schema as proof that the migration has run in every environment.

### property_rooms additions

| Column | Type / rule | Meaning |
|---|---|---|
| `whole_room_discount_percent` | DECIMAL(5,2), default 0 | Owner-configured discount percentage for whole-room bookings when the room is priced per bed |
| `deposit_per_bed_amount` | DECIMAL(12,2), nullable | Fixed EGP deposit applied to each bed booked from this room; null keeps the property-level deposit rule, zero explicitly disables deposit for the room |
| `deposit_per_bed_terms` | TEXT, nullable | Room-level deposit terms; when present they override property deposit terms for bookings from this room |

The existing `beds_count` remains the configured active capacity. `monthly_price` remains the per-bed amount for `pricing_unit=bed`, or the full-room amount for `pricing_unit=room`. Migration `2026_11_20_000003_add_per_bed_deposit_to_property_rooms.php` adds the optional per-bed deposit amount and terms; a null amount preserves the existing property-level fallback.

### property_room_beds

One row represents one physical selectable bed in a room.

| Column | Type / rule | Meaning |
|---|---|---|
| `id` | BIGINT primary key | Stable bed identifier sent to Flutter |
| `property_room_id` | FK to `property_rooms.id`, cascade delete | Parent room |
| `bed_number` | UNSIGNED SMALLINT; unique with room | Human-readable sequential bed number |
| `is_active` | BOOLEAN, default true | Whether the physical bed belongs to current active inventory |
| `created_at`, `updated_at` | Timestamps | Audit timestamps |

Indexes: unique `(property_room_id, bed_number)`; index `(property_room_id, is_active)`.

### booking_room_beds

Pivot table connecting one booking to the exact physical beds it reserves.

| Column | Type / rule | Meaning |
|---|---|---|
| `id` | BIGINT primary key | Pivot row |
| `booking_id` | FK to `bookings.id`, cascade delete | Booking |
| `property_room_bed_id` | FK to `property_room_beds.id`, cascade delete | Selected physical bed |
| `created_at`, `updated_at` | Timestamps | Link timestamps |

Constraints: unique `(booking_id, property_room_bed_id)`; index on `property_room_bed_id`.

### bookings addition and lifecycle

| Column | Type / rule | Meaning |
|---|---|---|
| `booking_mode` | Nullable string(24) | `bed` or `whole_room`; remains null for legacy property-level bookings without room inventory |

The existing `beds_count` is the number of concrete beds attached to the booking; selected IDs are stored in `booking_room_beds`. The `rent_snapshot` JSON stores the final amount, base amount, discount percentage/amount, room identity and selected bed numbers so historical bookings do not change when inventory pricing changes.

### Migration behavior

1. Adds the room discount and booking mode columns if missing.
2. Creates the physical bed rows needed to represent every configured room bed, preserving existing bed numbers and appending missing numbers.
3. Backfills pending/approved bookings whose occupancy has not been released. Room-priced historical bookings map to all active beds; bed-priced bookings map to the requested `beds_count` when enough free beds exist.
4. If legacy active bookings cannot be mapped safely, the affected room is guarded against conflicting new booking modes until the old request is resolved.
5. Down migration drops the pivot and bed tables and the two added columns. Review the rollback impact before running it after real reservations have been created.
