# 9. REST API Contract — Flutter ↔ Backend

> هذا هو عقد Flutter العام للشاشات المرسلة، وليس ادعاءً بأن كل Endpoint منفذ بالفعل. Prefix: /api/v1.
>
> مسارات Company Dashboard وPlatform Console داخلية ومحمية ومفصولة عن عقد Flutter العام؛ لا تضفها إلى عميل Flutter باعتبارها مسارات عامة. راجع DOC/21 وDOC/31 لمصادقة Business/Platform Membership ومصفوفة الصلاحيات.

## Response convention
Success: success=true، message، data.
Validation: success=false، message، errors. API HTTP 422 responses use this envelope.
HTTP: 200، 201، 401، 403، 404، 409، 422، 429.

## Welcome / Role Selection
لا يحتاج Endpoint. Flutter يرسل role بقيمة student أو tenant أو owner أو broker في Register.

## Authentication
| Method | Endpoint | Auth | الاستخدام |
|---|---|---|---|
| POST | /api/v1/auth/register | Public | إنشاء حساب |
| POST | /api/v1/auth/login | Public | email, password, remember_me, device_name?, fcm_token? |
| POST | /api/v1/auth/logout | Bearer | fcm_token اختياري لحذف Token الجهاز الحالي ثم إبطال التوكن الحالي |
| GET | /api/v1/auth/me | Bearer | المستخدم الحالي |

Register common: `full_name`, `role`, `gender`, `email`, `phone`, `national_id`, `password`, `password_confirmation`; optional `guardian_phone`, `secondary_phone`, `device_name`, and `fcm_token`.
- Student: `governorate`, `university`, `college`, `academic_year`, optional `smoking_status` (`smoker` or `non_smoker`), `identity_document`, and `verification_document` (multipart).
- Tenant: `governorate`; identity/student documents are not required.
- Owner/Broker: `identity_document` (multipart); no student education fields or governorate.
- Identity documents are private uploads. Registration creates `users.status=pending` and returns no normal application token. Student/Owner/Broker accounts require the identity document to be approved before Admin can approve the account; Students additionally require their student document to be approved.
- Login issues a full token only for an approved account. Pending accounts normally receive HTTP 403 `account_pending`; when one of their required documents has been rejected, login can issue a 30-minute upload-only token with no other API ability. Blocked accounts return HTTP 403 `account_blocked`.
- Successful login updates `last_login_at`; login/logout support optional `fcm_token`.

### FCM Token ضمن Login / Logout
- Login request يدعم `fcm_token` اختياريًا؛ عدم وجود Token (مثل رفض إذن Push) لا يمنع تسجيل الدخول.
- عند إرساله، يحفظ Backend Token الجهاز أو يحدّث ربطه بالحساب.
- Login response يضيف `data.fcm_token` بالقيمة المحفوظة عند إرسال Token.
- Logout request يرسل `fcm_token` الخاص بالجهاز الحالي. يحذف Backend هذا Token المرتبط بالمستخدم المصادق عليه ثم يبطل Sanctum Token الحالي.
- لا يحذف Logout Tokens الأجهزة الأخرى.
- يسمح التصميم بأكثر من FCM Token للمستخدم الواحد.

حالة التنفيذ الحالية موثقة في القسم 16 وما بعده؛ البنود أعلاه تعكس عقد الكود الحالي على main، لا مجرد هدف مستقبلي.

## Password Management
| Method | Endpoint | Auth | Request |
|---|---|---|---|
| POST | /api/v1/auth/password/forgot | Public | email |
| POST | /api/v1/auth/password/verify-otp | Public | email, otp_code |
| POST | /api/v1/auth/password/reset | Reset proof | email, reset_token, new_password, new_password_confirmation |
| POST | /api/v1/auth/password/change | Bearer | current_password, new_password, new_password_confirmation |
| POST | /api/v1/profile/change-password | Bearer | Flutter-compatible alias; uses the same request and controller |
| POST | /api/v1/profile/change-password | Bearer | Alias متوافق مع مسار Flutter الحالي؛ نفس Request ونفس Controller |

OTP أربعة أرقام. Verify يصدر reset_token قصير العمر. Reset لا يستخدم current_password؛ Change Password تتطلبه.

## Profile
| Method | Endpoint | Auth | Request |
|---|---|---|---|
| GET | /api/v1/profile | Bearer | قراءة الملف |
| PATCH | /api/v1/profile | Bearer | full_name, phone, governorate?, `smoking_status?` (Student only) |
| POST | /api/v1/profile/avatar | Bearer | avatar (multipart/form-data) |

الاستجابة لصاحب الحساب تعرض full_name وphone وavatar_url وnational_id للقراءة فقط وفق سياسة الأمان. حقل `smoking_status` اختياري للطالب فقط، وقيمتاه `smoker` و`non_smoker`؛ إرساله عبر PATCH /api/v1/profile يحدث `student_profiles.smoking_status`. يظهر الحقل لصاحب الحساب فقط في `student_profile`، ولا يُكشف في موارد المستخدمين الآخرين أو بيانات الحجز. PATCH يقبل governorate اختيارية (nullable، string بحد أقصى 100 حرف) عند إرسالها من Flutter، ولا يقبل national_id أو role أو email أو avatar. رفع/استبدال الصورة يتم منفصلًا عبر POST /api/v1/profile/avatar باستخدام multipart key avatar.

## Lookup Dropdowns
| Method | Endpoint | الاستخدام |
|---|---|---|
| GET | /api/v1/lookups/governorates | خيارات المحافظات |
| GET | /api/v1/lookups/cities?governorate={value} | خيارات المدن/المراكز التابعة للمحافظة المختارة |
| GET | /api/v1/lookups/colleges | خيارات الكليات |

استجابة المحافظات والمدن تستخدم نفس الشكل: `value` للقيمة التي يرسلها Flutter و`label` للنص المعروض. يجب إرسال قيمة المحافظة الإنجليزية كما وردت من Lookup، ثم تمريرها في `governorate` لجلب المدن التابعة لها. يرفض Backend أي مدينة لا تنتمي للمحافظة المختارة.

## Student Verification
POST /api/v1/profile/verification-document — Student Bearer، multipart key: verification_document. الملف خاص ولا يعاد storage_path أو رابط عام.

## Owner Properties
كل المسارات تتطلب Bearer وحسابًا معتمدًا، وتقبل الدور `owner` أو `broker`. السمسار يستخدم نفس مسارات `/owner/...` ونفس بيانات العقار والحجوزات.

| Method | Endpoint | الاستخدام |
|---|---|---|
| GET | /api/v1/owner/properties | قائمة عقارات المالك |
| POST | /api/v1/owner/properties | إنشاء مسودة |
| GET | /api/v1/owner/properties/{id} | تفاصيل عقار يملكه |
| PATCH | /api/v1/owner/properties/{id} | تعديل |
| POST | /api/v1/owner/properties/{id}/submit | إرسال للمراجعة |
| POST | /api/v1/owner/properties/{id}/photos | رفع صور مصنفة |
| GET | /api/v1/owner/properties/{id}/photos/{photoId} | عرض صورة خاصة يملكها المستخدم |
| DELETE | /api/v1/owner/properties/{id}/photos/{photoId} | حذف صورة |
| PATCH | /api/v1/owner/properties/{id}/availability | available / rented |

Create/Update common: title، monthly_price، rooms_count، bathrooms_count، property_type، `air_conditioning`، `has_elevator?`، `floor_number`، governorate، city، district، `address_description`، notes?، latitude، longitude. حقل `air_conditioning` مطلوب عند إنشاء عقار `tenant` ويقبل `normal` (عادي بدون تكييف) أو `air_conditioned` (مكيف)، ولا يُرسل مع عقارات `student` لأن التكييف فيها يُحدد لكل غرفة من خلال `rooms[].has_ac`. PropertyResource يعيد حالة التكييف من الغرف النشطة عند وجود مخزون غرف، وإلا يعيد اختيار العقار. `monthly_price` مطلوب ورقم موجب في عقارات `tenant`، لكنه اختياري ويقبل `null` في عقارات `student`؛ عند تحديده يجب أن يكون أكبر من صفر. العقار الطلابي الذي لا يملك غرفًا ولا يحتوي على سعر إيجار لا يقبل حجوزات حتى ضبط السعر. في العقار الذي يحتوي على غرف، أسعار الغرف هي أساس الحجز ويحدّث Backend سعر العقار من أقل سعر غرفة نشطة. عند إنشاء إعلان جديد، `floor_number` و`address_description` مطلوبان؛ كما يتحقق Endpoint الإرسال للمراجعة من وجودهما حتى للإعلانات المحفوظة كمسودات قديمة. `floor_number` عدد صحيح من -2 إلى 200. `address_description` نص من 5 إلى 1,000 حرف. `has_elevator` اختياري ويقبل Boolean أو null. يظل `floor_number` و`address_description` قابلين للإرجاع كـ null في السجلات القديمة التي أُنشئت قبل هذا الشرط، لكن لا يُسمح بإنشاء إعلان جديد ناقصهما. في التعديل يمكن تغيير العنوان التفصيلي، ولا يُسمح بإرساله فارغًا إلا وفق قواعد تحديث الإعلان الحالية؛ يجب إرسال المدينة مع المحافظة عند تغيير المحافظة. يعيد PropertyResource الحقول `has_elevator` و`floor_number` و`floor_label`. لا يرسل Flutter حقل `code`؛ Backend يولّده تلقائيًا ويعيده مع العقار في كل PropertyResource.

قاعدة الكود: كل سجل إعلان ينشئه Owner أو Broker عبر هذا المسار يأخذ كودًا فريدًا واحدًا، سواء كان `property_type=student` أو `property_type=tenant`. الطالب والمستأجر هما جمهور/مقدما طلب الحجز وفق الصلاحيات الحالية، ولا يتغير توزيع الصلاحيات بهذا التعديل. صور الإعلان ومرافقه تتبع نفس سجل العقار ولا تأخذ أكوادًا مستقلة. عمود الكود مطلوب وفريد في قاعدة البيانات، ويظل محجوزًا بعد الحذف ولا يعاد استخدامه.

ملاحظة: أي استجابة تعرض عقارًا داخل الحجوزات أو البلاغات أو التقييمات تعيد أيضًا `property.code`؛ ويظهر في قوائم المالك والإدارة والبحث.
Student only: capacity (السعة الإجمالية)، housing_type (boys/girls). يضيف PropertyResource قيمة `available_spots` المحسوبة من الحجوزات المقبولة.
لا يمكن تقليل `capacity` إلى رقم أقل من عدد الحجوزات المقبولة، ولا تغيير `property_type` أثناء وجود حجوزات مقبولة. لا يرسل Flutter user_id أو status أو is_approved أو approval_status؛ الحالة يحددها Backend والإدارة فقط.

## Admin — User Account Management
كل المسارات التالية تتطلب Admin Bearer Token:
| Method | Endpoint | الاستخدام |
|---|---|---|
| GET | /api/v1/admin/users?status=pending | قائمة المستخدمين المنتظرين |
| GET | /api/v1/admin/users?status=approved | المستخدمون المعتمدون |
| GET | /api/v1/admin/users?status=blocked | الحسابات الموقوفة |
| GET | /api/v1/admin/users?status=all | كل المستخدمين |
| GET | /api/v1/admin/users/{id} | تفاصيل الحساب وسجل الحالة |
| POST | /api/v1/admin/users/{id}/approve | اعتماد أو إعادة تفعيل الحساب |
| POST | /api/v1/admin/users/{id}/block | إيقاف الحساب مع reason |

يدعم GET /admin/users فلاتر role وsearch وlogin_state=entered|never_entered. يعرض last_login_at؛ NULL تعني عدم وجود تسجيل دخول ناجح. Block يحذف كل Tokens للمستخدم فورًا.

## Admin Moderation — Properties
| Method | Endpoint | الاستخدام |
|---|---|---|
| GET | /api/v1/admin/properties/pending | قائمة المراجعة |
| GET | /api/v1/admin/properties/{id} | تفاصيل العقار |
| POST | /api/v1/admin/properties/{id}/approve | اعتماد، status=approved |
| POST | /api/v1/admin/properties/{id}/cancel | إلغاء مع reason، status=cancelled |

تتطلب Admin authorization وتسجيل admin_id ووقت القرار. مسار /reject القديم ما زال Alias مؤقتًا لـ/cancel للتوافق مع عملاء API السابقين. وتوجد كذلك مسارات /api/v1/admin/properties/{id}/photos/{photoId} لعرض الصور الخاصة أثناء المراجعة، وGET /api/v1/admin/student-documents ثم approve/reject/{document} لمراجعة إثبات الطالب، وGET/POST/PATCH/DELETE /api/v1/admin/amenities لإدارة المرافق.

## Admin Property & Booking Details — 2026-11-14

Admin property and booking detail endpoints expose the following operational fields to an authenticated administrator:

- `GET /api/v1/admin/properties/{id}`: `data.property` includes `has_elevator`, `floor_number`, Arabic `floor_label`, and the simple `deposit` object (`amount`, `currency=EGP`, `terms`).
- `GET /api/v1/admin/bookings` and `GET /api/v1/admin/bookings/{id}`: the nested `property` payload includes `has_elevator` and `floor_number`. Its `deposit` field is the saved `bookings.deposit_snapshot` from request creation, not a recalculation from the property's current settings. It can be null for legacy bookings created before deposit snapshots were introduced.

These are additive administrator-facing detail fields. The simplified deposit representation is shared with the public and owner property resources; owner booking decisions remain unchanged.

## Public Properties / Search
| Method | Endpoint | الاستخدام |
|---|---|---|
| GET | /api/v1/properties | بحث وقائمة العقارات المعتمدة |
| GET | /api/v1/properties/{id} | Public safe details for approved property; guest access is allowed, private location and contacts are role/booking-gated |

Query fields implemented: `q` (يشمل البحث بعنوان الإعلان أو كوده أو منطقته أو ملاحظاته), `district`, `governorate`, `city`, `property_type`, `min_price`, `max_price`, `min_rooms`, `capacity`, `min_capacity`, `max_capacity`, `housing_type`, `air_conditioning=normal|air_conditioned`, `include_rented`, `sort`, and `per_page` (max 50).

- `capacity` (مفتاح التوافق مع Flutter الحالي) و`min_capacity` كلاهما يحددان **الحد الأدنى للأماكن المتبقية** في السكن الطلابي، وليس السعة الأصلية. `capacity=0` يعني عدم وضع حد أدنى، و`capacity=1` يعرض أي سكن به مكان واحد أو أكثر، و`capacity=3` يعرض ما تبقى به 3 أماكن أو أكثر. عند إرسال الاسمين معًا يطبق Backend القيمة الأكبر.
- `max_capacity` يحدد الحد الأعلى للأماكن المتبقية، ويجب ألا يقل عن أي حد أدنى مرسل.
- السعة الأصلية في العقار تظل متوافقة مع الإعلانات القديمة. عند وجود غرف، `available_spots` يساوي مجموع أسرة الغرف النشطة ناقص `beds_count` للحجوزات المعتمدة في هذه الغرف. دون مخزون غرف، يستخدم Backend `properties.capacity` ناقص مجموع `beds_count` للحجوزات المعتمدة. الطلبات `pending` و`rejected` و`cancelled` لا تستهلك أماكن.
- البحث العادي لا يعرض السكن الذي امتلأ (`available_spots=0`) أو الذي ضبطه المالك كمؤجر (`availability_status = 'rented'`). عند اعتماد آخر مكان تُحوّل حالة العقار تلقائيًا إلى `rented`. كما يمنع Backend قبول حجوزات تتجاوز السعة المتاحة.

- `governorate`: يقبل القيمة الإنجليزية `value` من `GET /api/v1/lookups/governorates` أو الاسم العربي `label` الظاهر للمستخدم.
- `city`: يقبل القيمة الإنجليزية `value` من `GET /api/v1/lookups/cities?governorate={governorate}` أو الاسم العربي `label`. يجب إرسال المحافظة عند إرسال المدينة، ويتحقق Backend أن المدينة تابعة للمحافظة المختارة.
- يمكن إرسال المحافظة وحدها لعرض كل العقارات داخلها، أو المحافظة والمدينة معًا لتضييق النتائج. الفلتران اختياريان ويمكن دمجهما مع بقية فلاتر البحث.
- أمثلة: `GET /api/v1/properties?governorate=Beheira&city=Damanhur` أو `GET /api/v1/properties?governorate=البحيرة&city=قسم%20دمنهور`.

Role visibility:
- Search remains public for guests; authenticated Flutter requests may send the existing Bearer token without making the endpoint mandatory-authentication.
- يظهر `governorate` و`city` في بيانات العقار العامة. أما `address_description` و`latitude` و`longitude` فتُخفى بإرجاع `null` إلى أن يكون للمستخدم الحالي طلب إيجار معتمد على العقار، أو يكون هو Owner/Broker صاحب الإعلان، أو Admin. الحقل `location_visible` يوضح حالة إتاحة الموقع.
- بعد اعتماد المالك أو السمسار لطلب الإيجار، تظهر بيانات الموقع الدقيقة لمقدم الطلب المقبول في Property Details وBooking List وBooking Details.
- A `tenant` account receives only `property_type=tenant` apartments, even if the client explicitly requests `property_type=student`.
- A `student` account can discover both regular apartments (`tenant`) and student housing (`student`). `housing_type=boys|girls` only distinguishes student-housing gender categories.
- A `broker` account cannot see its own listings in public discovery, like an `owner`, but can manage its listings through the existing owner property and booking endpoints.
- The same visibility rule applies to property details and public property-photo URLs. A tenant receives 404 for a student-housing detail/photo URL.

## Favorites
تتطلب Bearer Token وحسابًا معتمدًا، وتسمح للأدوار `student` و`tenant` و`owner` و`broker`.

| Method | Endpoint | الاستخدام |
|---|---|---|
| GET | /api/v1/favorites | قائمة المفضلة للمستخدم الحالي |
| POST | /api/v1/favorites | إضافة عقار إلى المفضلة؛ Request: property_id |
| DELETE | /api/v1/favorites/{property_id} | إزالة عقار من المفضلة |

- إضافة العقار تقتصر على العقارات المعتمدة وغير المؤرشفة، وتكرار الإضافة آمن ولا ينشئ سجلًا مكررًا.
- القائمة تعرض أحدث العناصر أولًا مع Pagination.
- بيانات المالك داخل Favorite Response تقتصر على `full_name` و`phone` فقط، دون `id` أو `email`.
- لا تظهر العقارات المؤرشفة أو غير المعتمدة في القائمة، لكن يمكن إزالة سجل المفضلة الخاص بها.
- حساب `tenant` لا يستطيع إضافة سكن الطلبة للمفضلة، كما تُخفى أي سجلات مفضلة قديمة تخص سكن الطلبة من قائمته. الطالب والمالك يحتفظان بسلوك المفضلة الحالي.

## Booking Requests — Implemented
**مسارات مقدم الطلب** تتطلب Bearer وحسابًا معتمدًا ودور `student` أو `tenant` أو `owner` أو `broker`. المالك والسمسار يستطيعان أيضًا إرسال طلب استئجار لعقار مستخدم آخر بنفس الصلاحيات. **مسارات إدارة طلبات الإعلان** تتطلب دور `owner` أو `broker`.

### Student / Tenant
| Method | Endpoint | Request / الاستخدام |
|---|---|---|
| POST | /api/v1/bookings | `property_id` مطلوب؛ `notes` اختياري |
| GET | /api/v1/bookings | قائمة طلبات المستخدم الحالي؛ status وpage اختياريان |
| GET | /api/v1/bookings/{id} | تفاصيل طلب يخص المستخدم الحالي |
| DELETE | /api/v1/bookings/{id} | إلغاء طلب Pending فقط |

Create Request:
```json
{
  "property_id": 5
}
```

Create Response: HTTP 201، ويعيد `id` و`status=pending` و`property_id` و`notes` (إن أُرسلت) و`created_at`. لا يرسل العميل مدة إيجار ولا يعيدها API.
لا يمكن للمستخدم إنشاء أكثر من طلب نشط (pending أو approved) للعقار نفسه؛ يمكنه التقديم مرة أخرى بعد أن يصبح الطلب السابق `rejected` أو `cancelled`. كل طلب مقبول يحجز مكانًا واحدًا من السعة الطلابية.

حساب `tenant` يمكنه إنشاء حجز للشقق العادية فقط (`property_type=tenant`). حساب `student` يستطيع الحجز من الفئتين، بما فيهما سكن الطلبة. حسابا `owner` و`broker` يمكنهما إرسال طلب حجز لعقار يملكه مستخدم آخر مثل بعضهما. كما لا تظهر للمستأجر العادي سجلات الحجز القديمة المرتبطة بسكن الطلبة في سجل الطلبات أو تفاصيلها.

List Response: `success`، `data[]`، `meta`. كل عنصر يتضمن بيانات الطلب وملخص العقار (`id` و`code` و`title` و`district` و`governorate` و`city` و`monthly_price` و`cover_photo` إن وجدت). يظهر `address_description` و`latitude` و`longitude` فقط عندما يكون الطلب `approved`، وإلا ترجع قيمها `null` و`location_visible=false`. Detail Response يتبع قاعدة الإظهار نفسها ويضيف بيانات تواصل المالك (`full_name` و`phone`) بعد الموافقة.

Filter `status` يقبل `pending` و`approved` و`rejected` و`cancelled`. الإلغاء مسموح فقط عندما تكون الحالة `pending`؛ الحالات النهائية لا تقبل الإلغاء.

### Owner
| Method | Endpoint | Request / الاستخدام |
|---|---|---|
| GET | /api/v1/owner/bookings | قائمة الطلبات الواردة لعقارات المالك أو السمسار؛ status وproperty_id وpage اختيارية |
| PATCH | /api/v1/owner/bookings/{id}/approve | قبول طلب Pending يخص عقارًا يملكه المستخدم (Owner أو Broker) |
| PATCH | /api/v1/owner/bookings/{id}/reject | رفض طلب Pending يخص عقارًا يملكه المستخدم |

Owner List Response:
- بيانات الطلب: `id` و`status` و`created_at` و`notes`.
- مقدم الطلب تحت المفتاح `tenant`: `id` و`full_name` و`phone` و`role` و`governorate`.
- العقار تحت المفتاح `property`: `id` و`code` و`title` على الأقل.
- `tenant.governorate` تأتي من `users.governorate` لكل من student وtenant؛ لا تنشئ نسخة منها في bookings.

كل عمليات approve/reject تتحقق من ملكية العقار ومن أن الحالة الحالية Pending، وتعيد HTTP 200 عند النجاح. لا يُسمح للمالك بالتصرف في طلب يخص عقار مستخدم آخر.

**نقاط لم تعتمد بعد:** `move_in_date` ظاهر في مثال العميل فقط ولم يرد في Request أو الأعمدة المقترحة؛ لا يدخل العقد الفعلي قبل تأكيده. في السكن الطلابي، كل حجز `approved` يستهلك مكانًا واحدًا، وعند امتلاء السعة تتحول حالة العقار تلقائيًا إلى `rented`.

ملاحظة التنفيذ (2026-11-06): مسارات Booking واختباراتها منفذة. قوائم الطالب/المستأجر والمالك تستخدم Pagination افتراضيًا 20 عنصرًا؛ لا ترجع موارد الحجز بريدًا إلكترونيًا، ويظل `tenant.governorate` قراءة مباشرة من المستخدم. أحداث الحجز تنشئ Database Notifications، ويُرسل Push عند تهيئة FCM وتشغيل Queue Worker.


## Property Reviews — Implemented

### Student / Tenant
تتطلب مسارات التقييم Bearer Token وحسابًا معتمدًا ودور `student` أو `tenant`.

| Method | Endpoint | Request / الاستخدام |
|---|---|---|
| GET | /api/v1/properties/{property}/reviews | قائمة التقييمات المعتمدة للعقار؛ `per_page` اختياري (1–50) |
| GET | /api/v1/bookings/{booking}/review | التحقق من أهلية التقييم وعرض تقييم المستخدم الحالي للعقار إن وجد |
| POST | /api/v1/bookings/{booking}/review | إرسال تقييم مرتبط بحجز مقبول؛ `rating` و`comment?` |

Create Request:
```json
{
  "rating": 5,
  "comment": "الشقة نظيفة والتعامل ممتاز."
}
```

- `rating`: عدد صحيح من 1 إلى 5.
- `comment`: اختياري، nullable، بحد أقصى 2,000 حرف.
- Backend يستنتج `user_id` و`property_id` من الحجز المملوك للمستخدم؛ لا يقبل هذه القيم من Flutter.
- لا يقبل Backend تقييم حجز غير `approved`، أو عقار غير معتمد، أو عقار يملكه المراجع.
- مراجعة واحدة فقط لكل مستخدم لكل عقار، حتى لو كان لديه أكثر من حجز على العقار.
- التقييم الجديد يبدأ `pending`؛ لا يظهر في القائمة العامة قبل اعتماد الإدارة.
- استجابة GET الخاصة بالحجز تتضمن `can_review` و`review` الحالية (status/rejection_reason عند وجودها).

Public reviews response يتضمن `data[]` و`meta` و`summary.average` و`summary.count`. لا يعرض إلا التقييمات المعتمدة، ومتوسط النجوم يحسب منها فقط. Property search/detail response يضيف `rating_summary.average` و`rating_summary.count`.

### Admin Review Moderation
كل المسارات التالية تتطلب Admin Bearer Token وتُسجل في Admin Activity Log:

| Method | Endpoint | الاستخدام |
|---|---|---|
| GET | /api/v1/admin/reviews?status=pending | قائمة التقييمات المعلقة افتراضيًا |
| GET | /api/v1/admin/reviews?status=approved | التقييمات المعتمدة |
| GET | /api/v1/admin/reviews?status=rejected | التقييمات المرفوضة |
| GET | /api/v1/admin/reviews?status=all | كل التقييمات؛ يدعم search وproperty_id |
| GET | /api/v1/admin/reviews/{id} | تفاصيل التقييم |
| POST | /api/v1/admin/reviews/{id}/approve | اعتماد ونشر التقييم المعلق |
| POST | /api/v1/admin/reviews/{id}/reject | رفض التقييم المعلق؛ Request: reason مطلوب |

- قرار المراجعة متاح للتقييمات `pending` فقط. محاولة القرار مرة ثانية تعيد HTTP 409.
- الرفض يتطلب `reason` من 3 إلى 1,000 حرف.
- لا توجد واجهة تعديل/حذف ذاتي للتقييم في MVP.
- أهلية التقييم الحالية تعتمد على موافقة المالك على الحجز، ولا تعتبر ذلك دليلًا على اكتمال الإيجار. يمكن إضافة تأكيد إتمام الإيجار لاحقًا دون تغيير مسارات القراءة والإدارة.


## Notifications — Implemented
كل المسارات تتطلب Bearer وحسابًا معتمدًا، وتعرض إشعارات المستخدم الحالي فقط.

| Method | Endpoint | Request / الاستخدام |
|---|---|---|
| GET | /api/v1/notifications | قائمة الإشعارات؛ `is_read=0|1` و`page` اختياريان |
| PATCH | /api/v1/notifications/{id}/read | تعليم إشعار المستخدم الحالي كمقروء |
| PATCH | /api/v1/notifications/read-all | تعليم كل إشعارات المستخدم الحالي كمقروءة |

Response list: `success`، `unread_count`، `data[]`، `meta`. كل عنصر يعرض `id` و`title` و`body` و`type` و`is_read` و`created_at` و`data`.

أنواع الإشعارات:
- `booking_received`: المالك عند إنشاء طلب.
- `booking_approved` / `booking_rejected`: مقدم الطلب بعد قرار المالك.
- `booking_cancelled`: المالك عند إلغاء Pending.
- `property_approved` / `property_rejected`: المالك بعد قرار الإدارة.

تستخدم Database Notifications القياسية في Laravel؛ `is_read` قيمة مشتقة من `read_at`.

ملاحظة التنفيذ (2026-11-06): Notification endpoints والأحداث المذكورة أعلاه مضافة. `is_read` مشتق من `read_at`، والقراءة محصورة في إشعارات المستخدم الحالي. Login/Logout يقبلان `fcm_token` اختياريًا؛ عدم إرساله يحافظ على سلوك العملاء الحاليين. Push delivery يتطلب إعداد Service Account وQueue Worker.

## Property Reports & Admin Flags

All endpoints require an approved Sanctum account except where role middleware further restricts access.

| Method | Endpoint | Authorization | Purpose |
|---|---|---|---|
| POST | /api/v1/properties/{property}/reports | student, tenant, owner, broker | Submit a report about an approved, non-archived property |
| GET | /api/v1/admin/reports | admin | List reports; optional status, property_id, page |
| POST | /api/v1/admin/reports | admin | Create a manual property flag; requires property_id, reason; description optional |
| PATCH | /api/v1/admin/reports/{id}/status | admin | Update status; optional admin_note |

User report Request:
- reason: required free text, 3–120 characters.
- description: optional nullable text, up to 2,000 characters.
- reporter_id, created_by_admin_id, status, admin_note, and resolution fields are server-controlled and are not accepted from the user.

Admin statuses: open, under_review, resolved, dismissed.

Manual admin reports are created with reporter_id = null and created_by_admin_id set from the authenticated admin. Resolving or dismissing records resolved_by_admin_id and resolved_at; moving back to open or under_review clears those fields.

Reporter identity is visible to admins only. No owner-facing report endpoint is provided. Duplicate-report prevention is not yet enforced because the product policy remains undecided.

## Owner Contact — Property Response
في تفاصيل العقار، يعرض `owner` الحقول `id` و`full_name` و`phone` فقط. لا يعرض PropertyResource البريد الإلكتروني. قائمة البحث العامة لا تحمّل علاقة owner ولا تعرض بيانات تواصل.

## FCM Device Tokens — Implemented
- Login يستقبل `fcm_token` اختياريًا ويحفظه ويرجعه داخل `data.fcm_token`.
- Logout يستقبل `fcm_token` للجهاز الحالي ويحذفه للمستخدم الحالي، ثم يبطل Sanctum Token.
- التخزين في `user_fcm_tokens` يدعم عدة أجهزة لكل مستخدم.
- يمكن إضافة POST /api/v1/notifications/fcm-token كمسار تسجيل/تحديث مستقل عند الحاجة، لكنه لا يغني عن دعم Login/Logout المطلوب من العميل.
- يتطلب Push الفعلي إعداد Firebase Admin credentials وخدمة إرسال من Backend.

حالة التنفيذ (2026-11-06): Booking وDatabase Notifications وFCM token lifecycle وFCM HTTP v1 sender منفذة في `main`. التوصيل الفعلي لـ Push يحتاج Firebase Service Account credentials خارج Git وQueue Worker واختبار جهاز فعلي. مسار `/profile/change-password` متاح كـ Alias للمسار الأصلي.

## Security
صور العقارات ترفع إلى private storage. يعاد رابط خاص للمالك صاحب العقار وللإدارة، ورابط عام فقط إذا كان العقار معتمدًا. لا تثق في user_id أو role أو is_approved من العميل. لا ترجع password أو OTP أو national_id في نتائج عامة. تحقق من الملفات والإحداثيات والملكية. استخدم Policies أو Package صلاحيات مع tests لكل دور.

## Property Deposit Contract

عند إنشاء العقار يجب إرسال قيمة التأمين داخل كائن `deposit`. قيمة التأمين إلزامية ومبلغ ثابت بالجنيه المصري، أما الشروط فاختيارية:

```json
{
  "deposit": {
    "amount": 1500,
    "terms": "شروط التأمين المتفق عليها بين المالك والمستأجر."
  }
}
```

- `deposit.amount`: اختياري عند `POST /api/v1/owner/properties`. في عقارات `student` يقبل `null` صراحةً لتعطيل تأمين العقار؛ وعند حذفه مع وجود سعر إيجار يستخدم Backend إيجار شهر واحد كقيمة افتراضية. في عقارات `tenant` يظل المبلغ، إن أُرسل، رقمًا موجبًا حتى منزلتين عشريتين. لا يمكن إرسال مبلغ تأمين موجب عندما يكون `monthly_price=null`. القيمة الصريحة `null` لا تتحول إلى صفر.
- `deposit.terms`: نص اختياري حتى 2,000 حرف. يمكن تركه فارغًا أو حذفه.
- عند `PATCH /api/v1/owner/properties/{id}` يمكن إرسال `deposit.amount` وحده أو `deposit.terms` وحده. الحقل غير المرسل يحتفظ بقيمته الحالية.
- لا ترسل Flutter حقول `enabled` أو `calculation_type` أو `basis` أو `installments` أو `refundable`. لم تعد جزءًا من عقد التأمين.
- PropertyResource يعيد `amount` و`currency=EGP` و`terms` و`is_offer`. تكون `is_offer=false` عند استخدام إيجار شهر كقيمة افتراضية، و`true` عندما يرسل المالك مبلغًا ثابتًا أو `null` صراحةً كاختيار للتأمين. في العقار الطلابي ذي السعر `null` يكون مبلغ التأمين المعاد `null` ما لم يُحسب لاحقًا من سعر غرفة عند الحجز؛ ولا توجد حالة تفعيل أو تحصيل تلقائي.
- عند إنشاء Booking يحفظ Backend نسخة ثابتة من مبلغ التأمين وشروطه في `bookings.deposit_snapshot`، ويعيدها في `data.booking.deposit` وكذلك `property.deposit` في قوائم وتفاصيل الطلبات. تعديل العقار لاحقًا لا يغير الطلبات السابقة.
- لم يتم حذف أعمدة الإعدادات القديمة من قاعدة البيانات في هذه المرحلة. تُستخدم الهجرة الجديدة عمودًا مستقلًا للمبلغ الثابت، وتحوّل تلقائيًا فقط الإعدادات القديمة ذات الأساس `property` التي يمكن تحويلها دون تخمين. الإعدادات القديمة لكل فرد تحتاج مراجعة/إعادة إدخال من المالك.
- لا يتم تحصيل التأمين أو تنفيذ مدفوعات إلكترونية في هذا التعديل.


## Appendix — Historical requested API scope (original intake snapshot)
This appendix preserves the original 2026-11-17 feature brief as historical context. Its proposed endpoints and field names are superseded by the actual implementation contract in the main sections and the implementation snapshots in sections 16 onward. Do not build against proposed paths here when a current route is documented above.

### Public property detail
- Original intake observation: property detail was previously authenticated.
- Implemented later: the same `GET /api/v1/properties/{id}` read URI is now public for approved/published listings and returns role-safe fields. Write routes remain protected.
- Hide owner private phone/email, exact private address, ID documents, moderation fields, internal notes and booking records from guests.
- An unauthenticated write action continues returning the standard 401 response. Flutter should return to sign-in and only retry after explicit user confirmation.

### Google sign-in and profile completion
| Method | Proposed endpoint | Auth | Purpose |
|---|---|---|---|
| POST | `/api/v1/auth/google` | Public, rate-limited | Verify Google ID token server-side; begin sign-in or restricted onboarding |
| GET | `/api/v1/profile/completion` | Onboarding grant / Bearer | Return required missing fields |
| PATCH | `/api/v1/profile/completion` | Restricted onboarding grant | Complete profile without bypassing account approval |
| POST | `/api/v1/profile/documents/identity` | Restricted onboarding or approved Bearer as policy allows | Private identity document submission |
| PATCH | `/api/v1/profile/contacts` | Bearer | Optional parent/guardian and secondary phone |

Google token verification must validate signature, issuer, audience, expiry and verified email. Never auto-link an existing password account only because email values match. Admin role cannot be created by public Google sign-in. Any onboarding grant must have narrow abilities and expiry.

### Student profile
Proposed additive fields: `university`, `academic_year`, `guardian_phone` (optional), `secondary_phone` (optional). Preserve existing `college` as the current faculty/college mapping. Religion is excluded until legal/privacy approval.

### Property rooms and photos
| Method | Proposed endpoint | Purpose |
|---|---|---|
| POST | `/api/v1/properties/{property}/rooms` | Add a room |
| PATCH | `/api/v1/properties/{property}/rooms/{room}` | Update room details |
| DELETE | `/api/v1/properties/{property}/rooms/{room}` | Archive under historical-booking rules |
| POST | `/api/v1/properties/{property}/rooms/{room}/photos` | Upload multiple room photos |

Room attributes include room number, pricing unit (room/bed), rent, beds/capacity, window, balcony, AC, fan, private bathroom, desk, wardrobe and availability. Multiple images are supported for each room and property-level space. Existing property-photo routes remain compatible.

### Owner combined screen and statistics
| Method | Proposed endpoint | Purpose |
|---|---|---|
| GET | `/api/v1/owner/dashboard` | Owner-scoped counts and occupancy summary |
| GET | `/api/v1/owner/dashboard/properties` | Filter/list summaries for the My Listings and Statistics tabs |

Metrics must distinguish total, student-visible, hidden/unavailable, under-review, rejected, pending requests, accepted booking requests, occupied places and total capacity. Do not label accepted bookings as current residents until Rental/Check-in exists.

### Support and social settings
| Method | Proposed endpoint | Purpose |
|---|---|---|
| GET | `/api/v1/public/contact-settings` | Active public WhatsApp, TikTok, Facebook, Instagram, email and general contact links |
| POST | `/api/v1/support/tickets` | Submit a support request (guest policy to be decided) |
| GET | `/api/v1/support/tickets` | List only the authenticated user's tickets |

Public settings must be sanitized and Admin-managed. Support tickets require rate limits, spam controls, validation, private attachments and owner isolation.

### Finance and commission scope
Kashier endpoints and verification contract are specified in DOC/34 and remain unimplemented. Release-one student charge and release-two broker/owner/student percentages must be modeled separately. No charge can be created until amount, payer, trigger, discount base and refund rules are approved. A broker's negotiated commission offer remains pending Admin review until explicitly approved.

**Status:** Every endpoint and field in this appendix is proposed. Implemented/current endpoints remain those documented in the main body above and the current code baseline.


## Requested feature implementation endpoints — 2026-11-17

The following additive routes now exist on main (they remain unverified by tests until the owner runs them):

| Method | Endpoint | Purpose |
|---|---|---|
| POST | /api/v1/auth/google | Verify Google ID token; sign in linked account or begin profile completion |
| POST | /api/v1/auth/google/complete | Complete role-specific profile and private document upload |
| POST | /api/v1/auth/google/link | Link verified Google account to authenticated matching-email account |
| GET | /api/v1/lookups/universities | Return university lookup values |
| GET | /api/v1/lookups/academic-years | Return academic-year values |
| POST | /api/v1/profile/identity-document | Upload private ID card for existing approved student/owner/broker |
| GET/POST/PATCH/DELETE | /api/v1/owner/properties/{property}/rooms | Owner room inventory CRUD |
| POST | /api/v1/owner/properties/{property}/photos | Upload multiple property/room photos with optional room_id and space_label |
| PATCH | /api/v1/owner/properties/{property}/visibility | Hide/restore an owner's public listing |
| GET | /api/v1/owner/dashboard | Two-tab metadata, owner counts and occupancy summary |
| GET | /api/v1/owner/dashboard/properties?filter=... | Owner listings with all/student/hidden/pending/rejected filters |
| GET | /api/v1/contact | Read configured WhatsApp/social/email links |
| POST | /api/v1/support/tickets | Public rate-limited support form |
| GET/PATCH | /api/v1/admin/support-tickets | Admin ticket inbox/details/reply/status |
| GET | /api/v1/commission-policy | Return configured v1 and inactive v2 policy values |
| GET/POST | /api/v1/broker/commission-offers | List and submit negotiated broker offers |
| GET/POST | /api/v1/admin/broker-commission-offers | Admin review/approve/reject broker offers |
| GET | /api/v1/payments/methods | Read Kashier merchant-enabled payment methods |
| POST | /api/v1/payments/checkout-sessions | Create server-calculated student fee hosted checkout |
| GET | /api/v1/payments/{payment} | Read payment and reconcile pending state against Kashier |
| POST | /api/v1/webhooks/kashier | Verify and process Kashier payment/refund webhooks |
| GET | /api/v1/admin/identity-documents | Admin identity document inbox |
| GET/POST | /api/v1/admin/identity-documents/{document}/... | Protected identity file, approve and reject operations |
| GET | /api/v1/admin/payments | Admin payment list and reconciliation details |

Guest property detail remains public and safe. Mutations, favorites and booking/report actions remain protected by existing Sanctum/account middleware. Guest-to-login action continuation requires Flutter client state and is not supplied by a server endpoint alone.

**Important:** Kashier student-fee checkout remains disabled by default; no production credentials or Fawry availability are assumed. Version-2 percentage settings are informational only and do not create payable ledger entries.



## Actual additive contracts implemented on main — 2026-11-17

The paths below are implemented in `routes/api.php`. All IDs are scoped by the authenticated owner/admin where applicable.

### Guest, Google and profile

| Method | Endpoint | Authentication / behavior |
|---|---|---|
| GET | `/api/v1/properties` | Public safe search; authenticated Student results are restricted to matching student-housing gender |
| GET | `/api/v1/properties/{id}` | Public safe property detail; exact address/contact remain protected |
| POST | `/api/v1/auth/google` | Public, rate-limited; verifies Google ID token, signs into linked account or issues a short-lived profile-completion grant |
| POST | `/api/v1/auth/google/complete` | Public, rate-limited, one-use grant; role fields and private identity documents required by role; account stays pending |
| POST | `/api/v1/auth/google/link` | Authenticated, approved account; link only a verified Google identity whose email matches the signed-in account |
| GET | `/api/v1/lookups/universities` | Public lookup derived from configured college/university mappings |
| GET | `/api/v1/lookups/academic-years` | Public controlled academic-year lookup |
| PATCH | `/api/v1/profile` | Existing authenticated profile route; additive guardian/secondary phone and student education fields |
| POST | `/api/v1/profile/verification-document` | Sanctum authenticated; approved account or restricted `student-verification:upload` token after a rejected student document |
| POST | `/api/v1/profile/identity-document` | Sanctum authenticated; approved account or restricted `identity-document:upload` token after a rejected ID card |

Google onboarding fields: `role`, `gender`, `phone`, `national_id`; `governorate` for Student/Tenant; `university`, `college`, `academic_year` for Student; optional `guardian_phone` and `secondary_phone`; `identity_document` for Student/Owner/Broker; `verification_document` for Student. Profile completion does not approve an account or bypass moderation.

When a pending account has a rejected identity/student document, password or linked-Google sign-in can return a 30-minute token with only the applicable document-upload ability. It cannot access the rest of the approved-account API group.

### Property, room and media

| Method | Endpoint | Purpose |
|---|---|---|
| POST | `/api/v1/owner/properties` | Create listing; new submissions require governorate, city, district, detailed address and floor |
| GET/PATCH/DELETE | `/api/v1/owner/properties/{property}` | Existing owner-scoped property management |
| POST | `/api/v1/owner/properties/{property}/submit` | Submit for moderation; detailed address and floor are checked |
| GET | `/api/v1/owner/properties/{property}/rooms` | Read room/bed inventory: Student sees matching public student housing, Tenant sees regular apartments only, Owner/Broker see their own drafts and other approved public listings |
| POST | `/api/v1/owner/properties/{property}/rooms` | Owner/Broker create rooms only on their own listing |
| PATCH/DELETE | `/api/v1/owner/properties/{property}/rooms/{room}` | Owner/Broker update/delete rooms on their own listing; historic booking rules apply |
| POST | `/api/v1/owner/properties/{property}/photos` | Multiple categorized photos; optional `room_id` and `space_label` |
| PATCH | `/api/v1/owner/properties/{property}/visibility` | Owner hide/restore |
| POST | `/api/v1/bookings` | Optional `room_id` and `beds_count`; server prices and snapshots rent/deposit |
| PATCH | `/api/v1/owner/bookings/{booking}/approve` | Owner approval rechecks room/gender/capacity under locks |

Room payload: `name`, `monthly_price`, `pricing_unit=bed|room`, `beds_count`, `has_window`, `has_balcony`, `has_ac`, `has_fan`, `has_private_bathroom`, `has_desk`, `has_wardrobe`, `is_active`, `notes`, and linked photos. The GET inventory endpoint is read-only for students/tenants: regular tenants cannot resolve student listings or their beds; students are restricted to the matching boys/girls inventory. Owner/Broker room mutations remain owner-scoped. Existing property-only bookings remain supported for listings without room inventory. A room-based listing must retain at least one room; a room with booking history cannot be deleted.

Deposit defaults to one applicable monthly rent. An explicitly supplied `deposit.amount` is treated as an owner offer and retained; booking snapshots capture the selected room/bed rent and default deposit basis. Existing deposit fields and response envelope remain.

### Owner dashboard

| Method | Endpoint | Purpose |
|---|---|---|
| GET | `/api/v1/owner/dashboard` | Returns `tabs: [my_listings, statistics]`, counts, pending requests, unique students with approved bookings and occupancy |
| GET | `/api/v1/owner/dashboard/properties?filter=...` | Filters: `all`, `student_housing`, `hidden`, `pending_review`, `rejected` |

An approved Booking request is not itself a checked-in resident. The separate Rental lifecycle now handles renter confirmation and mutually confirmed check-in/check-out handovers; occupancy is released only after confirmed check-out. See the Rental lifecycle and handover sections below for the distinct status transitions.

### Support and public contact

| Method | Endpoint | Purpose |
|---|---|---|
| GET | `/api/v1/contact` | Public WhatsApp link, TikTok, Facebook, Instagram and email |
| POST | `/api/v1/support/tickets` | Public form; rate-limited; requires email or phone |
| GET | `/api/v1/support/tickets` | Authenticated user's tickets only |
| GET | `/api/v1/support/tickets/{ticket}` | Authenticated user's ticket detail/reply |
| GET/PUT | `/api/v1/admin/contact-settings` | Admin-managed public links and email; WhatsApp accepts phone or HTTPS URL |
| GET | `/api/v1/admin/support-tickets` | Admin inbox |
| GET/PATCH | `/api/v1/admin/support-tickets/{ticket}` | Admin detail/reply/status |

### Kashier and commissions

| Method | Endpoint | Purpose |
|---|---|---|
| GET | `/api/v1/payments/methods` | Read merchant-enabled methods; Fawry is not asserted from Test mode |
| POST | `/api/v1/payments/checkout-sessions` | Server-calculated student v1 fee; disabled until configuration/policy is approved |
| GET | `/api/v1/payments/{payment}` | Owner-only payment state; pending session is verified directly with Kashier |
| POST | `/api/v1/webhooks/kashier` | HMAC signature verification, event transitions and idempotency |
| GET | `/api/v1/admin/payments` | Admin payment records |
| GET | `/api/v1/admin/payments/{payment}` | Admin payment and webhook event detail |
| GET | `/api/v1/commission-policy` | Public v1/v2 policy description; v2 remains inactive by default |
| GET/POST | `/api/v1/broker/commission-offers` | Broker offers constrained to 15–20%, pending Admin review |
| GET | `/api/v1/admin/broker-commission-offers` | Admin offer inbox |
| POST | `/api/v1/admin/broker-commission-offers/{offer}/approve` | Approve a reviewed offer |
| POST | `/api/v1/admin/broker-commission-offers/{offer}/reject` | Reject with reason |

No financial obligation is created from the v2 percentage display or broker offer approval alone. Kashier collection remains feature-flagged off by default, and merchant Live/Fawry entitlement, refund operations, finance/legal approvals and Flutter checkout remain separate release gates.

 

## 2026-11-17 — Company room inventory API

Company-managed properties now expose room inventory inside the active company workspace. These routes are distinct from individual-owner routes and inherit the existing `auth:sanctum`, `account.approved`, `ability:company-dashboard`, and `company.workspace` middleware:

| Method | Endpoint | Permission | Purpose |
|---|---|---|---|
| GET | `/api/v1/company/workspaces/{company}/properties/{property}/rooms` | `company.properties.view` | List company property rooms with occupied/available beds and photo URLs |
| POST | `/api/v1/company/workspaces/{company}/properties/{property}/rooms` | `company.properties.update` | Create a room and synchronize property price/capacity/availability |
| PATCH | `/api/v1/company/workspaces/{company}/properties/{property}/rooms/{room}` | `company.properties.update` | Update room features/pricing/capacity with booking-history guards |
| DELETE | `/api/v1/company/workspaces/{company}/properties/{property}/rooms/{room}` | `company.properties.update` | Delete an unused room only when another room remains |

The company photo endpoint `POST /api/v1/company/workspaces/{company}/properties/{property}/photos` accepts optional `room_id` and `space_label`. The server verifies the room belongs to the same company property while holding the property lock, and records the room/space association in the photo row.

Mutations lock the company workspace before the property and room, re-check current membership/permission, and write a WorkspaceAuditLog event. A company room cannot be deleted if booking history exists or if it is the final room. Room pricing mode cannot change after booking history; an active room cannot be deactivated while approved bookings exist; bed count cannot be reduced below occupied beds.

The public search availability SQL now calculates remaining spots from all room inventory using active-room capacity minus approved occupied beds in active rooms. A room-based property with no active rooms is not treated as unlimited-capacity legacy inventory. Legacy property-only listings without rooms retain their previous capacity behavior.

Company property edits cannot overwrite room-derived `monthly_price`, `capacity`, or `rooms_count` with different values; update the room inventory instead. Pending booking requests also prevent changing `property_type`, preserving the original gender/audience rules for requests already in flight.

**Verification status:** source changes only; no Tests/Pint/build/migrations were executed and no deployment was performed.

 

### Room inventory lifecycle and media visibility clarification — 2026-11-17

- Existing room-based properties may add more rooms after prior bookings exist. The legacy-to-room transition remains blocked once any legacy booking history exists, because those bookings have no room selection snapshot.
- A room with any booking history cannot be deleted. A room with photos cannot be deleted until those photos are removed from the property photo endpoint. The last room cannot be deleted.
- Public property media lists omit photos attached to inactive rooms when room inventory is loaded. Public direct photo URLs for inactive rooms return 404. Owner/Admin/authorized company management routes remain available for room administration.
- Adding/removing/updating room inventory re-syncs the property-level minimum room price, student capacity, and availability from active rooms.


### Rate limits added with room inventory

- Public property photo URLs: `120/minute`.
- Individual owner property photo uploads: `10/minute`.
- Company workspace property photo uploads: `10/minute`.
- Individual and company room create/update/delete mutations: `30/minute`.
- Identity document and student verification uploads remain `5/minute`.


### Favorites and Google onboarding alignment — 2026-11-17

- Favorite creation now accepts only approved, non-archived listings in an active company workspace.
- Student favorites apply the same student-housing audience filter as public search and property details. Tenant favorites remain limited to regular apartments.
- Favorite list eager-loads the company, rooms and room photos, and the viewer's approved-booking flag. Company-managed favorites therefore expose the company display/contact fields instead of falling back to the primary owner's personal phone. Precise location remains governed by the approved-booking/owner/Admin rule.
- Google start response now separates common required fields (`role`, `gender`, `phone`, `national_id`) from role-specific fields: Student requires governorate/university/college/academic year; Tenant requires governorate; Owner/Broker have no additional profile fields. Identity document is required for Student/Owner/Broker; student verification document is Student-only.
- An already-approved identity document or student verification record cannot be silently re-opened by an ordinary upload. A rejected document can still be re-submitted through the time-limited upload-only token flow.
- Admin user moderation lists now include the student's education profile in the UserResource.


 

### Public search and Favorites visibility clarification — 2026-11-17

- `include_rented=true` now includes approved listings even when they are fully occupied or marked `rented`; capacity lower/upper filters still apply when explicitly supplied. Without this flag, search requires both `availability_status=available` and positive room-aware/legacy remaining capacity.
- Owner-hidden listings are not returned in Favorites and cannot be newly favorited. The existing favorite row is retained, so the listing can reappear if the owner restores it and it remains approved.
- A property manager cannot favorite their own listing through a direct property ID; Student/Tenant audience rules and active-company state are also enforced at favorite creation.

 

### Registration FCM and verification notifications — 2026-11-17

- `POST /api/v1/auth/register` accepts optional `fcm_token` and `device_name` and stores the device token while creating the pending account. No normal Sanctum application token is issued before account approval.
- Google profile completion accepts the same optional `fcm_token`; successful Google sign-in continues to accept it on the start request when the identity is already linked.
- Notification event types added to the existing NotificationDispatcher pipeline:
  - `identity_document_approved`, `identity_document_rejected`
  - `student_verification_approved`, `student_verification_rejected`
  - `account_approved`, `account_blocked`
- Notifications are stored in the existing Laravel database notification channel and queued for FCM where configured. Rejection notifications contain the Admin-provided reason, but never include identity-document contents or national-ID values.

 

### Pending login rejection reasons — 2026-11-17

When a pending account receives a restricted upload-only token after a rejected document, the response includes:
- `required_uploads`: the document fields that may be re-submitted.
- `rejection_reasons`: a map keyed by `identity_document` and/or `verification_document`, containing the Admin-provided reason when available.
The temporary token remains limited to the document upload endpoints for 30 minutes. The response does not grant profile, booking, property, payment or notification-list access.

Normal registration accepts optional `fcm_token` and `device_name`; the FCM token is saved during account creation so pending users can receive moderation decisions before their first approved login.

 

### Room deactivation and Google FCM handoff — 2026-11-17

- A room cannot be deactivated while it has pending or approved booking requests. Resolve pending requests and existing approved occupancy first.
- When Google sign-in begins a new onboarding session and the start request included `fcm_token`, the response returns `fcm_token_must_be_sent_on_complete=true`. The token is not persisted in the onboarding session; Flutter must send it again with `POST /api/v1/auth/google/complete` so it is associated with the newly-created RENTO account.

 

### FCM token during restricted document retry login

If a pending user sends `fcm_token` while signing in to re-submit a rejected identity/student document, the Backend registers that device token to the pending account before returning the upload-only access token. The same behavior applies to linked-Google sign-in. This preserves notification delivery for final account approval even when the initial registration request did not include a device token.


### Property contact privacy and deposit migration clarification — 2026-11-17

- Property search cards and public details expose owner/company display names, but never reveal the owner or company phone merely because a visitor is authenticated.
- Owner/company phone is available to the listing Owner/Broker, Admin, an approved booking requester, or an authorized staff member in the matching company workspace. Favorites retain the explicit product decision that owner data contains display name and phone only.
- Private address/coordinates retain the existing separate location-visibility rule.
- Deposit migration treats an existing amount different from the monthly rent as a fixed offer. Optional deposit_terms alone do not turn a rent-default deposit into an offer. When the old amount is null, the new amount is backfilled from monthly rent while preserving the terms.


### Support ticket notifications — 2026-11-17

When an Admin replies to or changes the status of a ticket belonging to a registered user, RENTO sends an in-app notification and queues FCM when configured:
- `support_ticket_replied`: opens the user's support ticket detail to read the reply.
- `support_ticket_status_updated`: informs the user of the new status.
Payload includes `ticket_id`, `ticket_reference`, and `status`; it does not expose other ticket records. Anonymous guest tickets remain admin-manageable, but have no account to receive a notification.


## Support Tickets — Attachments and Triage (2026-11-17)

The existing POST /api/v1/support/tickets endpoint remains the submission URI for both guests and authenticated users. It accepts optional category and attachments fields. Only approved accounts are bound to the ticket; restricted pending-account upload tokens use the guest form context. Category values: general, account, verification, property, booking, payment, technical, other. Omitted category defaults to general. Priority is assigned server-side as normal and cannot be set by the submitter.

Attachments are optional and limited to three files per ticket. Each file must be JPG, JPEG, PNG or PDF and no larger than 5 MB. Files are stored on the private local disk. The API stores metadata separately and never returns the storage path or a public file URL. An authenticated ticket owner can list attachment metadata in GET /api/v1/support/tickets/{ticket} and download an attachment through GET /api/v1/support/tickets/{ticket}/attachments/{attachment}. A guest-submitted attachment is accessible only to authorized Admin staff because the guest has no account-bound ticket history.

Admin ticket operations:
- GET /api/v1/admin/support-tickets accepts status, category and priority filters plus search.
- GET /api/v1/admin/support-tickets/{ticket} returns ticket details, the assigned Admin and attachment metadata with protected download links.
- PATCH /api/v1/admin/support-tickets/{ticket} accepts status, category, priority, assigned_admin_id and/or reply. Assignment is restricted to approved legacy Admin accounts. Replying automatically assigns the current Admin unless an explicit assignee value is included.
- GET /api/v1/admin/support-tickets/{ticket}/attachments/{attachment} downloads a private attachment after Admin authorization.

The database change adds category/priority fields and a support_ticket_attachments table without changing existing ticket rows. These source updates remain unverified until the owner runs migrations and the requested checks.


### Admin Support Ticket Inbox — UI and Assignee Lookup (2026-11-17)

The internal Admin dashboard includes `/admin/support-tickets` with status/category/priority/search filters, paginated results, ticket details, customer contact data, private attachment downloads, and a triage form for category, priority, status, assignment and reply. The page uses the existing scoped Admin Bearer token transport.

- `GET /api/v1/admin/support-tickets/assignees` returns approved legacy Admin accounts (`id`, `full_name`, `email`) and `current_admin_id` for the assignment selector.
- The inbox list/detail/update/download endpoints remain under the existing `auth:sanctum`, `account.approved`, `role:admin`, and `admin.activity` boundary.
- Replies and actual status transitions trigger the existing registered-user notification events. Guest tickets remain Admin-only for history and attachment access.

The Admin UI and API are source-implemented. Do not treat them as release-verified until the owner runs the requested build/tests and checks the real browser flow.


### Identity Document Review Dashboard — 2026-11-17

The internal Admin dashboard exposes a separate `مراجعة الهوية` page at `/admin/identity-documents`. It lists private identity-card submissions for Student, Owner and Broker accounts and supports status/role/search filters, pagination, safe user/document metadata, private file download, approval and rejection with a required reason. The page calls the existing `/api/v1/admin/identity-documents` inbox/file/approve/reject endpoints using the scoped Admin Bearer token.

Identity-card review is deliberately separate from Student enrollment verification and from final account activation. Approving an identity document does not by itself approve the user account; rejecting it records the reason and uses the existing notification dispatcher. The page is source-implemented and still needs browser/build/API verification.


### Public Contact Settings Dashboard — 2026-11-17

The internal Admin dashboard includes `بيانات التواصل` at `/admin/contact-settings`. It reads and updates the existing `GET/PUT /api/v1/admin/contact-settings` contract and displays a public-link preview. Supported values are WhatsApp phone/HTTPS URL, support email, Facebook, Instagram and TikTok HTTPS URLs. Empty fields clear the saved public value. The public client contract remains `GET /api/v1/contact`; this Admin screen does not change or replace that endpoint.


### Kashier Payment Monitor and Broker Offer Review — 2026-11-17

The internal Admin dashboard now exposes:
- `/admin/payments`: read-only status/date filters and paginated payment monitoring using `GET /api/v1/admin/payments`; detail view uses `GET /api/v1/admin/payments/{payment}`. The UI displays allowlisted transaction fields and safe webhook-event metadata only. It does not display raw webhook payloads, signatures, API keys, or checkout URLs, and has no collect/refund/retry controls.
- `/admin/broker-offers`: status filters, broker/property/terms details, and approve/reject actions using the existing Admin broker-commission-offer endpoints. Approval is only for the reviewed case; it does not create a payable ledger entry or start a payment.

These screens make the existing Admin APIs operable but do not resolve the financial decisions or merchant gates in DOC/28 and DOC/34. The payment feature remains disabled until those decisions and external Kashier configuration are approved. Source UI has not been browser/build/test verified in this batch.


### Broker Commission Offer Review Notifications — 2026-11-17

After an Admin decision is committed, the broker who submitted the offer receives one of:
- `broker_commission_offer_approved`: identifies the offer and states that the proposal was approved for the reviewed case only; it is not a payable obligation.
- `broker_commission_offer_rejected`: identifies the offer and includes the Admin rejection reason.

Both use the existing NotificationDispatcher for an in-app database notification and optional queued FCM when configured. The review transaction is committed before notification dispatch. This does not change the pending/non-binding status before review or authorize collection/ledger accrual.


### Private upload SHA-256 metadata — 2026-11-17

New private uploads to identity-card, student-verification and support-ticket attachment pipelines calculate a SHA-256 checksum from the uploaded file before storage metadata is committed. The `user_documents.checksum_sha256` and `support_ticket_attachments.checksum_sha256` columns are nullable 64-character fields so existing rows and older clients remain compatible. Authorized Admin identity/student-document review payloads and Admin support-ticket attachment metadata include the checksum; user-facing support-ticket payloads do not expose it. Storage paths and file contents are never included in ordinary API responses. Historical rows remain null until re-upload; this migration does not read or rewrite existing private files.


Admin identity-card and student-verification detail screens show `checksum_sha256` beside the protected file metadata; Admin support-ticket attachment details show the same checksum. Historical null values are labeled as unavailable in the Admin UI. No checksum is returned to ordinary end users.


## Rental Lifecycle — Phase 1

Booking approval does not automatically create a Rental. The property owner (or authorized company booking staff) proposes a start date from an approved booking, and the renter must explicitly confirm or decline. A separate Rental record preserves the approved Booking rent/deposit snapshots.

| Method | Endpoint | Purpose |
|---|---|---|
| GET | /api/v1/rentals | Current renter's proposals and confirmed rentals; optional status filter |
| GET | /api/v1/rentals/{id} | One rental belonging to the current renter |
| POST | /api/v1/rentals/{id}/confirm | Confirm a pending proposal |
| POST | /api/v1/rentals/{id}/decline | Decline a pending proposal |
| GET | /api/v1/owner/rentals | Rentals for properties owned by the current Owner/Broker; optional status/property filters |
| POST | /api/v1/owner/bookings/{booking}/rental | Propose a Rental from an approved individual-owner booking |
| PATCH | /api/v1/owner/rentals/{id}/cancel | Cancel a proposal before renter confirmation |
| GET | /api/v1/company/workspaces/{company}/rentals | Company-scoped rental list; requires company.bookings.view |
| POST | /api/v1/company/workspaces/{company}/bookings/{booking}/rental | Company staff proposes a Rental; requires company.bookings.respond |
| PATCH | /api/v1/company/workspaces/{company}/rentals/{id}/cancel | Cancel a proposal before renter confirmation; requires company.bookings.respond |
| GET | /api/v1/admin/rentals | Admin read-only rental monitoring, filters and summary |
| GET | /api/v1/admin/rentals/{id} | Admin read-only rental detail |

Proposal fields: starts_on (required, YYYY-MM-DD, today or later), ends_on (optional, YYYY-MM-DD and not before starts_on), and notes (optional, maximum 2,000 characters). The response includes preserved rent and deposit snapshots. No endpoint accepts a client-supplied rent/deposit amount.

Initial statuses: pending_confirmation, confirmed, declined, cancelled. Confirmed does not mean physically checked in. Check-in activation, check-out completion, damage assessment, cancellation penalties, payments, refunds and owner settlements are separate features and are not implied by this phase.


## Rental check-in and check-out — Phase 2

Rental state changes are based on mutually confirmed handover records, not on the calendar alone.

| Method | Endpoint | Purpose |
|---|---|---|
| POST | /api/v1/rentals/{rental}/handovers/check-in | Submit a check-in checklist for a confirmed Rental |
| POST | /api/v1/rentals/{rental}/handovers/check-out | Submit a check-out checklist for an active Rental |
| POST | /api/v1/rentals/{rental}/handovers/{handover}/confirm | Opposite party confirms the pending handover |
| POST | /api/v1/rentals/{rental}/handovers/{handover}/dispute | Opposite party records an objection and reason |
| PATCH | /api/v1/rentals/{rental}/handovers/{handover} | Original submitter revises a disputed checklist and resubmits |
| POST | /api/v1/rentals/{rental}/handovers/{handover}/attachments | Upload private evidence photos; batch 1–5, maximum 10 photos per handover |
| GET | /api/v1/rentals/{rental}/handovers/{handover}/attachments/{attachment} | Download a private attachment; limited to rental parties |
| GET | /api/v1/admin/rentals/{rental}/handovers/{handover}/attachments/{attachment} | Admin-protected evidence download |
| GET | /api/v1/company/workspaces/{company}/rentals/{rental} | Company rental detail including handover history |
| POST | /api/v1/company/workspaces/{company}/rentals/{rental}/handovers/{type} | Company-side check-in/check-out submission; type is check-in or check-out |
| POST | /api/v1/company/workspaces/{company}/rentals/{rental}/handovers/{handover}/confirm | Company-side confirmation by the opposite party |
| POST | /api/v1/company/workspaces/{company}/rentals/{rental}/handovers/{handover}/dispute | Company-side objection |
| PATCH | /api/v1/company/workspaces/{company}/rentals/{rental}/handovers/{handover} | Company-side revision by the original submitter |
| POST | /api/v1/company/workspaces/{company}/rentals/{rental}/handovers/{handover}/attachments | Company-side private photo upload |
| GET | /api/v1/company/workspaces/{company}/rentals/{rental}/handovers/{handover}/attachments/{attachment} | Company workspace-protected photo download |

Check-in checklist required keys: cleanliness=clean|needs_cleaning, keys_handed_over, furniture_present, and appliances_working. Check-out keys: cleanliness, keys_returned, furniture_complete, and damages_reported. Both checklists may include electricity_meter_reading, water_meter_reading, and condition_notes; the handover also accepts optional notes. The API validates all submitted values and does not accept client-supplied Rental state, actor IDs, file paths or deposit deductions.

A pending handover has status pending_confirmation. The other party may confirm it (confirmed) or dispute it (disputed). A dispute leaves Rental state unchanged. Only the original submitter may revise it; revision returns the same handover to pending confirmation and retains existing evidence.

Confirmed check-in transitions Rental confirmed → active and stamps checked_in_at. Confirmed check-out transitions active → completed, stamps checked_out_at, and sets bookings.occupancy_released_at. Property/room capacity calculations and public remaining-spots filters exclude bookings with released occupancy. The historical Booking remains approved, and accepted-booking history counts continue to include it.

Photo uploads are private on the local private disk, allow JPEG/PNG/WebP only, up to 10 MB each, a maximum batch size of five, and a maximum of ten images for one handover. SHA-256 is calculated server-side. Downloads require participant or Admin authorization; no public storage URL is returned.

This phase does not create a contract, calculate damages in currency, deduct/refund a deposit, charge rent, accrue commission, settle owner proceeds or decide penalties. Those remain in CONTRACT-01, REFUND-01, LEDGER-01 and SETTLE-01. Confirmed check-out releases capacity only after both sides confirm; an end date by itself never closes a Rental.


## Viewing Appointments — API v1

Viewing schedules are explicit future time windows created by the property owner or authorized company staff. The API does not generate working hours or impose a fixed slot duration. Send ISO 8601 timestamps with an explicit UTC offset (for example, `2026-11-20T12:00:00+02:00`).

### Public availability

| Method | Endpoint | Purpose |
|---|---|---|
| GET | `/api/v1/properties/{property}/viewing-slots` | List future open slots for an approved, visible, available property |

Only unreserved slots are returned. Each slot includes `id`, `property_id`, `starts_at`, `ends_at`, `status` and `is_available`.

### Student / Tenant

All appointment actions require an approved Sanctum account with role `student` or `tenant`.

| Method | Endpoint | Purpose |
|---|---|---|
| POST | `/api/v1/viewing-slots/{slot}/appointments` | Request a viewing; optional `notes` (max 1,000 characters) |
| GET | `/api/v1/viewing-appointments` | List the current user's appointments; optional status filter |
| GET | `/api/v1/viewing-appointments/{appointment}` | View an appointment owned by the current user |
| POST | `/api/v1/viewing-appointments/{appointment}/cancel` | Cancel before the scheduled start |
| POST | `/api/v1/viewing-appointments/{appointment}/reschedules` | Request a new time for a confirmed appointment |
| DELETE | `/api/v1/viewing-appointments/{appointment}/reschedules/{reschedule}` | Withdraw a pending reschedule request |

Create request:
```json
{
  "notes": "I would like to see the kitchen and bedroom."
}
```

Reschedule request:
```json
{
  "target_slot_id": 18,
  "notes": "The original time no longer works for me."
}
```

The target slot must belong to the same property. A reschedule request reserves the target slot while pending; the original appointment remains confirmed until the owner/company accepts the change.

### Owner / Broker

All routes require an approved account with role `owner` or `broker`.

| Method | Endpoint | Purpose |
|---|---|---|
| GET | `/api/v1/owner/viewing-slots` | List own slots; optional `property_id` and `status=open|closed` |
| POST | `/api/v1/owner/properties/{property}/viewing-slots` | Create an explicit slot with required `starts_at` and `ends_at` |
| PATCH | `/api/v1/owner/viewing-slots/{slot}` | Change a future unreserved slot or its open/closed status |
| DELETE | `/api/v1/owner/viewing-slots/{slot}` | Close a future unreserved slot; history is retained |
| GET | `/api/v1/owner/viewing-appointments` | List appointments; filters: status, property_id, from, to |
| POST | `/api/v1/owner/viewing-appointments/{appointment}/approve` | Confirm a pending request |
| POST | `/api/v1/owner/viewing-appointments/{appointment}/reject` | Reject a pending request |
| POST | `/api/v1/owner/viewing-appointments/{appointment}/cancel` | Cancel a pending/confirmed future appointment |
| POST | `/api/v1/owner/viewing-appointments/{appointment}/complete` | Mark a confirmed appointment complete after its end time |
| POST | `/api/v1/owner/viewing-appointments/{appointment}/reschedules/{reschedule}/approve` | Accept a pending reschedule |
| POST | `/api/v1/owner/viewing-appointments/{appointment}/reschedules/{reschedule}/reject` | Reject a pending reschedule |

### Company workspace

Company paths are nested under `/api/v1/company/workspaces/{company}`. Read operations require `company.bookings.view`; slot changes and appointment decisions require `company.bookings.respond`. The active workspace and membership version are checked again inside every write transaction.

| Method | Endpoint suffix | Purpose |
|---|---|---|
| GET | `/viewing-slots` | List company slots |
| POST | `/properties/{property}/viewing-slots` | Create a slot for a company property |
| PATCH | `/viewing-slots/{slot}` | Update a future unreserved slot |
| DELETE | `/viewing-slots/{slot}` | Close a future unreserved slot |
| GET | `/viewing-appointments` | List company appointments |
| POST | `/viewing-appointments/{appointment}/approve` | Confirm a request |
| POST | `/viewing-appointments/{appointment}/reject` | Reject a request |
| POST | `/viewing-appointments/{appointment}/cancel` | Cancel a future appointment |
| POST | `/viewing-appointments/{appointment}/complete` | Complete after the scheduled end |
| POST | `/viewing-appointments/{appointment}/reschedules/{reschedule}/approve` | Accept a reschedule |
| POST | `/viewing-appointments/{appointment}/reschedules/{reschedule}/reject` | Reject a reschedule |

### Admin monitoring

`GET /api/v1/admin/viewing-appointments` supports filters `status`, `property_id`, `requester_id`, `from`, `to` and `search`. It is read-only.

### Lifecycle and conflict rules

- Slot states are `open` and `closed`; appointment states are `pending`, `confirmed`, `rejected`, `cancelled` and `completed`; reschedule states are `pending`, `approved`, `rejected` and `cancelled`.
- Slots for one property cannot overlap while open. One pending or confirmed appointment reserves a slot, and a requester may have only one pending/confirmed viewing for the same property.
- Student-housing audience restrictions are enforced server-side, as for property discovery and booking.
- Only the property owner or company staff with `company.bookings.respond` may approve/reject, cancel or complete.
- A requester or manager may cancel before the viewing starts. No cancellation fee or automatic cutoff is currently applied.
- Completion is available only after the scheduled end time. No-show handling is not yet defined.
- Notifications use the existing database/FCM dispatcher; push delivery still depends on valid Firebase configuration and a running queue worker.

**Product decisions still open:** automatic recurring availability, working hours, advance-notice limits, maximum booking horizon, cancellation cutoff/no-show handling and whether multiple visitors may share a slot. The initial API avoids inventing these rules by requiring each manager to create an explicit time window.


## Google Sign-In — exact Flutter integration contract

Google authentication uses a server-verified Google **ID token**. Flutter must not send an access token or client-supplied email as proof of identity. Configure the same Google Web OAuth Client ID in the Laravel environment as the token audience and in the Flutter Google Sign-In flow as `serverClientId`.

### 1. Begin sign-in

`POST /api/v1/auth/google` — public, rate limited to 10 requests/minute.

JSON:
```json
{
  "id_token": "<Google ID token>",
  "device_name": "RENTO Android",
  "fcm_token": "<optional FCM device token>"
}
```

Possible outcomes:

- `200`, `code=profile_completion_required`: a new user must complete the profile. Store the returned `onboarding_token` securely in short-lived app state and retain the optional FCM token for the completion request. The response contains required common and role-specific fields.
- `200`, existing linked and approved account: `data.token` is the RENTO Sanctum Bearer token and `data.user` is the signed-in user.
- `403`, `account_pending` or `account_blocked`: the linked RENTO account is not allowed normal application access. A pending account may receive a narrowly scoped 30-minute upload-only token only when a previously rejected required document needs re-submission.
- `409`, `account_link_required`: an RENTO account already uses this email. The user must sign in through the existing method and call the authenticated link endpoint; Google sign-in never auto-links by email alone.
- `503`, `google_auth_not_configured`: `GOOGLE_CLIENT_ID` is missing from the backend environment.
- `401`, `google_token_invalid`: ID token signature, issuer, audience, expiry or verified-email checks failed.

### 2. Complete a new profile

`POST /api/v1/auth/google/complete` — public, rate limited to 10 requests/minute; send as `multipart/form-data` so private documents can be uploaded.

Common required fields:
- `onboarding_token` — one-time token returned by the start endpoint;
- `role` — `student`, `tenant`, `owner` or `broker`;
- `gender` — `male` or `female`;
- `phone` — valid Egyptian mobile number;
- `national_id` — 14 digits.

Role-specific fields:
- Student: `governorate`, `university`, `college`, `academic_year`, `identity_document` and `verification_document`. Optional: `smoking_status`, `guardian_phone`, `secondary_phone`.
- Tenant: `governorate`; no identity or student document is required by this flow.
- Owner/Broker: `identity_document`; no governorate or student education fields.

Optional device fields: `device_name` and `fcm_token`. The FCM token from the initial request must be carried forward and sent here if the app needs device notifications before normal login.

A successful completion returns `201`, `code=account_pending` and the created user. It does **not** issue a normal Bearer token. The account proceeds through Admin identity/student-document review and account approval, after which the user can call the normal Google sign-in endpoint again to receive a seven-day token.

The onboarding token expires after 30 minutes, is stored only as a SHA-256 hash, and can be consumed once. If expired or already consumed, restart Google sign-in.

### 3. Link Google to an existing account

`POST /api/v1/auth/google/link` — authenticated approved account, JSON `{ "id_token": "<Google ID token>" }`.

The verified Google email must exactly match the authenticated RENTO account email. A Google identity already linked to another RENTO account is rejected with `409`; email mismatch returns `422`.

**Production configuration gate:** set `GOOGLE_CLIENT_ID` in the Hostinger `.env` and rebuild Laravel config cache. Never add a Google Client Secret or any OAuth secret to Flutter or Git. The Android OAuth client and signing SHA fingerprints must also match the released Flutter application in Google Cloud/Firebase.

## 2026-11-20 — Physical room seats and exclusive whole-room booking

This section extends the room-inventory contract. It does not introduce a separate public seat endpoint: the active room's concrete seat inventory is embedded in the room data returned by property details and by the owner/company room-management endpoints.

### Room management — individual owner / broker

All routes require an approved Sanctum account. The GET route is read-only for `student`, `tenant`, `owner` and `broker`, with public-visibility and student-housing gender checks; regular tenants can access regular apartments only. POST/PATCH/DELETE require role `owner` or `broker` and are scoped to the authenticated manager's own property.

| Method | Endpoint | Purpose |
|---|---|---|
| GET | `/api/v1/owner/properties/{property}/rooms` | Role-aware inventory: Student (matching housing gender), Broker/Owner (public listings and own drafts), Tenant (regular apartments only) |
| POST | `/api/v1/owner/properties/{property}/rooms` | Create a room and generate its physical bed inventory |
| PATCH | `/api/v1/owner/properties/{property}/rooms/{room}` | Update room fields and synchronize its bed inventory |
| DELETE | `/api/v1/owner/properties/{property}/rooms/{room}` | Delete a room only when the existing booking/history guards permit it |

Create/update fields:
- `name`: required on create, 1–120 characters.
- `monthly_price`: required on create, numeric and greater than zero. It is the per-bed price when `pricing_unit=bed`, or the configured entire-room price when `pricing_unit=room`.
- `pricing_unit`: `bed` or `room`.
- `beds_count`: integer 1–50.
- `whole_room_discount_percent`: optional numeric 0–100; applied only to an entire-room reservation when `pricing_unit=bed`.
- `deposit_per_bed_amount`: optional nullable EGP amount, numeric 0–99,999,999 with up to 2 decimals. It is applied separately to each bed included in a booking. `null` keeps the property-level deposit rule; `0` explicitly sets no deposit for this room.
- `deposit_per_bed_terms`: optional nullable text up to 2,000 characters. When set, it overrides the property's deposit terms for bookings from this room.
- Room facilities: `has_window`, `has_balcony`, `has_ac`, `has_fan`, `has_private_bathroom`, `has_desk`, `has_wardrobe`; plus `is_active` and optional `notes`.

### Room management — company workspace

All routes are nested below the active company workspace and require the matching company-scoped permissions and membership.

| Method | Endpoint | Permission / purpose |
|---|---|---|
| GET | `/api/v1/company/workspaces/{company}/properties/{property}/rooms` | `company.properties.view`; list company rooms and seat inventory |
| POST | `/api/v1/company/workspaces/{company}/properties/{property}/rooms` | `company.properties.update`; create a room |
| PATCH | `/api/v1/company/workspaces/{company}/properties/{property}/rooms/{room}` | `company.properties.update`; update a room |
| DELETE | `/api/v1/company/workspaces/{company}/properties/{property}/rooms/{room}` | `company.properties.update`; delete an eligible unused room |

`{company}` is the company route-bound workspace identifier (normally its slug in dashboard requests); `{property}` and `{room}` are numeric IDs.

### Student / Tenant room booking

| Method | Endpoint | Purpose |
|---|---|---|
| GET | `/api/v1/properties/{id}` | Public property details; when rooms are loaded, each active room contains physical beds and their availability |
| POST | `/api/v1/bookings` | Request selected bed(s) or reserve the entire room |
| GET | `/api/v1/bookings` | List the authenticated requester's bookings |
| GET | `/api/v1/bookings/{booking}` | Show one booking belonging to the requester |
| DELETE | `/api/v1/bookings/{booking}` | Cancel an eligible booking under the existing cancellation rules |

A selected-bed request:
```json
{
  "property_id": 150,
  "room_id": 25,
  "booking_mode": "bed",
  "bed_ids": [101, 103],
  "notes": "Optional note"
}
```

An exclusive whole-room request:
```json
{
  "property_id": 150,
  "room_id": 25,
  "booking_mode": "whole_room",
  "notes": "Optional note"
}
```

For `booking_mode=bed`, `bed_ids` is required (1–50 distinct IDs). Every selected ID must belong to the specified active room and be available. For `booking_mode=whole_room`, `bed_ids` is prohibited; the server attaches all active physical beds to the booking. `room_id` is required whenever `booking_mode` is supplied.

Backward compatibility: older Flutter clients may omit `booking_mode` and `bed_ids` and continue sending `room_id` plus optional `beds_count`. For `pricing_unit=bed`, the server assigns that many first available concrete beds. For `pricing_unit=room`, the legacy request is interpreted as an exclusive whole-room booking. Do not remove this compatibility path without coordinating a mobile release.

### Room and booking response fields

Each active room in `PropertyResource.rooms[]` and owner/company room payloads includes:
- `id`, `room_number`, `name`, `monthly_price`, `pricing_unit`, `bed_price`.
- `whole_room.base_price`, `whole_room.discount_percent`, `whole_room.discount_amount`, `whole_room.final_price`.
- `beds_count`, `beds[]` with `id`, `bed_number`, `status=available|reserved`, `is_available`.
- `occupied_beds`, `reserved_beds`, `available_beds`, room facilities, active flag and notes. The company room payload currently exposes the corresponding data shape; see the Workspace verification note in DOC/31 for a known eager-loading gap in its list action.
- `deposit.per_bed_amount`, `deposit.currency=EGP`, `deposit.terms` and `deposit.is_configured` are returned in room details, owner/company room endpoints and public property details. The configured `deposit_per_bed_amount` may equal or be lower than one month of the applicable rent per bed, but never higher. For `pricing_unit=bed`, the maximum includes the whole-room discount so a whole-room deposit cannot exceed the discounted monthly room rent. For `pricing_unit=room`, the maximum is the monthly room price divided by `beds_count`, rounded down to two decimals. Values above the maximum return HTTP 422 with a `deposit_per_bed_amount` validation error. When the per-bed amount is null and the property-level deposit is a fixed offer, the API caps the booking snapshot at the selected monthly rent. The property-level `deposit.amount` itself is also validated against one month of the property's monthly rent and returns HTTP 422 when it is higher.

Booking resources expose `booking_mode`, selected `beds[]` with IDs and bed numbers, `room`, and the immutable `rent` snapshot when those relations are loaded. The rent snapshot records `amount`, `base_amount`, `currency`, `pricing_unit`, `unit_price`, `beds_count`, `room_id`, `room_number`, `room_name`, `bed_numbers`, `discount_percent` and `discount_amount`.

### Reservation, pricing and audience rules

- A bed is reserved while an associated booking is `pending` or `approved` and `occupancy_released_at` is null. Rejected, cancelled or occupancy-released bookings no longer reserve it.
- The property row, room and selected physical beds are locked during booking creation to prevent two requests from taking the same bed.
- An exclusive whole-room booking attaches every active bed and conflicts with any active reservation in that room.
- For `pricing_unit=bed`, whole-room base price = per-bed price × active bed count; the configured percentage discount is applied to that base.
- For `pricing_unit=room`, `monthly_price` is already the full-room price and the whole-room discount is zero.
- The server snapshots the final rent and discount at booking time; later room price/discount changes must not rewrite an existing booking snapshot.
- If a room has `deposit_per_bed_amount` set, the booking deposit is `per_bed_amount × beds_count`; this applies to individually selected beds and whole-room bookings (all active beds). The booking response includes `deposit.amount` as the total plus `basis=per_bed`, `per_bed_amount`, `beds_count` and `room_id`. A null per-bed amount falls back to the existing property-level deposit/default-rent behavior. The booking snapshot is immutable after creation.
- Student-housing eligibility remains enforced server-side: only a Student account with a valid gender may request it, and the gender must match the listing's `housing_type` (`boys` / `girls`). Tenant accounts remain limited to regular tenant listings.
- Legacy active bookings are backfilled onto concrete beds when the migration can safely map their occupied capacity. If an active legacy booking has no seat mapping, incompatible whole-room/individual-bed choices are blocked until that request is resolved.

### Persistence / release note

Migration `2026_11_20_000002_add_room_seat_booking_and_full_room_discount.php` adds `property_rooms.whole_room_discount_percent`, `bookings.booking_mode`, `property_room_beds` and `booking_room_beds`, creates missing physical bed rows from configured `beds_count`, and backfills eligible pending/approved legacy room bookings. It is a new migration: its presence on GitHub does not mean it has run on Local, Staging or Production.
