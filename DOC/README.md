# SMS Ark — Project Documentation

هذا المجلد هو المرجع الموحد لمتطلبات المنتج وشاشات Flutter وتصميم قاعدة البيانات وعقد Backend وخطة التنفيذ. وجود بند هنا لا يعني أنه منفذ في الكود.

## مرجع الشاشات
- DOC/02: تفاصيل Welcome وLogin وSign Up وPassword Management وEdit Profile وAdd Property.
- DOC/03: قواعد الحسابات والأمان وتغيير كلمة المرور.
- DOC/04: نموذج العقار ومراجعته.
- DOC/08: تصميم قاعدة البيانات المستهدف.
- DOC/09: عقد REST API.
- DOC/18: تطابق أسماء حقول Flutter وAPI وDB.

## المشروع
- Repository: mazen­sabry2712/sms_ark
- Branch: main
- Backend: Laravel 13
- Client: Flutter
- API: REST JSON تحت /api/v1
- الأدوار العامة: student وtenant وowner. Admin دور داخلي.

## قواعد العمل
1. الكود يحدد ما نُفذ، والـ DOC يحدد العقد المستهدف.
2. DOC/18 هو مرجع أسماء الحقول القياسية.
3. لا تغيّر key أو type أو Required/Optional أو enum دون تحديث التوثيق وإبلاغ Flutter.
4. لا تقبل role أو user_id أو is_approved من العميل لمنح صلاحية.
5. لا تخلط users.gender مع property_type أو housing_type.
6. لا تخلط approval_status مع availability_status.
7. يمكن استخدام Packages جاهزة بعد التأكد من توافقها مع Laravel 13 والترخيص والصيانة والأمان؛ تثبيتها وحده لا يعني اكتمال الميزة.
8. بقية مراحل المنتج تظل كما هي في المستندات 06 و07 و12 و14.