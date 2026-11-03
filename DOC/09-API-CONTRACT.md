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
| PATCH | /api/v1/profile | Bearer | full_name, phone, avatar |

الاستجابة لصاحب الحساب تعرض full_name وphone وavatar_url وnational_id للقراءة فقط وفق سياسة الأمان. PATCH لا يقبل national_id أو role أو email. رفع avatar عبر multipart/form-data.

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
| DELETE | /api/v1/owner/properties/{id}/photos/{photoId} | حذف صورة |
| PATCH | /api/v1/owner/properties/{id}/availability | available / rented |

Create/Update common: title، monthly_price، rooms_count، bathrooms_count، property_type، district، notes، latitude، longitude.
Student only: capacity، housing_type (boys/girls).
لا يرسل Flutter user_id أو is_approved أو approval_status.

## Admin Moderation
| Method | Endpoint | الاستخدام |
|---|---|---|
| GET | /api/v1/admin/properties/pending | قائمة المراجعة |
| GET | /api/v1/admin/properties/{id} | تفاصيل العقار |
| POST | /api/v1/admin/properties/{id}/approve | اعتماد |
| POST | /api/v1/admin/properties/{id}/reject | رفض مع reason |

تتطلب Admin authorization وتسجيل admin_id ووقت القرار.

## Public Properties / Search
| Method | Endpoint | الاستخدام |
|---|---|---|
| GET | /api/v1/properties | بحث وقائمة العقارات المعتمدة |
| GET | /api/v1/properties/{slug} | تفاصيل عقار معتمد |

Query fields: property_type، min_price، max_price، city_id عند توفر Lookup، district، min_rooms، housing_type، min_capacity، sort، page.

تبقى Endpoints المفضلة والبلاغات والمشاهدات والتقييمات والإشعارات والمحتوى والمعاينات في نطاقها الحالي بالمستندات ذات الصلة.

## Security
لا تثق في user_id أو role أو is_approved من العميل. لا ترجع password أو OTP أو national_id في نتائج عامة. تحقق من الملفات والإحداثيات والملكية. استخدم Policies أو Package صلاحيات مع tests لكل دور.