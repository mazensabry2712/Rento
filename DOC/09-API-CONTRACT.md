# 9. REST API Contract — Flutter ↔ Backend

> هذا هو العقد المستهدف للشاشات المرسلة، وليس ادعاءً بأن كل Endpoint منفذ بالفعل. Prefix: /api/v1.

## Response convention
Success: success=true، message، data.
Validation: success=false، message، errors.
HTTP: 200، 201، 401، 403، 404، 409، 422، 429.

## Welcome / Role Selection
لا يحتاج Endpoint. Flutter يرسل role بقيمة student أو tenant أو owner في Register.

## Authentication
| Method | Endpoint | Auth | الاستخدام |
|---|---|---|---|
| POST | /api/v1/auth/register | Public | إنشاء حساب |
| POST | /api/v1/auth/login | Public | email, password, remember_me |
| POST | /api/v1/auth/logout | Bearer | إبطال التوكن الحالي |
| GET | /api/v1/auth/me | Bearer | المستخدم الحالي |

Register common: full_name، role، gender، email، phone، national_id، password، password_confirmation.
Student adds: governorate، college، verification_document (multipart).
Tenant adds: governorate.
Owner adds no role-specific fields.

Registration creates users.status=pending and returns the user without a token. Flutter displays a waiting-for-approval state. Login issues a token only for status=approved. Pending and blocked login attempts return HTTP 403 with code=account_pending or account_blocked. Successful login updates last_login_at.

## Password Management
| Method | Endpoint | Auth | Request |
|---|---|---|---|
| POST | /api/v1/auth/password/forgot | Public | email |
| POST | /api/v1/auth/password/verify-otp | Public | email, otp_code |
| POST | /api/v1/auth/password/reset | Reset proof | email, reset_token, new_password, new_password_confirmation |
| POST | /api/v1/auth/password/change | Bearer | current_password, new_password, new_password_confirmation |

OTP أربعة أرقام. Verify يصدر reset_token قصير العمر. Reset لا يستخدم current_password؛ Change Password تتطلبه.

## Profile
| Method | Endpoint | Auth | Request |
|---|---|---|---|
| GET | /api/v1/profile | Bearer | قراءة الملف |
| PATCH | /api/v1/profile | Bearer | full_name, phone |
| POST | /api/v1/profile/avatar | Bearer | avatar (multipart/form-data) |

الاستجابة لصاحب الحساب تعرض full_name وphone وavatar_url وnational_id للقراءة فقط وفق سياسة الأمان. PATCH لا يقبل national_id أو role أو email أو avatar. رفع/استبدال الصورة يتم منفصلًا عبر POST /api/v1/profile/avatar باستخدام multipart key avatar.

## Lookup Dropdowns
| Method | Endpoint | الاستخدام |
|---|---|---|
| GET | /api/v1/lookups/governorates | خيارات المحافظات |
| GET | /api/v1/lookups/colleges | خيارات الكليات |

ترسل القيم تحت governorate وcollege حسب عقد الشاشة الحالي. تحويلها إلى IDs يتطلب تحديثًا متزامنًا للـ DOC وFlutter.

## Student Verification
POST /api/v1/profile/verification-document — Student Bearer، multipart key: verification_document. الملف خاص ولا يعاد storage_path أو رابط عام.

## Owner Properties
كل المسارات تتطلب Bearer وrole=owner.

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

Create/Update common: title، monthly_price، rooms_count، bathrooms_count، property_type، district، notes، latitude، longitude.
Student only: capacity، housing_type (boys/girls).
لا يرسل Flutter user_id أو status أو is_approved أو approval_status؛ الحالة يحددها Backend والإدارة فقط.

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

## Public Properties / Search
| Method | Endpoint | الاستخدام |
|---|---|---|
| GET | /api/v1/properties | بحث وقائمة العقارات المعتمدة |
| GET | /api/v1/properties/{slug} | تفاصيل عقار معتمد |

Query fields: property_type، min_price، max_price، city_id عند توفر Lookup، district، min_rooms، housing_type، min_capacity، sort، page.

## Favorites
تتطلب Bearer Token وحسابًا معتمدًا، وتسمح للأدوار `student` و`tenant` و`owner`.

| Method | Endpoint | الاستخدام |
|---|---|---|
| GET | /api/v1/favorites | قائمة المفضلة للمستخدم الحالي |
| POST | /api/v1/favorites | إضافة عقار إلى المفضلة؛ Request: property_id |
| DELETE | /api/v1/favorites/{property_id} | إزالة عقار من المفضلة |

- إضافة العقار تقتصر على العقارات المعتمدة وغير المؤرشفة، وتكرار الإضافة آمن ولا ينشئ سجلًا مكررًا.
- القائمة تعرض أحدث العناصر أولًا مع Pagination.
- بيانات المالك داخل Favorite Response تقتصر على `full_name` و`phone` فقط، دون `id` أو `email`.
- لا تظهر العقارات المؤرشفة أو غير المعتمدة في القائمة، لكن يمكن إزالة سجل المفضلة الخاص بها.

تبقى Endpoints البلاغات والمشاهدات والتقييمات والإشعارات والمحتوى والمعاينات في نطاقها الحالي بالمستندات ذات الصلة.

## Security
صور العقارات ترفع إلى private storage. يعاد رابط خاص للمالك صاحب العقار وللإدارة، ورابط عام فقط إذا كان العقار معتمدًا. لا تثق في user_id أو role أو is_approved من العميل. لا ترجع password أو OTP أو national_id في نتائج عامة. تحقق من الملفات والإحداثيات والملكية. استخدم Policies أو Package صلاحيات مع tests لكل دور.