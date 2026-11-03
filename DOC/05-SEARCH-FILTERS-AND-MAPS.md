# 5. Search, Filters, Sorting & Maps

تظل مرحلة Search & Discovery كما هي في خطة المشروع، مع توحيد أسماء الحقول مع شاشة Add Property.

## النتائج
- تعرض العقارات المعتمدة فقط (approval_status = approved).
- يمكن إخفاء rented افتراضيًا أو عرضه بعلامة واضحة وفق تصميم Flutter.
- لا تعرض بيانات الهوية أو مستندات التحقق.

## فلاتر MVP
| الفلتر | API field | الملاحظة |
|---|---|---|
| نوع العقار | property_type | student أو tenant |
| المدينة | city_id عند توفر Lookup | أسيوط وأسيوط الجديدة في البداية |
| الحي | district | حقل نصي |
| السعر الأدنى | min_price | يقارن مع monthly_price |
| السعر الأعلى | max_price | يقارن مع monthly_price |
| عدد الغرف | min_rooms | للمستأجر |
| نوع السكن الطلابي | housing_type | boys أو girls |
| السعة | min_capacity | لا تساوي beds_count تلقائيًا |

لا تفترض أن capacity هو عدد الأسرة؛ capacity تعني سعة الأفراد. تظل أي فلاتر متفق عليها سابقًا كما هي، مع حسم أي اختلاف في DEC-01.

## Sorting
- newest
- price_asc
- price_desc
- most_viewed

السعر المرجعي monthly_price. لا يقبل Backend اسم عمود أو SQL order حرًا من العميل.

## الخريطة
- يحفظ العقار latitude وlongitude.
- يعرض Flutter Marker وفق الإحداثيات.
- district هو الوصف النصي للحي.
- لا تنشأ إحداثيات وهمية.
- تحديد الموقع الدقيق أو التقريبي للعامة نقطة قرار في المستند 13.

## الأداء
Pagination، وفهارس مناسبة على approval_status وproperty_type وmonthly_price وrooms_count وcity_id وcreated_at. تجنب N+1، واستخدم صورًا مصغرة في النتائج.