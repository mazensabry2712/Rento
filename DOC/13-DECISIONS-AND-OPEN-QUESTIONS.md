> **Decision register:** This file retains the detailed historical decision notes. The consolidated current register is [DOC/28 — Business Decisions](28-BUSINESS-DECISIONS.md). Update DOC/28 whenever a business decision is approved or changed; keep this file as supporting history and field-level context.

# 13. Decisions & Open Questions

هذا المستند يسجل ما تم تحديده وما يحتاج تأكيدًا، حتى لا يضيف الفريق افتراضات إلى الكود.

## مثبت من شاشات Flutter المرسلة
| الموضوع | القرار |
|---|---|
| الأدوار العامة | student / tenant / owner |
| Student Registration | governorate + college + verification_document |
| Tenant Registration | governorate |
| Owner Registration | لا governorate ولا college |
| Edit Profile | avatar + full_name + phone + governorate اختيارية عند إرسالها من Flutter |
| National ID | readonly ولا يقبل التعديل |
| Change Password | current_password + new_password + confirmation |
| Forgot Password | email ثم OTP أربعة أرقام ثم Reset |
| Add Property | title, monthly_price, rooms_count, bathrooms_count, property_type, district, notes, latitude, longitude |
| Property Type | student أو tenant |
| Student Property | capacity وhousing_type |
| Housing Type | boys أو girls |
| Approval | العقار لا يظهر قبل موافقة الإدارة |
| Availability | لا تظهر في نموذج الإضافة الأول |
| Booking requester roles | الطالب والمستأجر العادي كلاهما يستطيع إنشاء طلب حجز |
| Owner Booking inbox | المالك يرى طلبات عقاراته فقط، مع بيانات مقدم الطلب |
| Requester governorate | المالك يرى محافظة الطالب أو المستأجر من users.governorate |
| Booking states | pending / approved / rejected / cancelled |
| Booking cancellation | مقدم الطلب يلغي Pending فقط |
| Owner decision | المالك يقبل أو يرفض Pending فقط وعلى عقاره |
| Notification storage | Database Notifications من Laravel، مع API للمستخدم الحالي |
| Notification triggers | booking_received / booking_approved / booking_rejected / booking_cancelled / property_approved / property_rejected |
| Push provider | Firebase Cloud Messaging (FCM) |
| FCM device lifecycle | Login يرسل ويحفظ fcm_token؛ Logout يرسل ويحذف Token الجهاز الحالي فقط |
| Property contact | تفاصيل العقار يجب أن تعرض owner.full_name وowner.phone |
| Favorites — owner | المالك مسموح له باستخدام Favorites |
| Favorites response | owner.full_name وowner.phone فقط داخل Favorite Response |

## نقاط تحتاج قرارًا
| ID | السؤال | الاقتراح |
|---|---|---|
| DEC-01 | فلتر الطالب يعتمد beds_count أم capacity؟ | الشاشة الحالية توفر capacity فقط؛ لا تضف beds_count قبل التأكيد |
| DEC-02 | هل rooms_count يمكن أن يكون صفرًا للاستوديو؟ | تأكيد الحد الأدنى |
| DEC-03 | هل نحتاج address بجانب district؟ | الشاشة الحالية تعرض district فقط |
| DEC-04 | governorate وcollege نصوص أم IDs؟ | Lookup IDs أفضل عند جاهزية البيانات، مع تحديث العقد |
| DEC-05 | هل يوجد Email Verification OTP مستقل؟ | لا توجد شاشة تحقق بريد ضمن الشاشات الحالية |
| DEC-06 | هل الصورة الشخصية إلزامية عند التسجيل؟ | اختيارية، وتعدل من Edit Profile |
| DEC-07 | Change Password يبطل أي توكنات؟ | المقترح إبطال الأجهزة الأخرى والإبقاء على الحالي |
| DEC-08 | تمثيل موافقة العقار | is_approved عمود DB؛ approval_status قيمة API مشتقة من بيانات المراجعة |
| DEC-09 | هل يبدأ العقار Available بعد الموافقة؟ | المقترح نعم؛ يحتاج تثبيتًا |
| DEC-10 | سياسة حذف العقار | Archive/Soft Delete مقترح |
| DEC-11 | موقع العقار دقيق أم تقريبي؟ | يحسم قبل الإطلاق |
| DEC-12 | اختيار Admin Package | حُسم في 8 نوفمبر 2026: لا نستخدم Package؛ لوحة Laravel Blade shell + Vite + TypeScript مخصصة، مع إبقاء API مستقلة عن Flutter. |
| DEC-13 | مزود Push | تم اعتماد Firebase Cloud Messaging (FCM) وإضافة FCM HTTP v1 sender؛ يتبقى ضبط Service Account credentials وتشغيل Queue Worker واختبار جهاز فعلي |
| DEC-14 | ظهور رقم المالك مع مجانية البداية | لا تربط بالدفع قبل اعتماد الرحلة |
| DEC-15 | هل Booking يقبل move_in_date؟ | ظهر في مثال Owner Requests فقط؛ يلزم تأكيد Flutter والمنتج قبل إضافته إلى Request/DB |
| DEC-16 | هل قبول Booking يحول العقار إلى rented؟ | لا يتم التغيير تلقائيًا قبل تحديد أن القبول يعني إتمام الإيجار |
| DEC-17 | هل يمنع وجود أكثر من طلب Pending لنفس المستخدم والعقار؟ | يلزم قرار منتج قبل وضع Unique/validation |
| DEC-18 | مدة الحجز الدنيا والعليا | duration_months اختياري؛ يلزم اعتماد الحدود إذا كانت مطلوبة |
| DEC-19 | Firebase credentials وطريقة الإرسال | FCM HTTP v1 sender منفذ؛ يلزم تجهيز Service Account credentials على السيرفر والتحقق من صلاحيات FCM API |
| DEC-20 | هل نحتاج endpoint منفصل لتسجيل FCM Token؟ | Login/Logout هما المسار الأساسي حسب طلب العميل؛ endpoint منفصل اختياري عند الحاجة |
| DEC-21 | أهلية Reviews | حُسم ونُفذ: student وtenant فقط، بعد قبول المالك للحجز المرتبط بالعقار. هذا يثبت قبول الطلب ولا يثبت اكتمال مدة الإيجار؛ يمكن تشديده عند إضافة إتمام إيجار موثق. |
| DEC-22 | مراجعة Reviews | حُسم ونُفذ: التقييم يبدأ pending ولا يظهر للعامة إلا بعد اعتماد الإدارة؛ حالات pending/approved/rejected، والرفض يتطلب سببًا. مراجعة واحدة لكل مستخدم لكل عقار. لا يوجد تعديل أو حذف ذاتي في MVP. |
| DEC-23 | Viewing Appointments | اعتماد مدة Slot، مهلة الإلغاء وإعادة الجدولة، حدود المواعيد، ومنع التعارض الزمني، وقواعد قبول المالك |
| DEC-24 | Deep Links | اعتماد الدومين النهائي، صفحة fallback للويب، وربط Android App Links وiOS Universal Links مع Flutter |
| DEC-25 | Ads CMS | CRUD أولي منفذ في لوحة الإدارة: عنوان/نص/صورة/رابط/لغة/ترتيب/تفعيل/جدولة بداية ونهاية. ما زال اعتماد مواضع وأشكال العرض داخل Flutter وسياسة النشر النهائي مطلوبًا. |
| DEC-26 | Legal Tips CMS | CRUD أولي منفذ ضمن CMS مع العربية والإنجليزية والنشر والجدولة. ما زالت التصنيفات التفصيلية ومراجعة المحتوى وسجل الإصدارات قرارات لاحقة. |
| DEC-27 | Visual Admin Panel | حُسم ونُفذ في 8 نوفمبر 2026: لوحة Laravel Blade + Vite + TypeScript، مع صفحات المستخدمين والعقارات والحجوزات والطلاب والبلاغات والمرافق والعمولات وCMS وسجل النشاط. |
| DEC-28 | Commission policy and launch offer | إعداد العمولة مرن بالجنيه المصري EGP، كنسبة أو مبلغ ثابت، مع أساس وتكرار وطرف متحمل. حملة إطلاق رينتو تمنح خصم 100% لكل الأدوار. عند تداخل العروض تطبق الحاسبة أعلى نسبة خصم فقط دون جمع الخصومات. التكرار الشهري يحسب على الإيجار الشهري لكل شهر؛ والمرة الواحدة تستخدم إيجار أول شهر أو قيمة العقد. الإعدادات الافتراضية (مالك/إيجار أول شهر/مرة واحدة) ليست اعتمادًا قانونيًا. السجل للقراءة فقط والتقديري ليس مستحقًا. لا تنشأ مطالبة أو عملية تحصيل من قبول الحجز؛ يلزم إتمام إيجار موثق ووسيلة تحصيل معتمدة. خيار split لا يفترض نسبة توزيع غير معتمدة. |
| DEC-29 | Unique listing codes | حُسم ونُفذ: كل سجل في `properties` يحصل على كود موحد وفريد تلقائيًا، مهما كان `property_type` (`student` أو `tenant`). وفق صلاحيات النظام الحالية، Owner هو من ينشئ الإعلانات، والطالب والمستأجر يبحثان ويحجزان؛ إضافة الكود لا تغيّر هذه الصلاحيات. لا يرسل المستخدم الكود ولا يغيره. كود الإعلان يبقى محجوزًا نهائيًا حتى بعد الحذف الصلب عبر سجل دائم، وتُمنح الأكواد للإعلانات الحالية بأثر رجعي. السعة `capacity` والصور والمرافق لا تنشئ أكوادًا فرعية؛ كود واحد لكل إعلان مستقل. عمود `properties.code` مطلوب وفريد على مستوى قاعدة البيانات. |

## قرارات سابقة تظل كما هي
- المدن الأولية أسيوط وأسيوط الجديدة.
- المقارنة مستبعدة من MVP.
- Roommate Matching والفيديو والمعاينات المتقدمة وSaaS والوسيط والدفع الفعلي خارج MVP.
- Favorites وReports وViews وReviews وNotifications وAds وLegal Tips وDeep Links تبقى ضمن النطاق، مع اعتماد صلاحية Owner في Favorites وتقليص بيانات المالك داخل Favorite Response إلى الاسم والهاتف. Reviews API ومراجعتها الإدارية منفذتان؛ deep links والمعاينات ما زالت قرارات لاحقة.
- Booking Requests وDatabase Notifications وFCM token lifecycle وFCM HTTP v1 sender منفذة في الكود؛ التوصيل الفعلي لـ Push ينتظر بيانات Firebase الآمنة واختبار جهاز فعلي.

عند حسم أي نقطة، سجل التاريخ وصاحب الاعتماد والأثر على DB/API/Flutter.