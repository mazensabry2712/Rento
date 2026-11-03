# 9. REST API Contract — Draft

> المسارات التالية مقترحة للتنسيق مع Flutter، وليست Routes منفذة أو نهائية. المقترح استخدام `/api/v1` وJSON موحد.

## Response convention

نجاح:
```json
{ "success": true, "message": "تمت العملية بنجاح", "data": {} }
```

خطأ تحقق:
```json
{ "success": false, "message": "بيانات غير صالحة", "errors": { "email": ["البريد غير صالح"] } }
```

استخدم HTTP status codes المناسبة، ولا تعتمد على success وحدها.

## Authentication
| Method | Endpoint | Auth | Purpose |
|---|---|---|---|
| POST | `/api/v1/auth/register` | Public | إنشاء حساب حسب الدور |
| POST | `/api/v1/auth/login` | Public | تسجيل الدخول |
| POST | `/api/v1/auth/logout` | Token | إبطال التوكن الحالي |
| GET | `/api/v1/auth/me` | Token | المستخدم الحالي |
| POST | `/api/v1/auth/password/forgot` | Public | طلب OTP |
| POST | `/api/v1/auth/password/verify-otp` | Public | التحقق من OTP |
| POST | `/api/v1/auth/password/reset` | Reset proof | تعيين كلمة المرور |

## Lookups & Profile
| Method | Endpoint | Purpose |
|---|---|---|
| GET | `/api/v1/lookups/governorates` | المحافظات |
| GET | `/api/v1/lookups/cities` | المدن وفلتر governorate_id |
| GET | `/api/v1/lookups/universities` | الجامعات (قد تؤجل) |
| GET | `/api/v1/lookups/colleges` | الكليات (قد تؤجل) |
| GET/PATCH | `/api/v1/profile` | قراءة/تحديث الملف |
| POST | `/api/v1/profile/verification-document` | رفع مستند الطالب |

## Public Apartments
| Method | Endpoint | Purpose |
|---|---|---|
| GET | `/api/v1/apartments` | قائمة، بحث، فلاتر، ترتيب |
| GET | `/api/v1/apartments/{slug}` | تفاصيل شقة معتمدة |
| POST | `/api/v1/apartments/{id}/views` | تسجيل مشاهدة وفق dedup policy |
| GET | `/api/v1/apartments/{id}/reviews` | مراجعات الشقة |

مثال:
```http
GET /api/v1/apartments?city_id=1&min_rent=1500&max_rent=4000&min_beds=1&sort=price_asc&page=1
```
استخدم `min_rooms` بدل `min_beds` في بحث المستأجر.

## Owner Apartments
| Method | Endpoint | Purpose |
|---|---|---|
| GET | `/api/v1/owner/apartments` | شقق المالك |
| POST | `/api/v1/owner/apartments` | إنشاء/إرسال إعلان |
| GET | `/api/v1/owner/apartments/{id}` | تفاصيل إعلان المالك |
| PATCH | `/api/v1/owner/apartments/{id}` | تعديل إعلان |
| POST | `/api/v1/owner/apartments/{id}/photos` | رفع صور مصنفة |
| DELETE | `/api/v1/owner/apartments/{id}/photos/{photoId}` | حذف صورة |
| PATCH | `/api/v1/owner/apartments/{id}/availability` | Available/Rented |

فرض ملكية الإعلان عبر Policy. لا يقبل Backend owner_id من Flutter كمصدر موثوق.

## Engagement
| Method | Endpoint | Purpose |
|---|---|---|
| GET | `/api/v1/favorites` | المفضلة |
| POST | `/api/v1/apartments/{id}/favorite` | إضافة |
| DELETE | `/api/v1/apartments/{id}/favorite` | إزالة |
| POST | `/api/v1/apartments/{id}/reports` | بلاغ |
| POST | `/api/v1/apartments/{id}/reviews` | تقييم وفق أهلية الدور |
| GET | `/api/v1/notifications` | الإشعارات |
| PATCH | `/api/v1/notifications/{id}/read` | قراءة إشعار |
| PATCH | `/api/v1/notifications/read-all` | قراءة الكل |

## Content
- GET `/api/v1/ads`
- GET `/api/v1/legal-tips`
- GET `/api/v1/legal-tips/{slug}`

## Admin API (Protected)
- قائمة Pending، تفاصيل إعلان، Approve/Reject مع سبب.
- معالجة البلاغات وإنشاء بلاغ يدوي.
- إدارة الإعلانات والنصائح والـ Lookups والمرافق والعلامات المميزة.
- تغيير حالة التوفر مع تسجيل المسؤول.

## Advanced API
- `/api/v1/owner/apartments/{id}/viewing-slots`
- `/api/v1/apartments/{id}/viewing-requests`
- `/api/v1/owner/viewing-requests`
- `/api/v1/roommate-profiles`
- `/api/v1/roommate-requests`
- APIs للفيديو وتقييم المالك والإعلان والشركات.

## Implementation notes
استخدم Form Requests وAPI Resources وPolicies. لا ترجع password أو national_id الخام أو روابط مستندات خاصة. حالات HTTP المقترحة: 201، 401، 403، 404، 422، 429.
