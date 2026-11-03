# 13. Decisions & Open Questions

هذا المستند يسجل ما تم تحديده وما يحتاج تأكيدًا، حتى لا يضيف الفريق افتراضات إلى الكود.

## مثبت من شاشات Flutter المرسلة
| الموضوع | القرار |
|---|---|
| الأدوار العامة | student / tenant / owner |
| Student Registration | governorate + college + verification_document |
| Tenant Registration | governorate |
| Owner Registration | لا governorate ولا college |
| Edit Profile | avatar + full_name + phone |
| National ID | readonly ولا يقبل التعديل |
| Change Password | current_password + new_password + confirmation |
| Forgot Password | email ثم OTP أربعة أرقام ثم Reset |
| Add Property | title, monthly_price, rooms_count, bathrooms_count, property_type, district, notes, latitude, longitude |
| Property Type | student أو tenant |
| Student Property | capacity وhousing_type |
| Housing Type | boys أو girls |
| Approval | العقار لا يظهر قبل موافقة الإدارة |
| Availability | لا تظهر في نموذج الإضافة الأول |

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
| DEC-08 | is_approved أم approval_status؟ | approval_status مصدر الحقيقة وis_approved قيمة مشتقة في API |
| DEC-09 | هل يبدأ العقار Available بعد الموافقة؟ | المقترح نعم؛ يحتاج تثبيتًا |
| DEC-10 | سياسة حذف العقار | Archive/Soft Delete مقترح |
| DEC-11 | موقع العقار دقيق أم تقريبي؟ | يحسم قبل الإطلاق |
| DEC-12 | اختيار Admin Package | يختار بعد فحص Laravel 13 والترخيص والصيانة |
| DEC-13 | مزود Push | FCM أو بديل بعد فحص Flutter |
| DEC-14 | ظهور رقم المالك مع مجانية البداية | لا تربط بالدفع قبل اعتماد الرحلة |

## قرارات سابقة تظل كما هي
- المدن الأولية أسيوط وأسيوط الجديدة.
- المقارنة مستبعدة من MVP.
- Roommate Matching والفيديو والمعاينات المتقدمة وSaaS والوسيط والدفع الفعلي خارج MVP.
- Favorites وReports وViews وReviews وNotifications وAds وLegal Tips وDeep Links تبقى في مراحلها الحالية دون تغيير.

عند حسم أي نقطة، سجل التاريخ وصاحب الاعتماد والأثر على DB/API/Flutter.