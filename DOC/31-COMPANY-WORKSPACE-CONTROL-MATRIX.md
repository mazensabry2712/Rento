# RENTO — Company Workspace Control Matrix

**Document:** DOC/31 — Company Workspace, Multi-Tenancy & Permission Control Matrix  
**Version:** 2.7 — Workspace UI Delivery & Verification Snapshot  
**Prepared:** 2026-11-20  
**Repository:** mazensabry2712/Rento  
**Reviewed code baseline:** d4bb0272d154001f3923cc443eb1069bf81bfca4  
**Status:** Company Workspace dashboard, rooms/beds, viewing and rental/handover UI modules are on main; individual Owner/Broker web portal added at /owner; both portals support viewing-slot editing; finance/chat modules remain unimplemented and current-head verification is pending

> **مهم:** المستند يوثق التصميم والتنفيذ الموجودين على main، لكنه لا يُعد موافقة على القرارات المفتوحة أو تصريحًا بتشغيل Migration أو تغيير Production. أي Schema change أو نقل ملكية أو توسيع صلاحيات يتطلب اختبارات ومراجعة Staging وRollback.

---

## 1. الهدف والنطاق

RENTO منصة واحدة تخدم:
- حسابات الأفراد الحالية: Student وTenant وOwner وBroker.
- شركات العقارات، ولكل شركة Workspace مستقل.
- إدارة مركزية للمنصة بواسطة Super Admin واحد، مع أدوار Platform Staff محدودة.
- إدارة العقارات والحجوزات والموظفين والأدوار والإعدادات المسموح بها داخل كل شركة.

الهدف إن الشركة تدير عملياتها اليومية من غير ما تشوف أو تعدّل أي بيانات تخص شركة ثانية، مع احتفاظ مالك المنصة بالإشراف المركزي والوصول الإداري لكل الشركات.

المواصفة تحدد:
1. Permission Catalog ثابتًا ومسمّيات موحدة.
2. مصفوفة صلاحيات للمنصة والشركات.
3. Scope صريح لكل Permission.
4. قواعد تفويض تمنع التصعيد الذاتي أو منح صلاحيات غير مملوكة.
5. إعدادات Global وCompany وCentral Overrides.
6. دورة الحسابات والعضويات والدعوات والجلسات.
7. عزل بيانات العقارات والحجوزات وواجهات API وFlutter.
8. Audit Events والعمليات الحساسة.
9. Security Acceptance Tests.
10. مراحل تنفيذ تدريجية وضمانات Backward Compatibility.

### 1.1 مبدأ الحماية الأساسي

لا يكفي امتلاك Permission للوصول إلى Resource. كل طلب لازم ينجح في جميع الشروط التالية:

1. هوية المستخدم موثقة.
2. الحساب نفسه مسموح له بالدخول.
3. العضوية في الشركة المطلوبة Active، إن كان الطلب Company-scoped.
4. الشركة نفسها Active، إن كان الطلب Company-scoped.
5. Permission موجودة في الـ Scope الصحيح.
6. المورد تابع فعلًا للشركة الحالية.
7. حالة المورد تسمح بالفعل المطلوب.
8. لا توجد قاعدة حماية أعلى تمنع العملية، مثل حماية Primary Owner أو اعتماد الإعلان مركزيًا.

إخفاء زر من Dashboard ليس Authorization. كل Write وRead حساس لازم يتحقق على السيرفر.

---

## 2. حالة المتطلبات: مؤكد، توصية، مفتوح

### 2.1 قرارات مؤكدة من مالك المنتج

| ID | القرار |
|---|---|
| CW-REQ-01 | يوجد Super Admin مركزي واحد يحتفظ بالتحكم والإشراف والوصول الإداري العام على RENTO. |
| CW-REQ-02 | Super Admin يستطيع إنشاء الشركات، عرضها، تهيئتها، إدارتها، تعليقها، إعادة تفعيلها ومراجعة نشاطها. |
| CW-REQ-03 | كل شركة لها Workspace مستقل وبيانات وموظفون وأدوار وعقارات وحجوزات وإعدادات مسموح بها تخصها فقط. |
| CW-REQ-04 | الشركة تدير موظفيها وصلاحياتهم داخل Workspace الخاص بها. |
| CW-REQ-05 | Super Admin ومدير الشركة المصرح له يستطيعان إنشاء/إدارة الموظفين وتعيين الصلاحيات فقط داخل حدود التفويض الممنوحة لكل واحد. |
| CW-REQ-06 | لا يجوز لشركة مشاهدة أو تعديل أو تصدير بيانات شركة أخرى. |
| CW-REQ-07 | المنصة تحتفظ بالوصول المركزي لكل الشركات؛ وصول موظف المنصة لا ينشئ عضوية شركة تلقائيًا. |
| CW-REQ-08 | المعمارية المستهدفة Single Database Multi-Tenancy باستخدام company_id وSpatie Laravel Permission Teams. |
| CW-REQ-09 | لا يتم كسر حسابات Owner/Student/Tenant/Broker الحالية أو علاقات العقارات والحجوزات أو عقد API أو Flutter flows. |
| CW-REQ-10 | اعتماد إعلانات العقارات العامة يظل من اختصاص RENTO، وليس الشركة صاحبة الإعلان. |
| CW-REQ-11 | Company Manager لا يستطيع منح Permission لا يمتلكها أو تتجاوز سقف التفويض الخاص به. |
| CW-REQ-12 | Company Manager لا يستطيع تغيير Primary Company Owner أو ترقية نفسه أو منح Platform Permissions. |

### 2.2 توصيات تصميمية في هذه النسخة

هذه توصيات تنفيذية وأمنية وليست قرارات تجارية نهائية إلا بعد اعتمادها:
- وجود Primary Owner واحد نشط لكل شركة، مع إمكانية وجود أكثر من Company Manager.
- استخدام Company Membership منفصلة عن UserRole الفردي.
- إنشاء الموظفين من خلال Invitation / Password Setup آمن بدل إرسال كلمة مرور دائمة.
- جعل جلسة لوحة الشركة مرتبطة بسياق عضوية وشركة محددين.
- منع الحذف الفعلي للشركات والعضويات والسجلات التشغيلية؛ الإيقاف أو الأرشفة يحافظان على التاريخ.
- فصل صلاحيات رؤية بيانات المستأجر الحساسة عن صلاحيات مشاهدة الحجز والرد عليه.
- عدم السماح بنقل Property بين الشركات من Form تعديل عادي.
- استخدام Platform Team ID محجوز منفصل عن Company Team IDs عند تطبيق Spatie Teams.

### 2.3 قرارات مفتوحة قبل مراحل التنفيذ الحساسة

تظل الأسئلة في القسم 20 بحاجة اعتماد صريح، خصوصًا:
- تفاصيل نقل Primary Owner.
- طريقة إنشاء كلمة المرور وتسليمها.
- سياسة الحجوزات الموجودة وقت تعليق الشركة.
- حدود الخطط والموظفين والعقارات.
- شكل جلسات المستخدم متعدد الشركات.
- سياسة نقل ملكية العقارات والحجوزات.
- مستوى بيانات المستأجر التي تظهر لموظف الحجز.
- مدد الاحتفاظ بالسجلات.
- قواعد حساب السعة بناءً على الحجوزات المقبولة.

---

## 3. الأدوار ونطاق الوصول

### 3.1 Platform Roles — Global

كل الأدوار التالية تعمل على مستوى منصة RENTO بالكامل، ولا تعني وجود Company Membership:

| الدور | الغرض | الحد الافتراضي |
|---|---|---|
| Platform Super Admin | المالك الإداري المركزي الوحيد | كل صلاحيات المنصة وكل Workspaces |
| Platform Operations | تشغيل الشركات ومتابعة حالة الـ Workspaces | إدارة تشغيلية محددة، دون إدارة صلاحيات المنصة |
| Platform Support | دعم الحالات والتذاكر | وصول محدود للحالة المطلوبة فقط |
| Property Moderator | مراجعة واعتماد ورفض الإعلانات | Moderation فقط |
| Platform Finance | متابعة مالية المنصة وفق الموديولات المتاحة | Finance فقط |
| Platform Auditor | مراجعة مستقلة للأنشطة والسجلات | Read-only |
| Custom Platform Role | دور مركزي مخصص | Permissions صريحة يمنحها Super Admin فقط |

**قاعدة:** حساب UserRole::Admin قديم لا يصبح Super Admin تلقائيًا. الوصول المركزي يتطلب Platform Membership وتعيينًا صريحًا. لا يُستخدم Role أو قيمة يرسلها العميل لإثبات Super Admin.

### 3.2 Company Roles — Company Scoped

| الدور | الغرض | الحد الافتراضي |
|---|---|---|
| Company Owner / Primary Owner | المسؤول الأساسي عن الشركة | صلاحيات الشركة التشغيلية كاملة، دون Platform Permissions |
| Company Manager | إدارة التشغيل والموظفين حسب التفويض | فقط الصلاحيات التي مُنحت له وسقف تفويضه |
| Property Manager | إدارة عقارات الشركة | عقارات وصور وأسعار وتأمين وإتاحة وإرسال للمراجعة |
| Booking Manager | متابعة حجوزات الشركة | مشاهدة الحجوزات والرد عليها؛ بيانات الاتصال Permission منفصل |
| Finance Viewer | قراءة التقارير والبيانات المالية المسموح بها | Read-only |
| Custom Company Role | دور مصمم حسب وظيفة الموظف | Permissions محددة يدويًا داخل الشركة نفسها |

كل Company Role مرتبط بـ Company واحدة. لا يوجد Role شركة Global ولا يجوز إعادة استخدام Role A داخل Company B.

---

## 4. Permission Matrix

### 4.1 رموز المصفوفة

| الرمز | المعنى |
|---|---|
| ALL | كل العمليات المسموح بها داخل النطاق المحدد |
| VIEW | قراءة فقط |
| MANAGE | تعديل/إدارة داخل النطاق المحدد |
| REVIEW | مراجعة Moderation |
| D | تفويض فقط للصلاحيات التي يملكها الفاعل وداخل Delegation Ceiling |
| LIMITED | وصول محدد حسب Permission منفصلة وحالة/سبب العملية |
| EXPLICIT | لا توجد صلاحية افتراضية؛ يجب اختيار Permission صريحة |
| — | لا وصول افتراضي |

### 4.2 Platform Permission Matrix — Global Scope

| الدور | Dashboard / Workspace | Companies | Staff / Roles / Permissions | Properties / Photos / Pricing / Deposit / Availability / Submission | Bookings / Responses / Tenant Contact | Reports / Finance | Settings | Audit Logs | Platform-wide Controls |
|---|---|---|---|---|---|---|---|---|---|
| Platform Super Admin | ALL لكل المنصة وكل Workspaces | ALL: إنشاء وعرض وتعديل وتعليق وتفعيل | ALL: موظفو المنصة وعضويات الشركات وأدوار المنصة والشركات | ALL بما فيها moderation والتحكم المركزي والنقل المحكوم | ALL مع وصول حساس مسجل | ALL | ALL Global وOverrides | ALL | ALL |
| Platform Operations | VIEW؛ فتح Workspace فقط بصلاحية | VIEW/UPDATE تشغيلي؛ التعليق أو التفعيل فقط لو مُنح صراحة | VIEW للعضويات؛ إدارة موظفي الشركات فقط بتفويض مركزي محدد؛ لا إدارة Platform Roles افتراضيًا | VIEW؛ لا اعتماد إعلانات افتراضيًا | VIEW تشغيلي محدود؛ لا بيانات اتصال حساسة افتراضيًا | تقارير تشغيلية فقط؛ لا Finance افتراضيًا | Global Defaults تشغيلية فقط لو مُنحت | VIEW ضمن نطاق العمل | لا تحكم في صلاحيات المنصة أو Super Admin |
| Platform Support | Dashboard VIEW | بيانات الشركة اللازمة لحالة دعم محددة | لا تعديل أدوار؛ عرض حالة عضوية عند الحاجة فقط | VIEW للحالة المطلوبة دون تعديل | Support VIEW لحجز محدد؛ Tenant Contact يحتاج Permission منفصلة | لا وصول مالي افتراضيًا | — | سجلات مرتبطة بالحالة فقط | — |
| Property Moderator | Dashboard VIEW | VIEW لبيانات الشركة المرتبطة بالإعلان | — | REVIEW/APPROVE/REJECT/CANCEL حسب Permission؛ لا إدارة صور أو أسعار نيابة عن الشركة إلا بإجراء إداري موثق | — | مؤشرات مراجعة فقط | سياسات المراجعة للقراءة | Moderation Audit VIEW | لا يغير صلاحيات أو إعدادات الشركة |
| Platform Finance | Dashboard VIEW | VIEW للبيانات اللازمة للمالية | — | VIEW محدود عند الحاجة المالية | VIEW مالي محدود؛ لا Tenant Contact افتراضيًا | FINANCE VIEW/MANAGE حسب الموديول الفعلي؛ العمولة المركزية Permission منفصلة | Finance settings فقط لو مُنحت | Finance Audit VIEW | لا تحكم في الشركات أو الأدوار |
| Platform Auditor | Dashboard VIEW | VIEW | VIEW للعضويات والأدوار والصلاحيات | VIEW | VIEW مع إخفاء بيانات الاتصال افتراضيًا | VIEW فقط | VIEW فقط | VIEW/EXPORT حسب التفويض | لا يكتب أو يعلق أو يفعّل أو يعتمد |
| Custom Platform Role | EXPLICIT | EXPLICIT | EXPLICIT | EXPLICIT | EXPLICIT | EXPLICIT | EXPLICIT | EXPLICIT | لا Super Admin ولا ترقية ذاتية ولا إنشاء Platform Permissions |

**قواعد Platform Matrix:**
1. Platform Support وOperations وModeration وFinance وAuditor أدوار مستقلة وليست درجات تلقائية من Super Admin.
2. Platform Auditor لا يحصل على أي Write Permission.
3. Platform Support لا يحصل تلقائيًا على أرقام الهواتف أو المستندات الشخصية أو السجلات المالية التفصيلية.
4. Platform Operations لا يستطيع تعديل Platform Roles أو Permission Catalog.
5. Platform Moderator لا يستطيع اعتماد إعلان إذا لم تكن لديه Permission الاعتماد المحددة؛ صلاحية view/review وحدها لا تكفي.
6. كل دخول من موظف المنصة إلى Workspace شركة يسجل في Platform Audit، مع actor وcompany وسبب الوصول.
7. Custom Platform Role لا يستطيع إنشاء أو منح Platform Roles؛ إدارة صلاحيات المنصة محمية للسوبر أدمن.

### 4.3 Company Permission Matrix — Company Scope

| الدور | Dashboard / Workspace | Companies | Staff | Roles / Permissions | Properties | Photos | Pricing / Deposit / Availability / Submission | Bookings / Responses | Tenant Contact | Reports / Finance | Settings | Company Audit | Platform-wide Controls |
|---|---|---|---|---|---|---|---|---|---|---|---|---|---|
| Company Owner / Primary Owner | ALL داخل شركته | VIEW لملف شركته فقط؛ لا Companies أخرى | ALL داخل شركته مع حماية Primary Owner | إنشاء وإدارة وتعيين Company Roles والتفويض داخل Company Scope | ALL لعقارات شركته | ALL | ALL؛ الإرسال للمراجعة فقط | ALL لعقارات شركته | حسب سياسة الخصوصية؛ الوصول الحساس مسجل | ALL داخل بيانات شركته | كل إعدادات الشركة القابلة للتخصيص | VIEW/EXPORT حسب السياسة | — |
| Company Manager | VIEW حسب التفويض | VIEW لملف شركته فقط | D؛ إدارة الموظفين الأقل منه فقط وبحدود التفويض | D؛ إنشاء/تعديل/تعيين Roles بصلاحيات لا تتجاوز سقفه | EXPLICIT | EXPLICIT | EXPLICIT لكل عملية | EXPLICIT | Permission منفصلة | EXPLICIT | EXPLICIT | VIEW إذا مُنح | — |
| Property Manager | VIEW محدود | — | — | — | VIEW/CREATE/UPDATE/ARCHIVE حسب الدور | VIEW/UPLOAD/DELETE/REORDER حسب التفويض | MANAGE؛ Submit للمراجعة؛ لا Approve Public Listing | — | — | تقارير عقارات محدودة فقط لو مُنحت | — | — | — |
| Booking Manager | VIEW محدود | — | — | — | VIEW أساسي للعقار المرتبط بالحجز فقط | — | — | VIEW/RESPOND للحجوزات التابعة لشركته | لا، إلا مع company.bookings.view_tenant_contact | تقارير حجوزات فقط لو مُنحت؛ لا Finance تلقائيًا | — | — | — |
| Finance Viewer | VIEW محدود | — | — | — | لا وصول افتراضيًا | — | لا تعديل | مؤشرات مالية/حجوزات مجمعة فقط لو مُنحت | — | VIEW فقط؛ لا تعديل أو تحصيل | — | VIEW مالي فقط لو مُنحت | — |
| Custom Company Role | VIEW فقط لو مُنحت | — | EXPLICIT | EXPLICIT + D فقط لو مُنحت | EXPLICIT | EXPLICIT | EXPLICIT | EXPLICIT | Permission منفصلة | EXPLICIT | EXPLICIT | EXPLICIT | — |

**قواعد Company Matrix:**
- كل خانة Company تعني الشركة الحالية فقط.
- Company Owner لا يملك أي platform.*.
- Company Manager لا يرث كل صلاحيات Company Owner تلقائيًا.
- وجود company.staff.invite لا يعني امتلاك company.permissions.delegate.
- وجود company.bookings.view لا يعني رؤية رقم هاتف المستأجر.
- وجود company.properties.view لا يعني تعديل السعر أو التأمين أو الإتاحة.
- لا يوجد Company Role يملك اعتماد الإعلان العام أو تغيير سياسة RENTO المركزية.
- Custom Company Role لا يستطيع إنشاء Permission جديدة؛ يختار من Permission Catalog المعتمد فقط.

---

## 5. Permission Catalog — مفاتيح ثابتة ونطاق صريح

أي Permission غير موجودة في هذا الكتالوج لا تُنشأ من Dashboard. إضافة Permission جديدة تتطلب تغييرًا برمجيًا ومراجعة أمنية واختبارات وتحديث التوثيق.

### 5.1 Platform Permissions — Global

كل المفاتيح التي تبدأ بـ platform. هي Global ولا تُمنح من Company Workspace.

| Permission Key | Scope | الاستخدام |
|---|---|---|
| platform.dashboard.view | Global | مشاهدة لوحة المنصة |
| platform.companies.view | Global | مشاهدة كل الشركات |
| platform.companies.create | Global | إنشاء شركة |
| platform.companies.update | Global | تعديل بيانات الشركة المركزية |
| platform.companies.suspend | Global | تعليق شركة |
| platform.companies.activate | Global | إعادة تفعيل شركة |
| platform.workspaces.view | Global | مشاهدة Workspace |
| platform.workspaces.access | Global | دخول إداري إلى Workspace مع تسجيل السبب |
| platform.workspaces.manage | Global | إدارة Workspace مركزيًا |
| platform.workspaces.override_settings | Global | فرض Override مركزي |
| platform.memberships.view | Global | مشاهدة عضويات الشركات |
| platform.memberships.manage | Global | إنشاء/تعديل/تعليق/إزالة عضوية شركة |
| platform.users.view | Global | مشاهدة حسابات المستخدمين بالقدر المسموح |
| platform.users.moderate | Global | مراجعة/حظر حساب على مستوى المنصة |
| platform.roles.view | Global | مشاهدة أدوار المنصة |
| platform.roles.manage | Global | إنشاء/تعديل/تعيين أدوار المنصة |
| platform.permissions.catalog.view | Global | مشاهدة Permission Catalog |
| platform.permissions.delegate | Global | تفويض صلاحيات Platform؛ محمية للسوبر أدمن |
| platform.properties.view | Global | مشاهدة عقارات المنصة |
| platform.properties.review | Global | مراجعة إعلان |
| platform.properties.approve | Global | اعتماد إعلان عام |
| platform.properties.reject | Global | رفض إعلان |
| platform.properties.cancel | Global | سحب/إلغاء اعتماد وفق السياسة |
| platform.properties.transfer | Global | نقل ملكية عقار بإجراء مركزي محكوم |
| platform.bookings.view | Global | مشاهدة الحجوزات مركزيًا |
| platform.bookings.support_view | Global | مشاهدة حجز محدد لغرض دعم موثق |
| platform.bookings.view_tenant_contact | Global | مشاهدة بيانات اتصال المستأجر مركزيًا |
| platform.bookings.manage | Global | إجراء إداري مركزي على الحجز وفق السياسة |
| platform.reports.view | Global | مشاهدة التقارير المركزية |
| platform.reports.export | Global | تصدير التقارير المركزية |
| platform.finance.view | Global | مشاهدة بيانات مالية المنصة |
| platform.finance.manage | Global | إدارة عملية مالية يدعمها النظام فعليًا |
| platform.commissions.manage | Global | إدارة إعدادات عمولة RENTO |
| platform.settings.view | Global | مشاهدة إعدادات المنصة |
| platform.settings.manage | Global | تعديل الإعدادات العامة |
| platform.audit.view | Global | مشاهدة Platform Audit |
| platform.audit.export | Global | تصدير Platform Audit |
| platform.content.manage | Global | إدارة المحتوى العام |
| platform.amenities.manage | Global | إدارة كتالوج المرافق العام |
| platform.integrations.manage | Global | إدارة تكاملات المنصة |

### 5.2 Company Permissions — Company Scoped

كل المفاتيح التي تبدأ بـ company. مرتبطة بشركة واحدة وTeam ID يساوي company_id.

| Permission Key | Scope | الاستخدام |
|---|---|---|
| company.dashboard.view | Company | مشاهدة Dashboard الشركة |
| company.workspace.view | Company | مشاهدة بيانات Workspace |
| company.settings.view | Company | مشاهدة إعدادات الشركة |
| company.settings.update | Company | تعديل الإعدادات المسموح بها |
| company.staff.view | Company | مشاهدة موظفي الشركة |
| company.staff.invite | Company | إنشاء وإرسال دعوة موظف |
| company.staff.create | Company | إكمال إنشاء حساب موظف بعد قبول دعوة/إثبات هوية |
| company.staff.update | Company | تعديل بيانات عضوية الموظف غير المحمية |
| company.staff.suspend | Company | تعليق عضوية موظف أدنى من الفاعل |
| company.staff.remove | Company | سحب عضوية موظف أدنى من الفاعل |
| company.roles.view | Company | مشاهدة أدوار الشركة |
| company.roles.create | Company | إنشاء Role مخصص من الكتالوج |
| company.roles.update | Company | تعديل Role مخصص |
| company.roles.assign | Company | تعيين Role لموظف ضمن سقف التفويض |
| company.permissions.delegate | Company | تفويض صلاحيات ضمن Delegation Ceiling |
| company.properties.view | Company | مشاهدة عقارات الشركة |
| company.properties.create | Company | إنشاء عقار للشركة |
| company.properties.update | Company | تعديل عقار تابع للشركة |
| company.properties.archive | Company | أرشفة عقار الشركة |
| company.properties.submit | Company | إرسال عقار لمراجعة RENTO |
| company.properties.photos.view | Company | مشاهدة صور العقار الخاصة |
| company.properties.photos.upload | Company | رفع صور عقار |
| company.properties.photos.delete | Company | حذف صور عقار |
| company.properties.photos.reorder | Company | تغيير ترتيب الصور |
| company.properties.pricing.view | Company | مشاهدة الأسعار |
| company.properties.pricing.update | Company | تعديل السعر |
| company.properties.deposit.view | Company | مشاهدة مبلغ وشروط التأمين |
| company.properties.deposit.update | Company | تعديل مبلغ وشروط التأمين |
| company.properties.availability.view | Company | مشاهدة الإتاحة |
| company.properties.availability.update | Company | تعديل الإتاحة |
| company.bookings.view | Company | مشاهدة حجوزات عقارات الشركة |
| company.bookings.respond | Company | قبول/رفض/الرد على طلب الحجز حسب Workflow |
| company.bookings.view_tenant_contact | Company | مشاهدة بيانات اتصال المستأجر |
| company.reports.view | Company | مشاهدة تقارير الشركة |
| company.reports.export | Company | تصدير تقارير الشركة |
| company.finance.view | Company | مشاهدة البيانات المالية المسموح بها للشركة |
| company.activity.view | Company | مشاهدة سجل نشاط الشركة |
| company.activity.export | Company | تصدير سجل نشاط الشركة |

### 5.3 Permissions حساسة

لا تُضم هذه الصلاحيات تلقائيًا إلى أي Role عام:
- company.bookings.view_tenant_contact وplatform.bookings.view_tenant_contact.
- أي وصول إلى مستندات هوية أو بيانات شخصية إضافية، إذا أُضيف مستقبلًا.
- company.reports.export وplatform.reports.export.
- تعديل السعر والتأمين.
- أرشفة عقار عليه Booking نشط أو التزام قائم.
- platform.properties.transfer.
- platform.finance.manage وplatform.commissions.manage.
- platform.workspaces.access.
- company.staff.suspend/remove للمديرين أو أصحاب الصلاحيات العالية.

يفضل تسجيل Event عند مشاهدة بيانات اتصال حساسة وعند كل Export، وليس فقط عند التعديل.

---

## 6. Global vs Company Scope

| نوع المورد/العملية | Scope | القاعدة |
|---|---|---|
| Platform Super Admin | Global | وصول مركزي على كل المنصة |
| Platform Staff Roles | Global | لا تتحول إلى Company Membership |
| Companies Registry | Global | لا تظهر تفاصيل الشركات لمستخدم شركة أخرى |
| Workspace الحالي | Company | Company ID مشتق من Membership موثوقة |
| Company Staff | Company | عضويات الشركة الحالية فقط |
| Company Roles/Permissions | Company | team_id = company_id |
| Platform Roles/Permissions | Global | سياق منصة محجوز؛ لا يُمنح من الشركة |
| Company Properties | Company | كل استعلام يثبت company_id من السيرفر |
| Individual Properties | Individual | تظل مرتبطة بـ user_id الحالي |
| Company Bookings | Company | مشتقة من ملكية العقار، مع Snapshot مستقبلي عند اعتماده |
| Individual Bookings | Individual | تظل مرتبطة بعلاقة property/tenant الحالية |
| Company Settings | Company | Override مسموح فقط للمفاتيح القابلة للتخصيص |
| Platform Settings | Global | المصدر المركزي للإعدادات |
| Company Activity | Company | لا يقرأها إلا أعضاء الشركة المصرح لهم |
| Platform Audit | Global | لا يقرأه إلا Platform Roles المصرح لها |
| Public Listing | Public after RENTO approval | لا يفتح لمجرد إنشاء الشركة أو إرسال العقار |

**قاعدة مهمة:** إرسال company_id في URL أو Body أو Query لا يثبت حق الوصول. الـ Server يستخرج النطاق من العضوية أو من Resource موثوق بعد فحص ملكيته.

---

## 7. Delegation Engine — التفويض ومنع التصعيد

### 7.1 معادلة التفويض

الصلاحيات التي يستطيع الفاعل منحها داخل Company معينة تساوي تقاطع:

**Effective Permissions للفاعل في الشركة**  
∩ **Delegation Ceiling الممنوح له**  
∩ **Permissions المسموح بها للشركة والخطة**  
∩ **Company Permissions فقط**  
− **Protected Permissions / Protected Memberships**

لا يجوز للفاعل منح Permission لا يمتلكها بنفسه، حتى لو كان لديه company.permissions.delegate.

### 7.2 شروط منح Permission

قبل إنشاء Role أو تعيينه أو تحديث صلاحيات موظف، يجب على السيرفر التحقق من:
1. الفاعل لديه company.permissions.delegate إذا كان الإجراء تفويضًا.
2. الفاعل لديه Permission المراد منحها حاليًا.
3. Permission موجودة داخل Delegation Ceiling الخاص بالفاعل.
4. Permission من نوع company.* وليست platform.*.
5. Permission متاحة للشركة حسب إعدادات المنصة والخطة.
6. الفاعل يستطيع إدارة العضو المستهدف؛ لا يتجاوز مستوى سلطته.
7. لا يكون المستهدف هو الفاعل نفسه عند تغيير Role أو Permission أو Delegation.
8. لا تكون العملية محاولة لتعديل Primary Owner أو Role محمي.
9. كل عناصر الطلب تمر بالتحقق داخل Transaction واحدة؛ إذا فشل عنصر واحد لا يُحفظ أي جزء من التعديل.

### 7.3 قيود إلزامية غير قابلة للتجاوز

- Company Manager لا يمنح Permission لا يملكها.
- Company Manager لا يتجاوز Delegation Ceiling.
- Company Manager لا ينشئ Role أعلى من صلاحياته.
- Company Manager لا يضيف لنفسه Permission أو Role أعلى.
- Company Manager لا يرفع Delegation Ceiling لنفسه أو لمدير أعلى منه.
- Company Manager لا يستطيع منح أي platform.* أو Platform Role.
- Company Manager لا يستطيع إنشاء Super Admin أو Platform Staff.
- Company Manager لا يستطيع تغيير Primary Owner أو تعليق عضويته أو سحبها.
- Company Manager لا يستطيع إدارة عضو أعلى منه أو مساويًا له إلا بصلاحية خاصة موثقة، ولا تتضمن هذه الصلاحية Primary Owner.
- لا يسمح بتعيين Role يحتوي Permission غير موجودة في سقف تفويض الفاعل.
- عند سحب Permission من المفوِّض، يعاد تقييم الصلاحيات التي فوضها؛ لا تستمر صلاحية الموظف التابع اعتمادًا على تفويض فقد مصدره.
- تعديل عدة Permissions أو Roles يتم في Transaction مع Audit واحد يوضح Before/After.
- لا يقبل السيرفر أسماء Permissions حرة من الواجهة؛ يقبل مفاتيح من Catalog فقط.

### 7.4 حماية Primary Owner

- Primary Owner كيان محمي، وليس مجرد Role عادي.
- Company Manager لا يستطيع تغيير عضويته أو Role الأساسي أو حالة عضويته.
- لا يجوز حذف أو تعليق أو إزالة آخر Primary Owner نشط.
- نقل الملكية عملية منفصلة، وليست تعديلًا عاديًا للموظفين.
- التوصية: النقل مركزي بواسطة Super Admin، مع سبب، وتأكيد من المالك الجديد، وتسجيل Audit.
- لا يصبح مدير عادي Primary Owner بمجرد منحه Company Owner Role.

### 7.5 صلاحيات Company Owner

- يمتلك صلاحيات الشركة التشغيلية كاملة افتراضيًا.
- لا يمتلك Platform Permissions.
- لا يعتمد إعلانات الشركة للعامة.
- لا يتجاوز Global Locked Settings.
- لا ينقل ملكية عقار بين الشركات.
- لا ينشئ Super Admin أو Platform Role.
- لا يمكن أن تصبح الشركة بلا Primary Owner نشط.

### 7.6 صلاحيات Super Admin

- يستطيع إنشاء الشركات وإدارة كل Workspaces.
- يستطيع إدارة Company Memberships وRoles وDelegation Ceilings.
- يستطيع منح Platform Roles وPermissions.
- يستطيع الدخول الإداري لأي Workspace.
- يستطيع تغيير Primary Owner بإجراء مركزي محمي.
- كل دخول أو تغيير مركزي حساس يسجل في Platform Audit.
- لا يتم الاعتماد على قيمة Role أو company_id مرسلة من العميل لإثبات صلاحياته.

---

## 8. Workspace Settings & Platform Defaults

### 8.1 طبقات الإعدادات وأولويتها

| الطبقة | المعنى | من يتحكم؟ |
|---|---|---|
| Global Locked | إعداد مركزي لا يقبل Override | Super Admin فقط |
| Plan / Entitlement | حدود أو Features مرتبطة بخطة الشركة | Super Admin/Platform Finance حسب الصلاحية |
| Global Default | قيمة افتراضية قابلة للتخصيص | Super Admin |
| Company Override | قيمة خاصة بالشركة | Company Owner أو Manager مفوض |
| Read-only Inherited | قيمة موروثة للعرض فقط | لا تعدلها الشركة |

ترتيب التطبيق:
1. Global Locked.
2. Plan / Entitlement limits.
3. Company Override إذا كان المفتاح قابلًا للتخصيص.
4. Global Default عند عدم وجود Override.

أي محاولة لتغيير Global Locked أو تجاوز حد الخطة ترفض وتسجل.

### 8.2 Global Locked Settings

- سياسات المصادقة وكلمة المرور والجلسات وإبطال الوصول.
- سياسات أمان البيانات والخصوصية وظهور بيانات المستأجر.
- Permission Catalog وPlatform Roles وSuper Admin access.
- سياسة اعتماد العقارات العامة.
- سياسات الاحتفاظ بالسجلات والتدقيق.
- إعدادات عمولة RENTO المركزية.
- مفاتيح Firebase والتكاملات والأسرار.
- قواعد Rate Limiting والحماية من الإساءة.
- حدود الرفع القصوى وأنواع الملفات المقبولة.
- Feature flags الأساسية التي تمنع أو تسمح بعمليات حرجة.
- سياسة تعليق الشركات والحسابات.
- عقود API العامة وسلوك Flutter.
- إعدادات قاعدة البيانات والتخزين والبنية التحتية.

### 8.3 Global Defaults قابلة للـ Override

- اللغة الافتراضية.
- ترتيب عناصر Dashboard.
- تنبيهات الواجهة الداخلية.
- تنسيق التقارير والتصدير.
- قوالب رسائل الشركة.
- إعدادات عرض الواجهة التي لا تؤثر على الأمان أو عقد API.
- قيم افتراضية تشغيلية غير إلزامية للعقار إذا اعتمدها المنتج.

### 8.4 Company-specific Settings

- الاسم التجاري والشعار والملف التعريفي.
- بيانات التواصل العامة للشركة.
- الفروع عند تنفيذ موديول الفروع.
- تفضيلات التنبيهات الداخلية.
- أعضاء الشركة ومسمياتهم الوظيفية.
- Company Roles المخصصة.
- إعدادات Dashboard المسموح بها.
- قوالب العقارات الداخلية.
- تفضيلات التقارير ضمن الصيغ المتاحة.

### 8.5 Limits / Plans

يمكن تجهيز مفاتيح مستقبلية لـ:
- عدد العقارات النشطة.
- عدد الموظفين.
- عدد الفروع.
- التخزين وعدد الصور.
- عدد عمليات التصدير.
- الموديولات المتاحة.

**غير معتمد:** الأسعار، الحدود الرقمية، فترة التجربة، الاشتراك والتحصيل والتجديد والتعليق بسبب عدم السداد. لا تُفترض أي قيمة تجارية قبل قرار منفصل.

---

## 9. User / Company Membership & Account Lifecycle

### 9.1 فصل الهوية عن العضوية

يظل User هو الحساب الأساسي للشخص. لا نخلط بين:
- users.role: تصنيف حساب RENTO الفردي الحالي.
- Platform Membership: حق دخول إدارة المنصة.
- Company Membership: حق دخول شركة بعينها.
- Spatie Role: مجموعة Permissions في Scope محدد.

لا يتم حذف أو إعادة تسمية users.role لمجرد إضافة Spatie roles(). وجود علاقة roles() لا يتطلب تغيير Enum UserRole.

### 9.2 الحسابات الحالية

| نوع الحساب الحالي | التعامل المستهدف |
|---|---|
| Owner | يظل Owner في Flutter؛ يمكن ربطه بعضوية شركة دون تغيير دوره الفردي |
| Student | يظل Student؛ لا يتحول إلى موظف تلقائيًا |
| Tenant | يظل Tenant؛ لا يتحول إلى موظف تلقائيًا |
| Broker | يظل Broker وفق العقد الحالي؛ لا يكتسب Company Role تلقائيًا |
| Admin قديم | لا يصبح Super Admin تلقائيًا؛ يحتاج Platform Membership وتعيينًا صريحًا |
| Business-only | حساب لوحة شركة فقط؛ ممنوع من Public Flutter Login |

يمكن لنفس User أن يكون Owner فرديًا وموظفًا في شركة أو عضوًا في أكثر من شركة. كل سياق مستقل.

### 9.3 Company Membership

الحقول المنطقية المقترحة:
- id
- company_id
- user_id
- status: invited / active / suspended / removed
- job_title
- is_primary_owner
- invited_by_user_id
- joined_at
- suspended_at
- removed_at
- timestamps

القيود:
- Unique(company_id, user_id).
- المستخدم قد يملك Membership في عدة شركات.
- Role/Permission مرتبطة بالشركة ولا تنتقل إلى شركة أخرى.
- Removed لا يحذف User ولا يزيل عضوياته الأخرى.
- لا يتم منح عضوية اعتمادًا على البريد وحده دون إثبات الملكية.

### 9.4 Invitation / Password Setup

**التوصية الأمنية الافتراضية:**
1. Super Admin أو Company Manager المصرح له يدخل بيانات الموظف والبريد والدور/الصلاحيات المسموحة.
2. النظام ينشئ Invitation مرتبطة بشركة واحدة وبصلاحيات محددة.
3. Token عشوائي قوي؛ يخزن Hash فقط.
4. الرابط له مدة صلاحية واستخدام واحد.
5. البريد يطبع lowercase، وتمنع الدعوات النشطة المكررة لنفس الشركة والبريد.
6. إذا كان البريد لحساب موجود: يجب تسجيل الدخول أو إثبات ملكية البريد قبل ربط العضوية.
7. إذا كان البريد جديدًا: يفتح رابط آمن لتعيين كلمة المرور.
8. لا ترسل كلمة مرور دائمة أو صريحة في البريد.
9. يسجل قبول الدعوة والفاعل والمستخدم والوقت.

**إذا كان مطلوبًا إدخال كلمة مرور من مدير الشركة:** البديل المقبول أمنيًا هو Temporary Password عشوائية، تعرض مرة واحدة أو تسلم عبر قناة آمنة، مع Force Password Reset عند أول دخول. لا يسمح للمدير بتعيين كلمة مرور دائمة معروفة له، ولا تُرسل كلمات المرور في Audit أو Logs.

**قرار مطلوب:** اعتماد Invitation Link أم Temporary Password أم دعم الاثنين بضوابطهما.

### 9.5 دورة حالات العضوية

| الحالة | الوصول |
|---|---|
| invited | لا وصول للـ Workspace قبل قبول الدعوة |
| active | وصول حسب Permissions |
| suspended | لا وصول فوريًا؛ السجلات محفوظة |
| removed | العضوية ملغاة؛ لا وصول؛ إعادة الانضمام بدعوة جديدة أو إجراء استعادة مركزي |

### 9.6 تعليق الشركة

عند Company.status = suspended:
- يمنع دخول جميع Company Members إلى Workspace.
- يمنع إنشاء أو تعديل أو إرسال عقارات أو الردود التشغيلية من الشركة.
- تستبعد إعلانات الشركة من Public Discovery وتمنع صورها العامة وفق سياسة الإيقاف.
- لا تحذف العقارات أو الحجوزات أو تاريخ العمليات.
- لا تُلغى الحجوزات القديمة تلقائيًا.
- يظل Platform Super Admin وموظف الدعم المصرح له قادرين على الوصول لغرض المراجعة أو معالجة الحالات.
- يعاد التشغيل فقط عبر platform.companies.activate مع سبب وتسجيل Audit.

**توصية للحجوزات القائمة:** لا تقبل حجوزات جديدة، وتظل الطلبات/الحجوزات الحالية محفوظة. أي قرار إلغاء أو متابعة يتم بواسطة RENTO Support/Operations وفق صلاحية محددة، وليس بحذف آلي.

### 9.7 إبطال الجلسات والـ Tokens

- كل Request يعيد التحقق من حالة User وCompany Membership وCompany.
- تعليق العضوية يسحب وصول العضوية فورًا، حتى لو Token لم تنته صلاحيته.
- تعليق الشركة يسحب وصول جميع عضوياتها فورًا.
- Logout يبطل جلسة الشركة الحالية أو Token المرتبط بها.
- إزالة العضوية تبطل الوصول للشركة دون حذف User أو عضوياته في شركات أخرى.
- تغيير كلمة المرور أو حظر الحساب على مستوى User يتبع سياسة الحساب العامة.
- يوصى بسجل Company Access Session أو آلية مكافئة تربط الجلسة بـ membership_id وcompany_id، بحيث يمكن إبطال جلسة شركة A دون إبطال جلسة شركة B للمستخدم نفسه.
- لا يتم تخزين Token خام أو إظهاره في Audit.

### 9.8 Multi-company Membership

- المستخدم قد ينتمي إلى Company A وCompany B.
- كل Membership لها Status وRoles وDelegation Ceiling منفصل.
- Workspace واحد نشط في سياق الطلب الواحد.
- Switch Workspace عملية صريحة؛ تتحقق من Membership النشطة في الشركة المستهدفة.
- عند التبديل: يضبط Spatie Team Context، وتُمسح علاقات Roles/Permissions المحملة، ويعاد التحقق.
- لا يتم الاعتماد على company_id مخزن في Local Storage أو Session دون إعادة تحقق على السيرفر.

---

## 10. Data Isolation & Authorization

### 10.1 Single Database Multi-Tenancy

- قاعدة بيانات واحدة.
- كل Resource تابع لشركة يحمل company_id nullable أو علاقة موثوقة إلى Company.
- بيانات الأفراد الحالية تظل خارج Company Scope عندما لا يكون لها Company.
- كل استعلام Company يبدأ من Company Context تم التحقق منه على السيرفر.
- كل API Policy تجمع Permission + Membership + Company Status + Resource Ownership.
- company_id لا يؤخذ كدليل ملكية من العميل.

### 10.2 Spatie Permission Teams

التكوين المستهدف:
- teams = true.
- team_foreign_key = company_id.
- Company Role team_id = company_id.
- Platform Role في Platform Context محجوز.
- المستندات/التهيئة الحالية تستخدم Team ID محجوزًا للمنصة بقيمة 0، مع Company IDs موجبة؛ يجب تثبيت هذا الحجز واختباره وعدم السماح لشركة باستخدامه.
- ضبط Team Context قبل Authorization وRoute Model Binding.
- عند تبديل Team: setPermissionsTeamId ثم تنظيف علاقات roles وpermissions ثم إعادة التحقق.
- Jobs/Commands تحدد Team Context صراحة وتعيد السياق السابق بعد الانتهاء.
- لا تسمح لطلب شركة بتغيير Team Context إلى قيمة من Body أو Query.

### 10.3 Route / Query / Binding Rules

- Company route model binding يكون scoped إلى الشركة الحالية، وليس Model::find(id) فقط.
- Query Filters وSearch وPagination وExports تضيف company_id filter إلزاميًا.
- Cache keys تتضمن company_id.
- Storage paths الخاصة بالصور تتضمن معرف الشركة والعقار، والتحقق يتم قبل تسليم الملف.
- Notifications وQueue Jobs تحمل company_id وmembership context موثوقًا.
- أي Job لا يجد Company/Status/Authorization context صالحًا يفشل بأمان.
- أي محاولة ID tampering ترجع 404 أو 403 دون كشف بيانات شركة أخرى.
- لا يعتمد Authorization على إخفاء الروابط أو الأزرار في Dashboard.

### 10.4 Properties — الحفاظ على ملكية الأفراد

**الحالة الحالية التي يجب عدم كسرها:**
- properties.user_id مستخدم في ملكية العقارات الفردية.
- OwnerPropertyController يعتمد على علاقة المستخدم بالعقارات.
- OwnerBookingController يربط حجوزات المالك بالعقارات المملوكة له.
- PropertyResource الحالي يعرض Owner data ويتوقع توافقًا مع المستهلكين.
- تم إدخال company_id وcreated_by_user_id كحقول إضافية في شريحة الشركة، بينما user_id الفردي ما زال مطلوبًا في النسخة التي وثقها فحص الكود.

**قاعدة Backward Compatibility:**
- لا تجعل properties.user_id nullable ولا تفرض XOR بين user_id وcompany_id في هذه المرحلة.
- لا تحذف owner() أو user->properties() ولا تغير OwnerPropertyController أو OwnerBookingController لمجرد إدخال الشركات.
- Company routes تحدد Company من Membership الحالية وتربط العقار بـ company_id.
- created_by_user_id يسجل الموظف الذي نفذ الإنشاء، ولا يساوي بالضرورة المالك القانوني.
- لا تستخدم موظف الشركة كمالك فردي وهمي في API العام.
- Company listing يظهر هوية الشركة العامة، وليس رقم هاتف الموظف.
- يظل Resource Adapter يحافظ على الحقول/الأنواع التي يتوقعها Flutter إلى أن يثبت Contract Test أن شكلًا جديدًا آمن.

**قرار مستقبلي مفتوح:** هل ننتقل إلى Ownership Source abstraction أو user_id nullable + company_id XOR؟ لا يتم ذلك إلا في مرحلة مستقلة بعد تحليل كل العلاقات والـ Resources والـ Queries وFlutter.

### 10.5 Bookings — الحفاظ على العلاقات الحالية

- Booking يحتفظ بـ property_id وtenant_id والعلاقات الحالية.
- Company Booking scope يستنتج من Property.company_id الموثوق.
- لا يقبل company_id من Flutter أو Dashboard.
- التوصية بإضافة bookings.company_id nullable كـ Snapshot عند اعتماد التصميم النهائي، حتى لا يتغير التاريخ إذا نُقلت ملكية العقار لاحقًا.
- السجلات الفردية القديمة تظل company_id = null.
- لا يعاد تفسير Booking على أنه Rental أو عقد إيجار.
- قبول الحجز لا يعني تحصيل مبلغ أو إنشاء عقد أو تأكيد سداد.
- لا يتم تغيير قاعدة حساب السعة الحالية دون قرار واختبارات مستقلة.

**ملاحظة توافق:** وثائق التنفيذ الحالية تسجل أن Owner وCompany Booking controllers يحتسبان الحجوزات Approved ضمن السعة، ويضبطان availability_status إلى rented عند امتلاء Capacity رقمية. هذه قاعدة سلوك حالية تحتاج اعتمادًا تجاريًا قبل تعديلها.

### 10.6 Public Listings / Photos

- لا يظهر Company Property للعامة قبل اعتماد RENTO.
- تعليق الشركة أو أرشفة الإعلان يمنع Public Discovery وفق السياسة.
- Public Search يعرض اسم الشركة التجاري فقط في بطاقة البحث.
- تفاصيل العقار تعرض بيانات التواصل العامة للشركة حسب السياسة.
- لا يظهر رقم هاتف الموظف الذي أنشأ العقار.
- الصور الخاصة لا تُسلم عبر رابط عام غير محمي؛ Company Dashboard يستخدم Authorization قبل المعاينة.
- Direct URL وStorage path لا يتجاوزان Policy.

---

## 11. API, Dashboard & Flutter Boundaries

### 11.1 Company API

المسارات الحالية أو المقترحة يجب أن تحافظ على فصل واضح:
- Company Authentication / Logout.
- Workspace list / switch / dashboard.
- Company staff / roles / permissions.
- Company properties / photos / submission.
- Company bookings / responses.
- Company reports / finance.
- Company settings / activity.

أي Endpoint يكتب أو يقرأ Resource حساس لازم يطبق:
- Active User.
- Active Company Membership.
- Active Company.
- Company-scoped Permission.
- Resource belongs to current Company.

### 11.2 Platform API

مسارات Platform Admin تدير:
- Companies.
- Company Workspaces.
- Memberships.
- Platform Roles and Permission Catalog.
- Central moderation.
- Platform reports/finance/settings.
- Platform Audit.

Platform API لا تستخدم Team ID قادمًا من Company Dashboard.

### 11.3 Dashboard

- Super Admin Dashboard يعرض كل الشركات ومؤشرات المنصة والإدارة المركزية.
- Company Dashboard يعرض بيانات الشركة النشطة فقط.
- Sidebar والـ Actions تعتمد على capabilities من السيرفر، لكن كل Endpoint يعيد فحص Permission عند التنفيذ.
- لا يُعرض زر Staff Management لمستخدم لا يملك company.staff.view أو صلاحية الإدارة ذات الصلة.
- لا يلزم امتلاك company.staff.view لمجرد رؤية أزرار العقارات أو الحجوزات؛ كل موديول يعتمد على صلاحياته المستقلة.
- التصميم يظل متوافقًا مع Laravel Blade + Vite + TypeScript الحالي، وليس مطلوبًا تحويله إلى SPA.

### 11.4 Flutter Compatibility

- لا تتغير قيم Public Registration أو users.role دون عقد توافق.
- Owner/Student/Tenant/Broker الحاليون يحتفظون بنفس Login وMe وLogout ومساراتهم.
- Business-only account ممنوع من Flutter Public Login.
- Owner موجود ينضم لشركة دون تغيير UserRole الفردي.
- لا نرسل owner=null أو شكل JSON جديد قبل Contract Tests على Models/DTOs الفعلية.
- يمكن إضافة Company Provider fields بشكل Additive فقط بعد إثبات عدم كسر Flutter.
- Company listing لا يظهر للعامة قبل اعتماد RENTO واختبار العرض الفعلي على Flutter.
- أي تغيير في API field/type/enum/required status يتطلب تحديث DOC/09 وDOC/18 وإبلاغ Flutter قبل النشر.

---

## 12. Audit Logs & Protected Actions

### 12.1 Platform Audit Events

- إنشاء/تعديل/تعليق/تفعيل شركة.
- فتح Workspace بواسطة Platform Staff أو Super Admin.
- تغيير Global Setting أو فرض Company Override.
- إنشاء/تعديل/تعيين Platform Role.
- منح/سحب Platform Permission.
- إنشاء/تعليق/إزالة Company Membership مركزيًا.
- تعيين أو نقل Primary Owner.
- اعتماد/رفض/سحب اعتماد إعلان.
- نقل ملكية Property.
- مشاهدة بيانات Tenant حساسة أو تصديرها.
- عمليات مالية مركزية.
- محاولات Cross-company access أو Role Escalation.
- تغيير Permission Catalog أو إعداد Spatie Team.
- تغيير سياسة أمن أو Session أو Feature Flag.

### 12.2 Company Audit Events

- إنشاء/إرسال/إلغاء دعوة.
- قبول الدعوة وإكمال تفعيل الموظف.
- تعديل/تعليق/إزالة موظف.
- إنشاء/تعديل/تعيين Role.
- منح/سحب Permission أو Delegation.
- إضافة/تعديل/أرشفة/إرسال عقار للمراجعة.
- رفع/حذف/ترتيب صور.
- تعديل سعر أو Deposit أو Availability.
- مشاهدة Tenant Contact عند تفعيل Permission الحساسة.
- قبول/رفض/الرد على Booking.
- تصدير تقرير.
- تعديل Workspace Settings.

### 12.3 حقول Audit المقترحة

- actor_user_id
- actor_membership_id إن وجد
- actor_platform_membership_id إن وجد
- company_id nullable للأحداث العالمية
- action
- subject_type
- subject_id
- before_values وafter_values على Allowlist
- reason للعمليات الحساسة
- ip_address
- user_agent
- request_id / correlation_id
- session_id
- source: platform / company / flutter / system
- created_at

### 12.4 حماية السجلات

- Append-only من خلال التطبيق؛ لا توجد واجهة لتعديل أو حذف Audit Events.
- صلاحية المشاهدة منفصلة عن صلاحية التصدير.
- لا تسجل Passwords أو Invitation Tokens أو Sanctum Tokens أو Firebase Secrets.
- لا تخزن مستندات هوية أو بيانات شخصية كاملة داخل before/after.
- يتم إخفاء PII غير اللازمة.
- كل Super Admin/Support Workspace Access يسجل actor وcompany وسبب الوصول.
- محاولات الوصول المرفوضة تسجل Security Event دون تخزين أسرار الطلب.

---

## 13. Edge Cases & Security Acceptance Tests

كل الاختبارات التالية يجب تنفيذها على SQLite حيث يكون ذلك مناسبًا، وعلى MySQL 8.4 أو نسخة مطابقة لبيئة الإنتاج. نجاح إخفاء زر لا يكفي؛ يجب اختبار API والـ DB scope والملفات والـ Exports.

| ID | السيناريو | النتيجة المطلوبة |
|---|---|---|
| SEC-CW-01 | Company A تطلب Property ID تابعًا لـ B | 404/403 دون كشف بيانات |
| SEC-CW-02 | Company A تغيّر company_id في Body أو Query | القيمة لا تمنح وصولًا؛ تجاهلها أو رفضها |
| SEC-CW-03 | Company A تطلب Booking تابعًا لـ B | رفض |
| SEC-CW-04 | Company A تطلب Staff أو Role من B | رفض |
| SEC-CW-05 | Company A تحاول Export أو Search على بيانات B | لا تظهر نتائج B |
| SEC-CW-06 | تغيير ID في Photo URL أو Direct Storage URL | لا يتم تسليم صورة B |
| SEC-CW-07 | مستخدم بلا Membership يطلب Workspace | 403 |
| SEC-CW-08 | Membership suspended أو removed | رفض فوري حتى لو Token صالح |
| SEC-CW-09 | Company suspended | منع Company Dashboard/API والكتابة |
| SEC-CW-10 | Company suspended لديها Public Listings | لا تظهر في Public Discovery ولا تسلم صورها العامة |
| SEC-CW-11 | Manager يمنح Permission لا يمتلكها | رفض |
| SEC-CW-12 | Manager يتجاوز Delegation Ceiling | رفض |
| SEC-CW-13 | Manager يحاول منح platform.* | رفض |
| SEC-CW-14 | Manager يضيف Permission لنفسه أو يعدل Role الخاص به | رفض |
| SEC-CW-15 | Manager يحاول رفع Delegation Ceiling لنفسه | رفض |
| SEC-CW-16 | Manager يحاول تعديل أو تعليق Primary Owner | رفض |
| SEC-CW-17 | إزالة/تعليق آخر Primary Owner | رفض؛ الشركة لا تصبح بلا مالك أساسي |
| SEC-CW-18 | نقل Primary Owner إلى مستخدم غير Active | رفض |
| SEC-CW-19 | Role مخصص يحتوي Permission خارج سقف منشئه | رفض Transaction بالكامل |
| SEC-CW-20 | سحب Permission من Delegator | الصلاحيات التابعة يعاد تقييمها ولا تبقى غير مبررة |
| SEC-CW-21 | User عضو في A وB ويبدل Workspace | يرى بيانات وصلاحيات الشركة النشطة فقط |
| SEC-CW-22 | Team Permission cache بعد التبديل | لا تتسرب Permissions من الشركة السابقة |
| SEC-CW-23 | Queue Job لشركة A بعد Job لشركة B | لا يتسرب Team Context |
| SEC-CW-24 | Platform Auditor يحاول Write | 403 |
| SEC-CW-25 | Platform Support يطلب Tenant Contact بلا Permission | إخفاء/رفض |
| SEC-CW-26 | Super Admin يفتح Workspace | مسموح ومسجل في Platform Audit |
| SEC-CW-27 | Company Manager يحاول اعتماد إعلان شركته | رفض؛ الاعتماد مركزي |
| SEC-CW-28 | Invitation منتهية أو مستخدمة أو ملغاة | رفض |
| SEC-CW-29 | قبول دعوة لبريد موجود دون إثبات ملكية/مصادقة | لا تنشأ Membership |
| SEC-CW-30 | دعوة مكررة نشطة لنفس البريد والشركة | رفض أو إرجاع الدعوة القائمة وفق السياسة |
| SEC-CW-31 | إبطال جلسة عضوية A | لا يمكنها دخول A؛ عضوية B المستقلة لا تتأثر |
| SEC-CW-32 | تغيير كلمة مرور User | يطبق سلوك إبطال الجلسات حسب سياسة الحساب العامة |
| SEC-CW-33 | Owner قديم يسجل Flutter Login | نفس السلوك الحالي |
| SEC-CW-34 | Student/Tenant/Broker قديم يسجل Flutter Login | نفس السلوك الحالي |
| SEC-CW-35 | Business-only يحاول Flutter Login أو Public Registration | رفض |
| SEC-CW-36 | Owner Property CRUD الحالي | نفس Routes/Ownership/Response |
| SEC-CW-37 | Owner Booking index/approve/reject الحالي | نفس الملكية والسلوك |
| SEC-CW-38 | Flutter Individual Property Resource | نفس الحقول والأنواع والسلوك |
| SEC-CW-39 | Flutter Individual Booking Resource | نفس الحقول والأنواع والسلوك |
| SEC-CW-40 | Company Property Resource | لا يظهر موظف الشركة كمالك فردي ولا يكشف هاتفه |
| SEC-CW-41 | Booking لشركة يتم إنشاؤه | Company scope مشتق من Property، لا من Body |
| SEC-CW-42 | نقل Property مع Bookings تاريخية | لا يعاد كتابة تاريخ الحجوزات دون إجراء معتمد |
| SEC-CW-43 | حذف Role ما زال معينًا لموظفين | يمنع الحذف أو يستبدل بإجراء آمن ومسجل |
| SEC-CW-44 | شركتان لهما Role بنفس الاسم | لا تتداخل Permissions أو assignments |
| SEC-CW-45 | Super Admin أو موظف منصة يستخدم Company Team قديم | Global authorization لا يتلوث بسياق شركة سابق |
| SEC-CW-46 | تعديل حساس بدون Reason | يرفض إذا كانت العملية تتطلب سببًا |
| SEC-CW-47 | Audit Export بواسطة مستخدم VIEW فقط | يرفض |
| SEC-CW-48 | محاولة تعديل Audit Log | لا توجد عملية Write متاحة |
| SEC-CW-49 | عمليتا إزالة Owner متزامنتان | Transaction/Lock يمنع فقد آخر Primary Owner |
| SEC-CW-50 | Company Member يحاول تغيير company_id في Resource | لا تنتقل ملكية المورد ولا يتغير نطاقه |

---

## 14. Migration & Backward-Compatibility Safeguards

### 14.1 قواعد غير قابلة للتفاوض

- لا حذف أو إعادة تسمية users.role.
- لا تغيير UserRole Enum دون Flutter/API compatibility plan.
- لا تغيير Required/Nullable في Owner API دون Contract Test.
- لا تغيير properties.user_id أو owner() أو user->properties() قبل جرد كل الاستخدامات.
- لا تغيير Booking tenant_id أو property_id أو status semantics في نفس شريحة Multi-Tenancy.
- لا حذف سجلات أفراد أو حجوزات تاريخية.
- لا Backfill لقيم company_id دون مصدر بيانات موثق.
- لا تحويل كل Admin قديم إلى Super Admin تلقائيًا.
- لا migrate:fresh أو db:wipe أو destructive seeding على بيئة تحتوي بيانات.
- لا Production Migration قبل Backup وRehearsal وRollback.

### 14.2 التدرج المقترح للـ Schema

1. فحص Schema الفعلي في Production وForeign Keys وIndexes وDelete Rules.
2. تثبيت Spatie Teams Configuration قبل Migration الخاصة بالحزمة.
3. إنشاء Companies وCompany Memberships وPlatform Memberships والجداول المساندة.
4. إضافة company_id Nullable إلى موارد الشركة دون تغيير علاقات الأفراد.
5. استخدام created_by_user_id لتسجيل منشئ العقار، دون اعتباره Owner.
6. إبقاء properties.user_id Required في مرحلة التوافق الحالية.
7. عدم فرض XOR بين user_id وcompany_id الآن؛ التصميم الحالي للشركة يعتمد على إضافة company_id بجانب الربط الفردي القائم.
8. إضافة bookings.company_id Snapshot Nullable فقط بعد اعتماد سياسة التاريخ والنقل.
9. إضافة Indexes مناسبة لـ company_id/status/created_at بعد فحص حجم البيانات.
10. إضافة Constraints تدريجيًا بعد إثبات سلامة البيانات والنسخة الفعلية من MySQL.

### 14.3 Compatibility Rollout

- Schema توسعي أولًا.
- Code يدعم السجلات الفردية والشركات معًا.
- Feature Flag لتفعيل Company Operations.
- Contract Tests للـ Flutter وAPI.
- Staging على Backup حديث أو Dataset مماثل للإنتاج.
- مراقبة Logs وQueries وAuthorization denials.
- Rollback plan للكود والـ Schema قبل Production.
- لا تفعيل Public Company Listings قبل Flutter E2E وقبول RENTO Moderation.

---

## 15. Phased Implementation Plan

| المرحلة | النطاق | Dependencies | بوابة الخروج |
|---|---|---|---|
| Phase 0 — Compatibility Audit | مراجعة Production Schema وRoutes وResources وFlutter DTOs وAuth | وصول آمن إلى نسخة Schema ونسخة Flutter الفعلية | تقرير توافق وخطة Rollback |
| Phase 1 — Permission Core | تثبيت Permission Catalog وGlobal/Company Scope وSpatie Teams | اعتماد مفاتيح Permissions والـ Team ID | Tests لعزل Team وGlobal Context |
| Phase 2 — Identity & Membership | Membership lifecycle وmulti-company وsessions وinvites/password setup | قرار Session وCredential delivery | اختبارات الإيقاف والإبطال والدعوات |
| Phase 3 — Delegation & Roles | Company Roles وCustom Roles وDelegation Ceiling وحماية Owner | Phase 1 و2 | جميع اختبارات Escalation تمر |
| Phase 4 — Platform Control | Super Admin companies/workspaces/staff/roles/settings/audit | Platform Membership وPermission Core | إدارة مركزية كاملة مع Audit |
| Phase 5 — Company Dashboard | staff/roles/permissions/settings UI مع Capability Metadata | Company API وDelegation Engine | واجهة متجاوبة، API Authorization كامل |
| Phase 6 — Company Properties | Lifecycle/photos/pricing/deposit/availability/submit/moderation | Ownership compatibility design | Owner APIs كما هي، Company isolation كاملة |
| Phase 7 — Company Bookings | Inbox/detail/respond/contact/privacy/reporting | Property ownership mapping | Booking individual compatibility + Company isolation |
| Phase 8 — Flutter Public Provider | Company identity/provider fields وpublic listing | Flutter Contract Tests وModeration | لا Regression في Owner/Student/Tenant |
| Phase 9 — Staging & Pilot | Rehearsal وBackup/Rollback وتجربة شركة ثم شركتين | كل المراحل السابقة | Go/No-Go مكتوب قبل Production |

**ترتيب التنفيذ إلزامي:** لا يتم القفز إلى Company Public Listings أو Production قبل اكتمال Authorization وFlutter Contract Tests وStaging Rehearsal.

---

## 16. Definition of Done

لا تعتبر Company Workspace جاهزة للإطلاق إلا عند تحقق الآتي:

- Super Admin يملك التحكم المركزي الكامل في الشركات والـ Workspaces.
- Platform Staff يعملون بصلاحيات محدودة ومنفصلة.
- الشركة تدير موظفيها وأدوارها ضمن حدودها فقط.
- Delegation Engine يمنع أي Permission Escalation.
- لا يمكن تغيير أو إزالة Primary Owner من مدير شركة.
- Company A لا تقرأ أو تعدل أو تصدر أي Resource تابع لـ B.
- تغيير Team Context لا يسرب Roles أو Permissions أو Cache.
- تعليق Company أو Membership يبطل الوصول فورًا.
- Platform Audit وCompany Audit يسجلان العمليات الحساسة.
- بيانات Tenant Contact محمية بصلاحية مستقلة.
- Owner/Student/Tenant/Broker Login وAPI الحاليون يظلون متوافقين.
- Owner Property/Booking relationships وResources لا تتكسر.
- Business-only users ممنوعون من Flutter Public Login.
- Company Listings لا تظهر للعامة قبل RENTO approval.
- كل Security Acceptance Tests تمر على MySQL مماثل للإنتاج.
- DOC/09 وDOC/18 وDOC/21 وDOC/24 وDOC/25 وDOC/28 محدثة.
- Backup وMigration rehearsal وRollback موثقون قبل Production.
- موافقة Product Owner على القرارات المفتوحة مسجلة.

---

## 17. Implementation Status — Snapshot منفصل عن التصميم

هذا القسم يصف ما هو موجود في الكود وفق آخر مراجعة موثقة، ولا يحول أي Feature إلى قرار نهائي أو تصريح نشر.

### 17.1 موجود بالفعل على main وفق مراجعة الكود

- Spatie Permission 8.5.0 مع Teams وإعداد company_id، وPlatform Team ID = 0.
- Companies وCompany Memberships وPlatform Memberships وWorkspace Audit Logs.
- Permission Catalog وSuper Admin grant command.
- Platform APIs لإنشاء/عرض/تعليق/تفعيل الشركات.
- Company login/workspaces/logout، مع إرجاع Capability flags لكل مساحة عمل لإظهار التبويبات الممنوحة فقط، وبقاء حسابات Business معزولة عن Flutter login ما لم تكن ضمن Company Workspace مؤهل.
- Staff listing/creation/direct password/delegation/status APIs داخل الشركة.
- Responsive Company Dashboard للموظفين والصلاحيات والعقارات والحجوزات والإعدادات وسجل النشاط.
- Company Properties create/list/show/submit/update/archive/availability، ورفع/حذف الصور الخاصة.
- Company Booking inbox/detail/approve/reject.
- Company-specific CompanyBookingResource منفصل عن OwnerBookingResource.
- Permission company.bookings.view_tenant_contact: رقم هاتف المستأجر لا يظهر لموظف الشركة بمجرد امتلاك company.bookings.view؛ ويظل Owner Booking Resource دون تغيير. التحقق والتفويض وكتالوج التفويض تعتمد على الصلاحية الصريحة فقط، ولا يوجد تجاوز باسم company_manager.
- Migration backfill لصلاحية company.bookings.view_tenant_contact تضيفها لأدوار company_manager القديمة فقط عند غياب التعيين، مع مسح Spatie Permission Cache. تم تقوية rollback لتسجيل التعيينات التي أضافتها Migration وحدها، حتى لا يحذف منحًا يدويًا سابقًا؛ أُضيف اختبار backfill واختبار rollback، وينتظران إعادة التشغيل بعد آخر Commit. لم تُشغّل أي Migration جديدة على Production.
- PropertyResource يعرض العنوان والإحداثيات الخاصة داخل Workspace الشركة المطابق فقط عندما يملك المستخدم company.properties.view أو يكون Platform Super Admin؛ لا يوسّع ذلك صلاحيات الموقع في Public Discovery أو حسابات Business خارج مساحة الشركة.
- إعدادات الشركة تُطبّع الاسم وبيانات التواصل قبل التحقق، وتمنع الاسم الفارغ بعد إزالة المسافات. إنشاء موظفي الشركة والمنصة والشركات ومديريها يطبّع الاسم والبريد والهاتف الاختياري قبل التحقق.
- Company Settings GET/PATCH لحقل الاسم والبريد والهاتف فقط، مع تسجيل الحقول التي تغيرت دون تخزين القيم الجديدة داخل Audit metadata.
- Company Audit API بفلترة وصفحات، وواجهة تعرض البيانات المنقحة ضمن Company ID الحالي.
- Platform staff management API وواجهة مركزية، مع أدوار جاهزة محدودة: Company Viewer وCompany Operator وPlatform Auditor.
- PlatformMembership access_version مع Migration إضافية؛ Platform Tokens تحمل Ability مرتبطة بإصدار العضوية، وWeb Session يخزن الإصدار الحالي. كل تغيير فعلي لحالة العضوية يزيد الإصدار، وتعليق الموظف يلغي توكن لوحة المنصة. بعد إعادة التفعيل لا تعمل التوكنات أو الجلسات القديمة؛ يلزم تسجيل دخول جديد.
- CompanyMembership access_version مع Migration إضافية لكل مساحة عمل؛ توكن الشركة يحمل إصدار كل عضوية نشطة، وMiddleware يراجع الإصدار عند كل دخول Workspace. تغيير حالة موظف الشركة يبطل إصدار التوكن الخاص بهذه العضوية؛ بعد إعادة التفعيل لا يرجع التوكن القديم ولا تظهر المساحة في workspaces إلا بعد تسجيل دخول جديد. باقي مساحات الشركة الأخرى في نفس التوكن لا تتأثر.
- إيقاف الشركة أو إعادة تفعيلها يزيد `access_version` لكل عضوياتها داخل Transaction واحدة؛ توكن الموظف القديم لا يعود صالحًا لهذه الشركة بعد إعادة التفعيل. إذا كان الموظف عضوًا في شركة أخرى، تظل صلاحية تلك العضوية الأخرى كما هي. Login يقفل صفوف الشركات أولًا بترتيب ثابت ثم العضويات، بنفس ترتيب معاملة الإيقاف، لمنع إصدار Token بإصدار عضوية قديم أثناء سباق التعطيل.
- Protected Admin/Company dashboard API calls send the scoped Bearer token only and omit web-session cookies; web-session login/refresh/logout remain separate and continue using CSRF protection.
- Company Staff permission updates lock the target membership, recheck delegation authority, and save permission changes plus audit records in one transaction. Tests cover accepted changes and permission escalation rejection.
- موظفو المنصة يُنشأون كحسابات Business مستقلة بعضوية Platform Membership، وتسجيل دخولهم إلى واجهة مركزية محدودة؛ لا يحصلون على role:admin ولا على صفحات إدارة مستخدمي/عقارات/حجوزات التطبيق، ومسار Flutter login يرفضهم ولا يصدر لهم Mobile Token.
- إدارة موظفي المنصة والأدوار وإيقاف الوصول محصورة في Super Admin؛ الأدوار الجاهزة لا تحمل Permission إدارة الأدوار.
- Platform Audit API وواجهة عرض مركزية تعرض بيانات تشغيلية منقحة ولا تعرض IP أو User-Agent أو البريد/الهاتف من Metadata.
- Platform permission middleware يقبل العضوية النشطة والصلاحية المحددة في Platform Team؛ مسارات المنصة تشترط Token Ability باسم platform-dashboard وAbility تحمل إصدار العضوية الحالي؛ العضو القديم من نوع Admin لا يُرقّى تلقائيًا.
- إيقاف Platform Membership يمنع التوكنات الحالية ويُنهي Web Session عند أول طلب محمي بعد الإيقاف.
- اختبارات صريحة تمنع Platform Staff من دخول Flutter/mobile auth أو إصدار Mobile Token.
- يتم تصفير بيانات وصلاحيات واجهة الشركة عند الانتقال بين Workspaces حتى لا تتبقى حالة الواجهة السابقة.
- يتم تحديد Super Admin الخاص بمساحة الشركة مرة واحدة في Middleware وإعادة استخدامه في موارد الحجوزات لتجنب استعلام متكرر لكل حجز.
- Platform company list/status responses ترجع حقولًا تشغيلية محددة فقط ولا تكشف company.settings أو حقول الإدارة الداخلية؛ تحديث حالة الشركة وسجل النشاط في Transaction واحدة.
- Property/Booking capability metadata للواجهة، وCompany identity في Resource دون إظهار هاتف موظف الشركة.
- إخفاء إعلانات الشركة الموقوفة أو المحذوفة من Public Discovery وفق التغييرات المسجلة.
- Company-specific workspace login links.

### 17.2 ما زال غير مكتمل أو يحتاج تحققًا/قرارًا

- Full ownership semantics: العلاقة القانونية بين Company وPrimary Owner وproperties.user_id، وقواعد النقل/القبول/الرجوع.
- Booking company snapshot وسياسة نقل العقارات والحجوزات؛ لا يوجد دعم لنقل الملكية حاليًا.
- أدوار Platform Support وProperty Moderator وFinance وصلاحيات موديولاتهم؛ الأدوار الحالية تقتصر على الصلاحيات التي لها API فعلية.
- Custom Platform Role Builder؛ الموجود حاليًا ثلاثة أدوار جاهزة، ولا يمكن إنشاء مجموعة صلاحيات جديدة من الواجهة.
- توسيع Company Settings إلى إعدادات business-specific إضافية؛ واجهة الإعدادات الحالية تقتصر على الاسم والبريد والهاتف.
- Invitations وEmail Verification/Activation وForce Password Reset؛ إنشاء الموظف بكلمة مرور مباشرة ما زال هو المسار الحالي، دون تغيير.
- Password Recovery UI مخصصة لموظفي المنصة/الشركات، والتحقق من إعدادات البريد الفعلية.
- MFA لـ Super Admin مع Recovery/Break-glass plan.
- Real Flutter Contract/E2E على Models وواجهات العرض الفعلية؛ مستودع Flutter غير متاح ضمن المستودعات المتصلة وقت هذه المراجعة.
- Staging migration rehearsal وProduction backup/rollback acceptance.
- اعتماد سياسة الحجوزات القائمة عند تعليق الشركة.
- اعتماد حدود Plans وFinance/Billing والاحتفاظ بالبيانات.
- إعادة تشغيل الاختبارات بعد آخر تعديل لـ rollback-safe migration؛ نتيجة SQLite السابقة: 349 اختبارًا و2,295 assertion ناجحة على Commit 8f7c54f (قبل تعديل migration/rollback test). Job MySQL 8.4 موجود في CI لكنه لم يبدأ بسبب فشل تخصيص Runner. ما زال اختبار MySQL فعلي وBrowser E2E على Staging مطلوبين.

### 17.3 Verification & Production boundary

- آخر Production code baseline معروف: `5e54049fc92ce52140c5ba58faf04344a12ab0f7`. كل تغييرات هذه الدفعة موجودة على `main` ولم يتم نشرها إلى Production.
- آخر تشغيل SQLite محلي أرسله مالك المشروع على Commit `8f7c54fbd1a9364c4e40f9f90e5c509e9c7bf7f3`: الاختبارات المستهدفة 25/25 (197 assertions)، ثم المجموعة الكاملة 349/349 (2,295 assertions). هذا النجاح يسبق تعديلي rollback-safe migration واختبار rollback في Commit `6074435d8959104e59ca0281766902904ccb9288`)، لذلك يلزم تكرار التشغيل على آخر `main` قبل اعتبار التعديلين متحققًا منهما.
- GitHub Actions workflow يعرّف وظيفتين منفصلتين: SQLite suite وMySQL 8.4 suite. آخر Run موثق [Run 43875465186](https://github.com/mazensabry2712/Rento/actions/runs/43875465186) فشل في الوظيفتين قبل تنفيذ أي Step؛ بيانات GitHub تُظهر `runner_id=0` و`steps=[]`. أُعيد تشغيل الوظائف الفاشلة، وفشلت المحاولة الثانية بالطريقة نفسها قبل تخصيص Runner. هذا لا يثبت فشل الاختبارات، ولا يثبت نجاحها على CI؛ يلزم حل مشكلة GitHub-hosted Runner أو تشغيلها على Runner بديل معتمد.
- تم تعريف MySQL 8.4 service في workflow، لكن لم يتم تنفيذ migration أو test step عليه في التشغيلين السابقين. لا نضع علامة MySQL Passed قبل ظهور Job بدأ على Runner واكتماله بنجاح.
- `composer validate` و`composer audit --locked` و`npm run build` نجحت في تحقق سابق على Commit أقدم `5942fecaaa107ca25d14994c18bc1800f53bfc08`؛ لا تُعامل كتحقق نهائي لآخر Commit، ويجب إعادة تشغيلها بعد آخر تعديلات الكود والتوثيق.
- توجد ثلاث Migrations جديدة في نطاق هذه الدفعة: backfill صلاحية Tenant Contact، و`platform_memberships.access_version`، و`company_memberships.access_version`. Migration الـ backfill أصبحت تتعقب منح الصلاحية الذي أنشأته فقط لتجنب سحب منح يدوي سابق عند rollback. يلزم تشغيل Migration status/rehearsal على نسخة MySQL مماثلة لـ Production والتأكد من الجلسات والتوكنات بعد الترحيل. اختبار rollback الآلي ينفذ `down()` على SQLite transactional فقط؛ اختبار MySQL لعمليات DDL/rollback يتم على قاعدة منفصلة مؤقتة حسب DOC/32، لتجنب DDL implicit commit داخل معاملة `RefreshDatabase`.
- بعد إضافة حقول `access_version`، سيحتاج موظفو المنصة وموظفو الشركات إلى تسجيل دخول جديد للحصول على Tokens تحمل الإصدار الحالي؛ يجب قياس ذلك وإبلاغ المستخدمين في خطة النشر.
- لم يتم تنفيذ Production Migration أو Production Deployment لأي تغيير من هذه الدفعة. لم يتم تنفيذ Backup أو Staging rehearsal أو Rollback drill حتى تاريخ هذا التوثيق.
- مستودع Flutter/نسخة التطبيق المتصلة ببيئة الاختبار غير متاحين ضمن سياق هذه المراجعة؛ لذلك لا يوجد ادعاء بإتمام Flutter Contract/E2E. يلزم تشغيل اختبارات الدخول والملف الشخصي والحجوزات وبيانات العقار باستخدام نسخة Flutter الفعلية قبل تفعيل واجهات الشركات للعامة.

- Release rehearsal, isolated MySQL execution, Staging acceptance and rollback sequence are maintained in [DOC/32 — Company & Platform Release Runbook](32-COMPANY-PLATFORM-RELEASE-RUNBOOK.md).
- لا تُفعّل Company Public Listings ولا تنفّذ Production Migration قبل إغلاق بوابات MySQL وFlutter وStaging وBackup/Rollback، واعتماد القرارات المفتوحة ذات الأثر على الملكية والخصوصية والحجوزات والفوترة.
- Regression coverage added for company suspend/reactivate: membership versions advance on each real state transition, fresh login during suspension cannot mint a token for the suspended workspace, stale credentials remain invalid after reactivation, and the same token can continue using a separate active company membership. These tests await a fresh local run.

---

## 18. Open Decisions — Approval Gate

| ID | السؤال | التوصية | سبب الحاجة للاعتماد |
|---|---|---|---|
| CW-OPEN-01 | هل لكل شركة Primary Owner واحد فقط؟ | واحد نشط مع Managers مفوضين | Last-owner protection |
| CW-OPEN-02 | من يوافق على نقل Primary Owner؟ | Super Admin فقط مع قبول المالك الجديد | Ownership |
| CW-OPEN-03 | هل يدخل نفس User إلى Flutter وCompany Dashboard؟ | نعم للحسابات الفردية الموجودة؛ Business-only لا يدخل Flutter | Auth compatibility |
| CW-OPEN-04 | هل الموظف يستلم Invitation Link أم Temporary Password؟ | يظل إنشاء الحساب بكلمة مرور مباشرة بواسطة Super Admin أو Company Manager متاحًا كما هو حاليًا؛ إضافة Invitation/Force Reset قرار مستقل بعد إعداد البريد | Credential security |
| CW-OPEN-05 | ما آلية Business Session؟ | Session/Token مرتبط بعضوية واحدة مع إعادة فحص كل Request | Revocation/multi-company |
| CW-OPEN-06 | ماذا يحدث للحجوزات القائمة عند تعليق الشركة؟ | وقف الجديد والإبقاء على التاريخ ومعالجة الحالات بواسطة RENTO | Customer protection |
| CW-OPEN-07 | هل يجوز نقل Property بين شركة وفرد أو شركتين؟ | Super Admin فقط بإجراء منفصل وسبب | Ownership/history |
| CW-OPEN-08 | هل نضيف bookings.company_id Snapshot؟ | نعم قبل دعم نقل الملكية، مع إبقاء القديم null | Historical integrity |
| CW-OPEN-09 | ما مستوى Tenant Contact الذي يراه Booking Manager؟ | أقل بيانات لازمة؛ الهاتف Permission منفصل | Privacy |
| CW-OPEN-10 | هل الموافقة على الحجز تستهلك Capacity تلقائيًا؟ | لا تغيير قبل اعتماد قاعدة السعة الحالية | Existing behavior |
| CW-OPEN-11 | ما حدود العقارات والموظفين والتخزين؟ | إعدادات مركزية دون أرقام قبل اعتماد Plan | Commercial policy |
| CW-OPEN-12 | هل يوجد اشتراك مدفوع للشركات؟ | خارج هذه المرحلة | Billing |
| CW-OPEN-13 | ما مدة الاحتفاظ ببيانات الشركة بعد الإغلاق؟ | تحديدها بعد مراجعة قانونية/خصوصية | Retention |
| CW-OPEN-14 | هل يحتاج Super Admin إلى MFA إجباري؟ | نعم، يوصى بإلزامه قبل Production | Central account risk |
| CW-OPEN-15 | ما حدود Platform Support في الوصول إلى Workspace؟ | Case-scoped access مع Reason وAudit | Insider/privacy risk |
| CW-OPEN-16 | ما الـ Finance actions المدعومة فعلًا؟ | فصل التقارير عن التحصيل/الاسترداد/التسوية | Prevent implied financial authority |

---

## 19. Approval Checklist

### متطلبات المنتج المؤكدة
- [x] Super Admin مركزي واحد له Global Oversight and Access.
- [x] استقلال بيانات كل شركة وموظفيها وأدوارها.
- [x] Super Admin ومدير الشركة المصرح له يديران الموظفين.
- [x] التفويض لا يتجاوز ما يملكه الفاعل وما فُوض له.
- [x] منع Company-to-Company data access.
- [x] الحفاظ على حسابات الأفراد وعلاقات الملكية والحجوزات وFlutter.
- [x] اعتماد إعلانات الشركات مركزيًا بواسطة RENTO.

### قرارات معمارية مستهدفة
- [x] Single Database Multi-Tenancy.
- [x] company_id كمحدد Scope لموارد الشركة.
- [x] Spatie Laravel Permission Teams.
- [x] فصل Platform Membership عن Company Membership وعن UserRole.
- [x] Platform permissions تبدأ بـ platform. وCompany permissions تبدأ بـ company.

### توصيات تحتاج اعتمادًا
- [ ] Primary Owner واحد نشط لكل شركة.
- [ ] Invitation-first مع Password Setup آمن.
- [ ] Membership-scoped business sessions.
- [ ] Super Admin فقط ينقل Primary Owner.
- [ ] لا تغيير لـ properties.user_id ولا فرض XOR في مرحلة التوافق الحالية.
- [ ] bookings.company_id Snapshot قبل دعم نقل الملكية.
- [ ] MFA إلزامي لـ Super Admin قبل Production.

### موافقة التنفيذ
- [ ] اعتماد Permission Catalog.
- [ ] اعتماد Platform Matrix وCompany Matrix.
- [ ] اعتماد Delegation Rules وحماية Primary Owner.
- [ ] اعتماد Settings Layers.
- [ ] حسم Open Decisions ذات التأثير على Schema/Auth/Flutter.
- [ ] السماح ببدء Phase 0/Phase 1 فقط.

**Approval Status: PENDING FOR OPEN PRODUCT DECISIONS.**  
تم تنفيذ النطاق الفني المؤكد والمذكور في Snapshot على `main`؛ ولا يعني ذلك اعتماد التوصيات أو القرارات التجارية/القانونية/الخصوصية المفتوحة في القسم 18. لا يمنح هذا المستند تصريحًا بتشغيل Migrations على Production أو نشر التغييرات أو تفعيل Company Public Listings. أي خاصية تعتمد على قرار مفتوح تظل خارج نطاق التنفيذ حتى اعتماد القرار صراحةً.

---

## 20. Technical References

### Repository references
- [User Model](https://github.com/mazensabry2712/Rento/blob/main/app/Models/User.php)
- [UserRole Enum](https://github.com/mazensabry2712/Rento/blob/main/app/Enums/UserRole.php)
- [Property Model](https://github.com/mazensabry2712/Rento/blob/main/app/Models/Property.php)
- [Booking Model](https://github.com/mazensabry2712/Rento/blob/main/app/Models/Booking.php)
- [AuthController](https://github.com/mazensabry2712/Rento/blob/main/app/Http/Controllers/Api/V1/AuthController.php)
- [OwnerPropertyController](https://github.com/mazensabry2712/Rento/blob/main/app/Http/Controllers/Api/V1/OwnerPropertyController.php)
- [OwnerBookingController](https://github.com/mazensabry2712/Rento/blob/main/app/Http/Controllers/Api/V1/OwnerBookingController.php)
- [PropertyResource](https://github.com/mazensabry2712/Rento/blob/main/app/Http/Resources/Api/V1/PropertyResource.php)
- [API Routes](https://github.com/mazensabry2712/Rento/blob/main/routes/api.php)

### Official technical references
- [Spatie Teams Permissions v8](https://spatie.be/docs/laravel-permission/v8/basic-usage/teams-permissions)
- [Spatie Package Prerequisites](https://github.com/spatie/laravel-permission/blob/main/docs/prerequisites.md)
- [Spatie Extending Models](https://spatie.be/docs/laravel-permission/v8/advanced-usage/extending)
- [Laravel Authorization](https://laravel.com/docs/13.x/authorization)

---

**Document Control:** DOC/31 v2.7 — Implementation, UI Gap & Verification Snapshot — Production Release Not Approved.  
**يُرجع إلى القسم 17 لتمييز الموجود في الكود عن المتحقق منه، وإلى القسم 18 للقرارات المفتوحة. نجاح SQLite المحلي لا يغني عن MySQL وStaging وFlutter Contract وBackup/Rollback، ولا يجيز النشر إلى Production.**

 

## 21. Company room inventory authorization

Company-managed room inventory is part of `company.properties`, not the individual Owner API.

| Action | Route family | Required permission | Guard / audit behavior |
|---|---|---|---|
| List rooms | `GET /company/workspaces/{company}/properties/{property}/rooms` | `company.properties.view` | Company workspace middleware; property must belong to company |
| Create room | `POST /company/workspaces/{company}/properties/{property}/rooms` | `company.properties.update` | Re-lock active workspace and property; audit `company.property_room_created` |
| Update room | `PATCH /company/workspaces/{company}/properties/{property}/rooms/{room}` | `company.properties.update` | Re-lock workspace/property/room; audit `company.property_room_updated` |
| Delete room | `DELETE /company/workspaces/{company}/properties/{property}/rooms/{room}` | `company.properties.update` | Cannot delete room with booking history or final room; audit `company.property_room_deleted` |
| Upload room photos | `POST /company/workspaces/{company}/properties/{property}/photos` | `company.properties.update` | Validate selected room belongs to exact company property; audit photo IDs and room ID |

All mutations call `CompanyWorkspaceMutationGuard::lockActiveWorkspace` inside the same transaction as the property/room mutation. The company is locked before property and room records, preserving the established workspace lock order. The room/photo API does not grant access through `/owner/properties`; company listings remain isolated from individual-owner endpoints.

Property-level rent/capacity/room-count values are treated as derived when room inventory exists. Staff must update the room record instead of changing those values directly. No additional permission key is introduced; the existing property view/update permissions remain the source of authorization.

**Verification:** code paths added to `main`; not yet covered by current-batch automated tests or staging checks.

 

Company room lifecycle rules: adding rooms to an existing room-based property remains allowed after bookings exist; only a legacy property with old booking records and no room inventory is prevented from transitioning. A room with booking history or linked photos cannot be deleted, and a company room-based property must keep at least one room. Inactive-room photos remain accessible only through authorized management flows and are excluded from public media.


## 22. Company Workspace UI implementation — 2026-11-20

**Reviewed source baseline:** 9c0c9b77a58387089c41d6f4fc41705921f837b9 on main.

The Company Workspace now has the following web modules in resources/js/company.ts and resources/js/company/operations.ts:
- Home dashboard with property, pending/approved booking, confirmed/active rental and pending viewing summaries, recent property/viewing items and quick navigation.
- Staff list/create, delegated permission management and membership status controls.
- Company properties list/create/edit, photo upload, availability, archive and submission.
- Room and physical-bed management: create/edit/delete room, per-bed/per-room pricing, whole-room discount, bed availability and room facilities.
- Booking inbox and approve/reject actions, plus creation of a Rental proposal from an approved Booking.
- Viewing slots and appointments: create/close slot, approve/reject/cancel/complete appointment and approve/reject reschedules.
- Rental lifecycle: list rentals, cancel an unconfirmed proposal, check-in/check-out handover submission, opposite-party confirmation/dispute, original-submitter revision, private evidence upload and protected download.
- Company settings and activity/audit feed.

The current member ID is included in the active Workspace context. Handover resources include submitter role so the client can avoid showing same-side confirmation/dispute actions. Revision is shown only to the original submitting member.

### Company room inventory correction

GET /api/v1/company/workspaces/{company}/properties/{property}/rooms now uses the controller roomQuery() and eager-loads photos, physical beds, approved booking count and reserved booking count. A Feature regression test was added to tests/Feature/CompanyPropertyManagementTest.php for three available beds and a 10% whole-room discount. The test source exists but has not been executed successfully.

### Remaining Company Workspace scope

1. Financial operations UI backed by company-scoped statement, immutable ledger, collection, refunds, owner settlements and reconciliation APIs. These complete endpoints are not available yet; the UI must not display estimated figures as actual financial balances.
2. Direct company/customer conversations or messaging. Conversation authorization, message APIs and realtime hosting are not implemented.
3. Generic custom Platform Role Builder, invitation/forced-password lifecycle, mandatory MFA, Primary Owner transfer and property ownership-transfer workflow remain separate release gaps.
4. The legacy Admin Dashboard remains the separate /admin application; it was not replaced by the Company Workspace.

---

## 23. Individual Owner web dashboard implementation — 2026-11-20

An individual Owner/Broker web portal is now wired under /owner using resources/views/owner/app.blade.php, resources/js/owner.ts and resources/css/owner.css. The owner TypeScript entry is included in vite.config.js.

The portal authenticates through existing POST /api/v1/auth/login and GET /api/v1/auth/me endpoints, stores the Bearer token in sessionStorage, and restricts the web experience to approved Owner/Broker accounts. Existing Flutter API contracts have not been changed.

Implemented screens and actions:
- Owner home dashboard: summary metrics, occupancy percentage, property status counts, pending booking requests and active rentals.
- Property list and filters; create property; edit core title/district/notes; hide/restore; submit for moderation; upload/delete property photos.
- Room/bed inventory management with per-bed/per-room prices, whole-room discount, room features and availability.
- Booking inbox and approve/reject actions, plus Rental proposal creation.
- Viewing slot creation/closure and appointment approve/reject/cancel/complete/reschedule decisions.
- Rental list, pending proposal cancellation, check-in/check-out handover submission, correct opposite-party confirmation/dispute visibility, disputed handover revision by original submitter, private photo upload and protected evidence download.

Full property editing for every field, reorder/cover-photo controls, room-specific photo assignment, finance ledger/refund/settlement and direct messaging are not yet implemented in this portal.

### Verification and release status

The Owner web shell route test was added at tests/Feature/OwnerDashboardWebTest.php. GitHub Actions run 44687045322 for current main reported failed jobs with steps=null and no step/runner evidence. This is not a successful or failed source test result. No successful current-head Vite build, Pest suite, Pint, MySQL verification, browser E2E, Staging rehearsal or Production deployment is established. The new room-seat migration is still not confirmed applied to Production.
