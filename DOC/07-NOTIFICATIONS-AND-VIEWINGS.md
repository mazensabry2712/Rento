# 7. Notifications, Booking Notifications & Viewing Appointments

## 1. Database Notifications

يعتمد مركز الإشعارات داخل التطبيق على Laravel Database Notifications باستخدام `Notifiable` الموجود في User model.

كل Notification يتضمن:
- `id`: معرف الإشعار.
- `type`: اسم نوع الإشعار.
- `data`: JSON يحوي `title` و`body` ومراجع الكيانات مثل `booking_id` و`property_id`.
- `read_at`: NULL إذا لم يقرأ المستخدم الإشعار، وقيمة زمنية عند القراءة.
- `created_at` و`updated_at`.

يعرض API قيمة `is_read` مشتقة من `read_at` حتى تتوافق مع واجهة Flutter، ولا ينشئ عمودًا مكررًا باسم `is_read` في جدول Laravel القياسي.

جميع عناوين وأوصاف الإشعارات التلقائية للمستخدمين تكون باللغة العربية، بما في ذلك طلبات الحجز وقرارات المراجعة واختبار Firebase. يجب أن يكتب المشرف عنوان ونص الإشعار الجماعي باللغة العربية أيضًا.

## 2. Notification Events

| Type | Trigger | Recipient |
|---|---|---|
| `booking_received` | إنشاء طلب حجز جديد | مالك العقار |
| `booking_approved` | قبول طلب الحجز | الطالب أو المستأجر مقدم الطلب |
| `booking_rejected` | رفض طلب الحجز | الطالب أو المستأجر مقدم الطلب |
| `booking_cancelled` | إلغاء مقدم الطلب لطلب Pending | مالك العقار |
| `property_approved` | موافقة الإدارة على العقار | مالك العقار |
| `property_rejected` | رفض/إلغاء الإدارة للعقار | مالك العقار |

يجب إنشاء الإشعار بعد نجاح تغيير حالة الحجز أو قرار الإدارة، وليس قبل نجاح العملية. لا تسمح للعميل بتحديد `user_id` المستلم؛ يستنتج Backend المستلم من العلاقة والعملية.

## 3. Notification API — Implemented

كل المسارات تتطلب `auth:sanctum` و`account.approved`.

| Method | Endpoint | الوظيفة |
|---|---|---|
| GET | `/api/v1/notifications` | قائمة إشعارات المستخدم الحالي |
| PATCH | `/api/v1/notifications/{id}/read` | تعليم إشعار المستخدم الحالي كمقروء |
| PATCH | `/api/v1/notifications/read-all` | تعليم كل إشعارات المستخدم الحالي كمقروءة |

Query:
- `is_read=0|1` اختياري.
- `page` للصفحات.

Response list:
- `success`
- `unread_count`
- `data[]`: `id` و`title` و`body` و`type` و`is_read` و`created_at` و`data`.
- `meta`: `current_page` و`last_page` و`total`.

يجب التأكد أن عمليات القراءة لا تسمح لمستخدم بتعديل إشعار مستخدم آخر.

## 4. Firebase Cloud Messaging (FCM)

اختار العميل FCM لقنوات Push. تخزين Token الجهاز مستقل عن جدول Database Notifications:

- لكل مستخدم أكثر من FCM Token، واحد لكل جهاز/تثبيت.
- Login يستقبل `fcm_token` اختياريًا، يحفظه أو يحدّث ربطه بالمستخدم، ويعيده ضمن `data.fcm_token` عند إرساله.
- Logout يستقبل Token الجهاز الحالي، يحذف هذا Token المرتبط بالمستخدم الحالي، ثم يلغي Sanctum Token الحالي.
- لا يؤدي Logout من جهاز واحد إلى حذف Tokens الأجهزة الأخرى.
- يفضل التعامل مع Token نفسه إذا انتقل إلى حساب آخر وفق سياسة ملكية واضحة، وعدم الاحتفاظ بنسخ مكررة.

تخزين Tokens وحده لا يعني أن Push يعمل. يلزم إعداد Firebase Admin credentials وربط خدمة إرسال من Backend واختبار وصول الرسائل على أجهزة فعلية. لا تضع Service Account credentials في Flutter أو Git.

**حالة التنفيذ (2026-11-06):** تم تنفيذ Database Notifications API وأحداث الحجز ومراجعة العقار، كما تم تنفيذ تسجيل FCM Tokens وحفظها مشفرة لكل جهاز. إرسال Push يستخدم FCM HTTP v1 ويعمل عبر Queue. يتطلب التفعيل ضبط `FIREBASE_PROJECT_ID` و`GOOGLE_APPLICATION_CREDENTIALS` بملف Service Account آمن خارج Git، وتشغيل Queue Worker. لا يعتبر وصول Push على جهاز فعلي مختبرًا بمجرد نجاح اختبارات Backend.

## 5. Booking Requests Notifications

تفاصيل دورة الحجز وجداولها ومساراتها في DOC/09. يجب أن تنتج أحداث الحجز الإشعارات المحددة في القسم 2، سواء كان مقدم الطلب طالبًا أو مستأجرًا.

## 6. Viewing Appointments — Advanced

هذه الميزة منفصلة عن Booking Requests:
1. المالك يحدد Availability Slots.
2. الطالب/المستأجر يختار Slot أو يقترح وقتًا حسب السياسة.
3. ينشأ Viewing Request بحالة Pending.
4. يصل إشعار للمالك.
5. المالك يقبل أو يرفض.
6. عند القبول يُحجز الموعد ويُمنع حجز نفس الفترة مرة أخرى.
7. يمكن إضافة الإلغاء/إعادة الجدولة لاحقًا.

حالات مقترحة: Pending / Accepted / Rejected / Cancelled / Completed.

يخزن التوقيت UTC داخليًا ويعرض حسب المنطقة الزمنية المعتمدة (Africa/Cairo مقترح للسوق المصري).

## 7. أوقات المعاينة
المتطلب المتقدم أن المالك يحدد أوقات المعاينة عند رفع الشقة. استخدم جدول Slots متعدد، لا حقل موعد واحد ثابت داخل property.

## 8. Implementation Notes — 2026-11-06

- `GET /api/v1/notifications` يعيد `unread_count` وPagination؛ `is_read` يشتق من `read_at`.
- `PATCH /api/v1/notifications/{id}/read` و`PATCH /api/v1/notifications/read-all` يعملان ضمن إشعارات المستخدم المصادق عليه فقط.
- Login يقبل `fcm_token` اختياريًا، ويعيد `data.fcm_token` فقط عند إرساله. من لا يرسل الحقل يحتفظ بشكل Response القديم.
- Logout يقبل `fcm_token` اختياريًا ويحذف هذا الجهاز فقط؛ من لا يرسله يحتفظ بسلوك Logout القديم ويُبقي سجلات FCM حتى يرسل Flutter Token الجهاز عند الخروج.
- `user_fcm_tokens.token` مشفر بقاعدة البيانات، ويستخدم `token_hash` الفريد لمنع التكرار ونقل ملكية نفس التثبيت للحساب الذي يسجل الدخول به حديثًا.
- لا تحفظ Firebase Service Account JSON داخل المستودع. المسار المضاف إلى `.gitignore` هو `storage/app/firebase/`.
- Queue Worker مطلوب للإرسال الفعلي عند تهيئة Firebase؛ على البيئة المحلية يمكن تشغيل `php artisan queue:work`.