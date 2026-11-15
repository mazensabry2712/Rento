# RENTO — Company Workspaces, Multi-Tenancy & Permission Control Matrix

**Document:** 31 — Company Workspace Control Matrix  
**Version:** 1.1 — Design specification + implementation checkpoint  
**Prepared:** 2026-11-16  
**Repository:** mazensabry2712/Rento  
**Main implementation baseline:** e7cec8c57c68861c624bfee949fdf6d98bc93fc7 (PR #26 squash-merged)  
**Status:** Initial backend and responsive dashboard foundation merged to main; full Company Workspace product remains partial and not deployed.

> هذا المستند هو المواصفة ومعيار القبول. تم دمج شريحة Backend والواجهة المتجاوبة إلى main عبر PR #26؛ راجع قسم Implementation Checkpoint أسفل المستند. نجاح CI لا يعني أن التغييرات وصلت إلى main أو Staging أو Production.

## 1. الهدف والنطاق

RENTO هتدعم شركات العقارات بجانب الملاك الأفراد. كل شركة يكون لها Workspace مستقل تدير منه العقارات والحجوزات والموظفين والأدوار والإعدادات المسموح بها. السوبر أدمن يحتفظ بالتحكم المركزي الكامل ويقدر ينشئ ويفتح ويدير ويوقف ويعيد تفعيل ويراجع أي شركة أو Workspace.

المواصفة تغطي:
1. Permission Matrix للمنصة والشركات والأدوار الافتراضية والمخصصة.
2. تحديد نطاق كل Permission: Global أو Company.
3. تفويض الصلاحيات وحدود منع التصعيد.
4. إعدادات المنصة والـ Workspace والـ Overrides.
5. الحسابات والعضويات والدعوات والإيقاف وإبطال الوصول.
6. ملكية العقارات والحجوزات وعزل البيانات وتوافق Flutter.
7. Audit Logs والعمليات الحساسة.
8. اختبارات الأمن والقبول.
9. مراحل التنفيذ والـ Migration/rollback والتوافق الخلفي.

**المتبقي خارج الشريحة الحالية:** إدارة موظفي الشركات من الواجهة المركزية للسوبر أدمن، دورة الدعوات، ملكية العقارات والحجوزات للشركات، ربط Flutter، والإطلاق التجريبي. لم يتم تشغيل أي Migration على Staging/Production أو إطلاق لوحة الشركة.

## 2. حالة المتطلبات والقرارات

### 2.1 قرارات أكدها مالك المنتج

| ID | القرار المؤكد |
|---|---|
| CW-REQ-01 | يوجد Super Admin مركزي يملك صلاحية الإشراف والتحكم في كل الشركات والـ Workspaces. |
| CW-REQ-02 | السوبر أدمن يستطيع إنشاء الشركات ومشاهدة وإدارة وتهيئة وتعليق وإعادة تفعيل ومراجعة كل Workspace. |
| CW-REQ-03 | كل شركة مستقلة في بياناتها وموظفيها وأدوارها وعقاراتها وحجوزاتها وإعداداتها المسموح بها. |
| CW-REQ-04 | الشركة تدير موظفيها بنفسها من لوحة ويب خاصة بها. |
| CW-REQ-05 | السوبر أدمن ومدير الشركة المصرح له يستطيعان إنشاء/إدارة الموظفين وتعيين الصلاحيات في حدود ما يُسمح لكل واحد بتفويضه. |
| CW-REQ-06 | لا شركة تستطيع الاطلاع على بيانات شركة أخرى أو تعديلها. |
| CW-REQ-07 | المنصة تحتفظ بإشراف مركزي ووصول إداري لكل الشركات. |
| CW-REQ-08 | الاتجاه المعماري المطلوب Single Database Multi-Tenancy باستخدام company_id وSpatie Laravel Permission Teams. |
| CW-REQ-09 | يجب الحفاظ على حسابات Student/Tenant/Owner/Broker الحالية وعلاقات الملكية والحجوزات وعقد API وسلوك Flutter الحالي. |
| CW-REQ-10 | اعتماد العقارات يظل من اختصاص RENTO؛ الشركة ترسل العقار للمراجعة ولا تعتمد إعلانها بنفسها. |

### 2.2 توصيات معمارية في هذه المواصفة — ليست قرارات تجارية نهائية

- المالك الأساسي للشركة يكون واحدًا افتراضيًا، ويمكن إضافة Company Managers مفوضين.
- استخدام سجل عضوية مستقل لكل شركة بدل اعتبار الموظف مالكًا فرديًا للعقار.
- استخدام صلاحيات ثابتة في Permission Catalog ثم تجميعها في Roles قابلة للتخصيص.
- يكون الوصول المركزي للسوبر أدمن كاملًا، وتُسجل كل عملية دخول/تعديل على Workspace.
- إيقاف الشركة أو الموظف لا يحذف السجلات أو الحجوزات التاريخية.
- لا يتم السماح للشركة بتجاوز إعداد أمني أو تجاري مركزي مقفول.

### 2.3 قرارات ما زالت مفتوحة

القائمة التفصيلية في القسم 19 تظل بوابة اعتماد قبل أي تغيير لملكية العقارات والحجوزات أو النقل أو الإطلاق. تم اعتماد اتجاه Single Database + Spatie Teams ومتطلبات إدارة الموظفين والتفويض، بينما يظل تصميم ملكية العقار والحجز وبعض سياسات الجلسات/الخطط بحاجة لحسم.

## 3. المصطلحات ونطاق الوصول

| المصطلح | المعنى |
|---|---|
| Platform | منصة RENTO بالكامل |
| Super Admin | صاحب التحكم المركزي الكامل |
| Platform Staff | موظف إدارة المنصة بصلاحيات محدودة |
| Company | شركة عقارية مسجلة في RENTO |
| Workspace | مساحة العمل الخاصة بالشركة |
| Company Membership | عضوية مستخدم داخل شركة محددة |
| Platform Membership | أهلية مستخدم للعمل في إدارة المنصة |
| Role | مجموعة صلاحيات |
| Permission | إذن لتنفيذ عملية محددة |
| Delegation Ceiling | الحد الأقصى للصلاحيات التي يسمح للمدير بتفويضها |
| Active Team | الشركة النشطة في سياق Spatie عند تنفيذ طلب داخل Workspace |
| Global Scope | صلاحية تخص المنصة كلها |
| Company Scope | صلاحية تخص شركة واحدة فقط |

**قاعدة:** وجود Permission لا يثبت ملكية السجل. لازم يجتمع الإذن الوظيفي مع نطاق المورد الصحيح وعضوية نشطة وحالة حساب/شركة تسمح بالوصول.

## 4. المعمارية المستهدفة

### 4.1 الشكل العام

    RENTO Platform
    └── Super Admin Control
        ├── Platform Staff / Global Roles
        ├── Company A Workspace
        │   ├── Company Owner / Managers
        │   ├── Company Staff & Custom Roles
        │   ├── Company Properties / Bookings / Settings / Audit
        ├── Company B Workspace
        │   └── Same structure, isolated data and permissions
        └── Existing Individual Accounts
            ├── Student
            ├── Tenant
            ├── Owner
            └── Broker

    Flutter App
    └── Existing consumer flows + approved company listing presentation

### 4.2 قرار تخزين البيانات

**الاتجاه المعتمد تصميميًا:** قاعدة بيانات واحدة مع company_id على موارد الشركة، وليس قاعدة بيانات منفصلة لكل شركة.

المبررات:
- الحفاظ على Laravel API الحالي وقاعدة MySQL القائمة.
- مشاركة كتالوج الصلاحيات والمحتوى العام دون تكرار.
- سهولة التقارير المركزية والإشراف.
- تجنب تشغيل نسخة تطبيق وقاعدة مستقلة لكل شركة.

### 4.3 حدود العزل

- كل استعلام إداري للشركة يبدأ من Company Context موثّق على السيرفر.
- لا يتم قبول company_id من Body/Query كدليل صلاحية.
- يتم اشتقاق الشركة من العضوية النشطة أو من مورد موثوق مرتبط بالعقار.
- كل Policy تتحقق من الشركة والعضوية والـ Permission وحالة السجل.
- عمليات Queue/Jobs تحمل company_id صراحة وتعيد ضبط Team Context بعد التنفيذ.
- عند تبديل الشركة النشطة يتم تحديث Spatie Team Context ومسح علاقات roles وpermissions المحملة قبل إعادة التحقق.

## 5. نموذج الهوية والعضويات

### 5.1 الحفاظ على حساب User الحالي

في الكود الذي تمت مراجعته:
- User يستخدم Enum UserRole في العمود المفرد users.role.
- القيم الحالية: student, tenant, owner, broker, admin.
- الحسابات العامة تُنشأ بحالة pending، والدخول العام يتطلب approved.
- User يستخدم Sanctum وWeb authentication.

**تصحيح تقني:** خاصية users.role المفردة لا تتعارض بذاتها مع علاقة Spatie المسماة roles()؛ الاسمان مختلفان. لا يوجد مبرر لحذف أو إعادة تسمية users.role لمجرد إضافة Spatie. الاختبار المطلوب هو توافق Trait/Guard/Teams مع Enum الحالي واختبارات Auth، وليس إعادة تصميم أدوار Flutter.

### 5.2 فصل مفاهيم الدور

| المفهوم | الغرض | هل يحل محل users.role؟ |
|---|---|---|
| UserRole | تصنيف الحساب في تطبيق Flutter الحالي | لا |
| Platform Role | صلاحيات إدارة منصة RENTO | لا |
| Company Role | صلاحيات المستخدم داخل شركة بعينها | لا |
| Company Membership | إثبات عضوية المستخدم وحالتها في شركة | لا |

نفس الشخص ممكن يظل Owner في Flutter، وعضوًا في Company A، ومديرًا مفوضًا في Company B. سياق كل شركة منفصل.

### 5.3 الجداول المقترحة

| الجدول | المسؤولية | الملاحظات |
|---|---|---|
| companies | بيانات الشركة وحالتها ومالكها الأساسي | لا حذف فعلي في التشغيل المعتاد |
| company_memberships | عضوية User داخل Company | Unique(company_id, user_id) |
| company_invitations | دعوات الموظفين | تخزين Token Hash ومدة صلاحية |
| platform_memberships | أهلية دخول منصة الإدارة | لا تمنح تلقائيًا لكل UserRole::Admin |
| company_settings | قيم Workspace المخصصة | لا تتجاوز الإعدادات المقفولة |
| platform_settings | القيم الافتراضية/المقفولة | مصدر مركزي |
| company_activity_logs | أحداث الشركة | Append-only للتطبيق |
| platform_activity_logs | أحداث المنصة | يشمل عمليات دخول Workspace |
| company_membership_delegations | سقف تفويض Permission لكل عضوية | توصية؛ يمكن تمثيله بجدول مكافئ |
| company_access_sessions | ربط الجلسة/التوكن بعضوية وشركة | يتحدد شكله بعد اختبار Auth الحالي |

### 5.4 حقول عضوية الشركة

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

يجب منع تكرار العضوية بنفس الشركة، مع السماح للمستخدم بعضويات في شركات مختلفة.

### 5.5 حساب شركة فقط مقابل حساب موجود

**التوصية:** دعم الحالتين:
1. دعوة User موجود بالفعل: ربطه بعضوية جديدة بعد إثبات ملكية البريد وقبول الدعوة، مع بقاء دوره الفردي.
2. موظف جديد Business-only: إنشاء حساب بعد قبول دعوة الشركة وتعيين كلمة مرور آمنة.

لا يُفرض على حساب موجود أن يتحول من Owner/Tenant/Student إلى دور شركة. أما حساب Business-only فيحتاج علامة وصول منفصلة تمنع دخوله إلى Flutter، وقد يتطلب قيمة حساب داخلية إضافية لا تقبلها التسجيلات العامة. يجب عدم تسريب نوع حساب جديد إلى Flutter قبل اختبار توافقه.

### 5.6 دورة الدعوة وكلمة المرور

- Super Admin أو Company Manager المصرح له ينشئ دعوة.
- البريد يُطبّع إلى lowercase وتُمنع الدعوات المتكررة النشطة لنفس الشركة والبريد.
- الدعوة مرتبطة بشركة واحدة ودور/صلاحيات محددة ومصدر إنشاء.
- Token عشوائي عالي القوة؛ يخزن Hash فقط.
- الدعوة لها مدة صلاحية واستخدام مرة واحدة.
- لو البريد مرتبط بحساب موجود، لا تُربط العضوية إلا بعد إثبات ملكية البريد أو مصادقة الحساب.
- لو الحساب جديد، يُطلب تعيين كلمة المرور من رابط آمن.
- لا تُرسل كلمة مرور دائمة أو صريحة بالبريد.
- قبول الدعوة يسجل وقت القبول والمستخدم الذي قبلها ومصدرها.

### 5.7 الإيقاف وإبطال الوصول

- إيقاف Company Membership يمنع الوصول للشركة فورًا عند كل Request.
- إزالة العضوية لا تحذف User ولا عضوياته في شركات أخرى.
- إيقاف Company يمنع الدخول التشغيلي لكل أعضائها ويمنع إنشاء/نشر عمليات جديدة وفق السياسة المعتمدة.
- أي Business Session/Token لازم يكون مربوطًا بعضوية/شركة أو يُعاد التحقق من العضوية وحالة الشركة في كل طلب.
- الإبطال يشمل Sanctum Tokens الخاصة بسياق الشركة والجلسات المرتبطة بها وفق آلية تنفيذ موثقة.
- إيقاف مستخدم على مستوى المنصة يتبع سياسة الحساب العامة ويؤثر على كل السياقات.
- لا يُلغى تاريخ العمليات السابقة عند سحب العضوية.

## 6. أدوار المنصة Platform Roles

كل أدوار هذا القسم Global، ولا تعني تلقائيًا عضوية داخل أي شركة.

| الدور | النطاق | صلاحياته الأساسية | افتراضيًا |
|---|---|---|---|
| Super Admin | Global | كل إدارة المنصة وكل Workspaces | Full access |
| Platform Operations Manager | Global | إدارة عمليات الشركات ضمن المنح | Limited manage |
| Support Agent | Global | متابعة حالات دعم محددة | Least privilege |
| Property Moderator | Global | مراجعة/اعتماد/رفض العقارات | Moderation only |
| Finance Manager | Global | تقارير وعمليات مالية مركزية وفق تفويض | Finance only |
| Platform Auditor | Global | قراءة السجلات والتقارير المسموح بها | Read only |
| Custom Platform Role | Global | Role مخصص ينشئه Super Admin | Explicit permissions |

### 6.1 Platform Matrix

الرموز: ALL = كامل في النطاق، VIEW = قراءة، LIMITED = صلاحيات مسموحة صراحة، — = لا وصول افتراضي.

| الدور | Dashboard | Companies / Workspaces | Staff & Memberships | Platform Roles | Properties | Bookings | Finance | Global Settings | Audit |
|---|---|---|---|---|---|---|---|---|---|
| Super Admin | ALL | ALL | ALL | ALL | ALL | ALL | ALL | ALL | ALL |
| Operations Manager | VIEW | LIMITED | LIMITED | — | VIEW | VIEW | — | LIMITED | VIEW |
| Support Agent | VIEW | VIEW | — | — | VIEW | LIMITED | — | — | LIMITED |
| Property Moderator | VIEW | VIEW | — | — | REVIEW/MANAGE | VIEW | — | — | VIEW |
| Finance Manager | VIEW | VIEW | — | — | VIEW | VIEW | MANAGE | LIMITED | VIEW |
| Platform Auditor | VIEW | VIEW | VIEW | VIEW | VIEW | VIEW | VIEW | VIEW | VIEW |
| Custom Platform Role | explicit | explicit | explicit | explicit | explicit | explicit | explicit | explicit | explicit |

قواعد إضافية:
- لا يُحوّل أي حساب Admin حالي تلقائيًا إلى Super Admin.
- يُراجع كل Admin حالي ويُسند له Platform Membership وRole معتمد.
- Platform Auditor لا يملك Write permission.
- Support لا يحصل تلقائيًا على رقم قومي أو مستندات خاصة أو بيانات مالية.
- Super Admin له صلاحية دخول أي Workspace، وكل دخول/تغيير يسجل في Platform Audit.
- Super Admin وحده يدير Super Admins أو يغير أدوار المنصة الحساسة.

## 7. أدوار الشركات Company Roles

كل Role في هذا القسم Scope = شركة واحدة، وteam_id الخاص به يساوي company_id.

| الدور | النطاق | الصلاحية الافتراضية |
|---|---|---|
| Company Primary Owner | شركته فقط | كل صلاحيات الشركة غير المركزية |
| Company Manager | شركته فقط | صلاحيات تشغيل وإدارة الموظفين التي فُوضت له |
| Property Manager | شركته فقط | العقارات والصور والسعر والتأمين والتوفر |
| Booking Manager | شركته فقط | الحجوزات والردود وبيانات الاتصال إذا مُنحت |
| Finance Viewer | شركته فقط | قراءة التقارير المالية المصرح بها |
| Custom Company Role | شركته فقط | مجموعة صريحة من Company Permissions |

### 7.1 Company Role Matrix

| العملية | Primary Owner | Company Manager | Property Manager | Booking Manager | Finance Viewer | Custom Role |
|---|---|---|---|---|---|---|
| Dashboard | ALL | VIEW/assigned | VIEW/assigned | VIEW/assigned | VIEW | explicit |
| Workspace Settings | ALL company-safe | assigned | — | — | — | explicit |
| View Staff | ALL | assigned | — | — | — | explicit |
| Create/Manage Staff | ALL | delegated only | — | — | — | explicit |
| Create/Assign Roles | ALL | delegated only | — | — | — | explicit |
| Delegate Permissions | company ceiling | explicit ceiling only | — | — | — | never beyond own ceiling |
| View Properties | ALL | assigned | assigned | — | assigned read-only | explicit |
| Create/Edit Properties | ALL | assigned | assigned | — | — | explicit |
| Photos | ALL | assigned | assigned | — | — | explicit |
| Pricing/Deposit | ALL | assigned | assigned | — | — | explicit |
| Availability/Submit | ALL | assigned | assigned | — | — | explicit |
| Approve Public Listing | — | — | — | — | — | — |
| View Bookings | ALL | assigned | — | assigned | — | explicit |
| Respond to Bookings | ALL | assigned | — | assigned | — | explicit |
| View Tenant Contact | ALL | assigned separately | — | assigned separately | — | explicit |
| Reports | ALL | assigned | assigned | assigned | VIEW | explicit |
| Finance View | ALL | assigned separately | — | — | VIEW | explicit |
| Company Audit | ALL | assigned | — | — | VIEW | explicit |
| Platform-wide Controls | — | — | — | — | — | — |

**الملكية الأساسية:** Primary Owner كيان محمي وليس مجرد Role يمكن لمدير عادي منحه لنفسه أو إزالته. تعدد المديرين ممكن، لكن صلاحية نقل الملكية تحتاج إجراء منفصل ومراجعة مركزية.

## 8. Permission Catalog — أسماء ثابتة ونطاق كل صلاحية

أي Permission غير مذكورة هنا لا تُنشأ من واجهة المستخدم. إضافة Permission جديدة تحتاج تغييرًا برمجيًا ومراجعة أمنية وتحديث التوثيق.

### 8.1 Platform Permissions — Global

| Permission Key | Scope | المعنى |
|---|---|---|
| platform.dashboard.view | Global | مشاهدة Dashboard المنصة |
| platform.companies.view | Global | مشاهدة كل الشركات |
| platform.companies.create | Global | إنشاء شركة |
| platform.companies.update | Global | تعديل بيانات شركة |
| platform.companies.suspend | Global | تعليق شركة |
| platform.companies.activate | Global | إعادة تفعيل شركة |
| platform.workspaces.view | Global | فتح/مشاهدة أي Workspace |
| platform.workspaces.manage | Global | إدارة Workspace |
| platform.workspaces.override_settings | Global | فرض إعداد مركزي |
| platform.memberships.view | Global | مشاهدة عضويات الشركات |
| platform.memberships.manage | Global | إنشاء/إيقاف/إزالة عضوية |
| platform.users.view | Global | مشاهدة حسابات المستخدمين |
| platform.users.moderate | Global | مراجعة/حظر الحسابات |
| platform.roles.manage | Global | إدارة أدوار المنصة |
| platform.permissions.delegate | Global | تفويض صلاحيات المنصة |
| platform.properties.view | Global | مشاهدة العقارات على مستوى المنصة |
| platform.properties.review | Global | مراجعة الإعلانات |
| platform.properties.approve | Global | اعتماد الإعلانات |
| platform.properties.reject | Global | رفض الإعلانات |
| platform.properties.cancel | Global | إلغاء/سحب اعتماد |
| platform.properties.transfer | Global | نقل ملكية مورد بإجراء محكوم |
| platform.bookings.view | Global | مشاهدة الحجوزات |
| platform.bookings.support_view | Global | مشاهدة حجز لغرض الدعم |
| platform.finance.view | Global | مشاهدة مالية المنصة |
| platform.finance.manage | Global | إدارة عمليات مالية مركزية |
| platform.commissions.manage | Global | إعداد العمولات المركزية |
| platform.reports.view | Global | التقارير المركزية |
| platform.reports.export | Global | تصدير التقارير |
| platform.audit.view | Global | مشاهدة Platform Audit |
| platform.audit.export | Global | تصدير Platform Audit |
| platform.settings.manage | Global | إعدادات RENTO العامة |
| platform.content.manage | Global | إدارة المحتوى العام |
| platform.amenities.manage | Global | إدارة المرافق العامة |
| platform.firebase.manage | Global | إعداد Firebase |
| platform.firebase.broadcast | Global | إرسال إشعارات عامة |

### 8.2 Company Permissions — Company Scoped

| Permission Key | Scope | المعنى |
|---|---|---|
| company.dashboard.view | Company | Dashboard الشركة |
| company.workspace.view | Company | مشاهدة إعدادات Workspace |
| company.settings.update | Company | تعديل الإعدادات القابلة للتخصيص |
| company.properties.view | Company | مشاهدة عقارات الشركة |
| company.properties.create | Company | إضافة عقار |
| company.properties.update | Company | تعديل عقار |
| company.properties.archive | Company | أرشفة عقار الشركة |
| company.properties.submit | Company | إرسال العقار للمراجعة |
| company.properties.photos.manage | Company | إدارة صور العقار |
| company.properties.pricing.manage | Company | إدارة السعر |
| company.properties.deposit.manage | Company | إدارة مبلغ وشروط التأمين |
| company.properties.availability.update | Company | تحديث التوفر |
| company.bookings.view | Company | مشاهدة حجوزات عقارات الشركة |
| company.bookings.respond | Company | الرد على طلب الحجز ضمن السياسة |
| company.bookings.view_tenant_contact | Company | مشاهدة بيانات اتصال المستأجر |
| company.staff.view | Company | مشاهدة الموظفين |
| company.staff.invite | Company | إرسال دعوة |
| company.staff.create | Company | إنشاء/إكمال حساب موظف |
| company.staff.update | Company | تعديل بيانات العضوية |
| company.staff.suspend | Company | تعليق موظف |
| company.staff.remove | Company | سحب عضوية |
| company.roles.view | Company | مشاهدة الأدوار |
| company.roles.create | Company | إنشاء Role مخصص |
| company.roles.update | Company | تعديل Role |
| company.roles.assign | Company | تعيين Role لموظف |
| company.permissions.delegate | Company | تفويض صلاحيات ضمن السقف |
| company.reports.view | Company | مشاهدة تقارير الشركة |
| company.reports.export | Company | تصدير تقارير الشركة |
| company.finance.view | Company | قراءة البيانات المالية المسموح بها |
| company.activity.view | Company | مشاهدة سجل الشركة |
| company.activity.export | Company | تصدير سجل الشركة |

### 8.3 صلاحيات حساسة مستقلة

الصلاحيات الآتية لا تُضم تلقائيًا إلى Role عام:
- رؤية رقم هاتف المستأجر.
- رؤية المستندات الشخصية أو الهوية.
- تصدير بيانات العملاء.
- مشاهدة أرقام/قيود مالية تفصيلية.
- تعديل الأسعار أو التأمين.
- حذف/أرشفة إعلان عليه Booking قائم.
- نقل عقار بين شركتين.
- إدارة أعضاء/أدوار مديرين آخرين.

يُفضل تقسيم صلاحيات القراءة الحساسة عن صلاحيات التعديل أو الاعتماد.

## 9. Delegation Engine — قواعد التفويض

### 9.1 المعادلة

Delegable(actor, company) = EffectivePermissions(actor, company) ∩ DelegationCeiling(actor, company) ∩ CompanyAllowedPermissions(company)

يعني كل Permission لازم:
1. يكون فعّالًا عند المدير في الشركة الحالية.
2. يكون داخل سقف التفويض الممنوح له.
3. يكون من Permissions المسموح بها للشركة.
4. يكون Company-scoped، وليس Platform-scoped.
5. لا يكون محميًا لمالك الشركة الأساسي أو لدور مركزي.

### 9.2 طريقة تمثيل سقف التفويض

**توصية:** سجل منفصل مثل company_membership_delegations يربط membership_id بـ permission_id مع:
- من منح حق التفويض.
- وقت المنح.
- سبب المنح عند الصلاحيات الحساسة.
- وقت الإلغاء.
- حالة التفويض.

لا يكفي أن يمتلك المدير Permission company.staff.create؛ لازم يكون عنده أيضًا حق تفويض صلاحيات الموظفين أو Role معين داخل السقف.

### 9.3 قواعد لا يمكن تجاوزها

- لا يستطيع المدير منح Permission لا يمتلكه.
- لا يستطيع المدير تفويض Permission خارج Delegation Ceiling.
- لا يستطيع إنشاء Role به صلاحيات أعلى من المتاحة له.
- لا يستطيع تعديل أدواره/تفويضاته لرفع صلاحياته بنفسه.
- لا يستطيع إنشاء أو تعيين platform.*.
- لا يستطيع إنشاء أو تعيين Super Admin.
- لا يستطيع حذف أو تعليق Primary Owner الوحيد.
- لا يستطيع نقل ملكية الشركة أو تغيير Primary Owner.
- لا يستطيع إيقاف مدير أعلى منه أو سحب صلاحياته إلا إذا فُوض بذلك صراحة.
- أي تعديل جماعي يجب أن يتحقق من كل Permission داخل Transaction قبل الحفظ.

### 9.4 قواعد Company Owner

- يمتلك كل Company Permissions التشغيلية افتراضيًا.
- لا يمتلك Platform Permissions.
- لا يستطيع اعتماد العقارات للعامة.
- لا يغير قواعد المنصة المقفولة.
- نقل الملكية أو حذف الحساب الأساسي يحتاج إجراءً مركزيًا موثقًا.
- لا يمكن أن تصبح الشركة بلا Primary Owner نشط.

### 9.5 قواعد Super Admin

- يستطيع إنشاء وتعديل أدوار المنصة والشركات.
- يستطيع تعيين صلاحيات داخل أي شركة.
- يستطيع تغيير Delegation Ceiling.
- يستطيع الوصول الكامل لكل Workspace.
- كل دخول إداري أو تعديل مركزي يُسجل مع السبب عند العمليات الحساسة.

## 10. Workspace Settings & Overrides

### 10.1 طبقات الإعدادات

| الطبقة | معناها | من يغيرها؟ |
|---|---|---|
| Global Locked | قيمة أو سياسة لا تقبل Override | Super Admin فقط |
| Global Default | قيمة افتراضية قابلة للتخصيص للشركة | Super Admin |
| Company Override | قيمة خاصة بشركة محددة | Company Manager إذا فُوض |
| Read-only Inherited | قيمة موروثة تعرض للشركة | الشركة تشاهد فقط |

### 10.2 إعدادات Global Locked

- سياسة اعتماد العقارات.
- سياسات الأمان والجلسات.
- قواعد الوصول للبيانات الحساسة.
- صلاحيات المنصة.
- إعدادات عمولة RENTO المركزية.
- مفاتيح التكامل السرية.
- قواعد الاحتفاظ بالسجلات.
- حالة إتاحة ميزات أساسية/ممنوعة.
- الحد الأدنى لمراجعة العقارات.
- سياسة إيقاف الشركات والحسابات.

### 10.3 إعدادات Global Default قابلة للـ Override

- ترتيب عناصر Dashboard.
- التنبيهات الداخلية الافتراضية.
- اللغة الافتراضية.
- تنسيقات التقارير.
- إعدادات الواجهة المسموح بها.
- قوالب رسائل الشركة.

### 10.4 إعدادات Company-specific

- اسم الشركة التجاري وشعارها.
- بيانات التواصل العامة.
- فروع الشركة (ميزة مستقبلية).
- تفضيلات الإشعارات الداخلية.
- أعضاء الشركة ومسمياتهم.
- أدوار الشركة المخصصة.
- إعدادات عرض Workspace المسموح بها.

### 10.5 Limits / Plans

التوصية تجهيز مكان لحدود مستقبلية:
- عدد العقارات النشطة.
- عدد الموظفين.
- التخزين والصور.
- عدد الفروع.
- التقارير والتصدير.

**غير معتمد حتى الآن:** أسعار الباقات، حدودها الرقمية، فترة التجربة، الدفع والتجديد والتعليق عند فشل السداد. لا يتم افتراض أي قيمة تجارية.

### 10.6 ترتيب أولوية الإعداد

- إذا كان الإعداد Global Locked: القيمة المركزية هي النهائية.
- إذا كان Global Default: تستخدم قيمة الشركة فقط لو الـ Override مسموح.
- إذا لم توجد قيمة للشركة: تستخدم قيمة Global Default.
- أي محاولة Override لإعداد مقفول تُرفض وتُسجل.

## 11. ملكية العقارات والحجوزات — التوافق مع النظام الحالي

### 11.1 الوضع الحالي الذي تمت مراجعته

في Commit المراجع:
- Migration إنشاء properties تجعل properties.user_id إلزاميًا وForeign Key إلى users مع cascadeOnDelete().
- Model Property لديه owner(): BelongsTo<User>.
- OwnerPropertyController يعتمد على $request->user()->properties().
- OwnerBookingController يحدد حجوزات المالك من خلال property.user_id = current user id.
- Booking يحتوي property_id وtenant_id وstatus وبيانات الطلب؛ لا يوجد company_id حاليًا.
- PropertyResource يبني بيانات owner ويتوقع وجود User عند تحميل العلاقة.
- AuthController@login يقبل حاليًا أي حساب approved بكلمة مرور صحيحة؛ لازم منع حساب Business-only من Flutter صراحة قبل فتح حسابات موظفين جديدة.

### 11.2 التصميم المستهدف للعقار

**التوصية للمراجعة:** دعم مصدر ملكية واحد فقط للعقار:
- فرد: user_id موجود وcompany_id = null.
- شركة: company_id موجود وuser_id = null.
- لا يسمح بوجود الاثنين معًا أو عدم وجود الاثنين.

الحقول المقترحة:
- properties.company_id nullable FK.
- جعل properties.user_id nullable بعد مراجعة كل الاستعلامات والاعتمادات.
- created_by_user_id لتسجيل الشخص الذي أنشأ الإعلان.
- created_by_membership_id لتحديد عضوية الموظف وقت الإنشاء، إذا كان مناسبًا للعلاقات.
- مصدر الإعلان يُشتق من الملكية، ولا يُقبل من العميل.

**قيد منطقي مطلوب:** XOR بين user_id وcompany_id، باستخدام MySQL CHECK مدعوم على إصدار الإنتاج أو ضمان مكافئ عبر Validation + DB strategy بعد الاختبار. يجب اختبار أن العقار لا يكون فرديًا وشركيًا في نفس الوقت.

لا يتم استخدام حساب الموظف كـ Owner وهمي لتجاوز قيد user_id؛ ذلك يخلط ملكية الشركة بحساب منشئ الإعلان.

### 11.3 Flutter/API compatibility

- العقارات الفردية تظل بنفس user_id وعقد owner الحالي.
- إضافة provider أو listing_provider كحقل إضافي يوضح type=individual|company واسم الشركة وشعارها وبيانات التواصل العامة.
- لا يتم افتراض أن Flutter الحالي يقبل owner=null؛ يجب فحص كود Flutter الفعلي أو إجراء Contract Test مع نفس Models/DTOs.
- إذا كان Flutter يتطلب owner.id وowner.full_name، لا نرسل Company Listing للإنتاج حتى نحدد Adapter متوافقًا ونختبره.
- ممنوع إظهار موظف الشركة على أنه مالك العقار الحقيقي.
- بيانات الشركة العامة لا تكشف بيانات الموظفين الشخصية.
- الصور/العناوين الخاصة تظل تحت نفس سياسات الرؤية الحالية.

### 11.4 API للـ Business Properties

- مسارات Business مستقلة عن Owner API.
- الموظف لا يرسل user_id أو company_id كملكية موثوقة.
- السيرفر يحدد الشركة من Membership النشطة.
- العقار يُنشأ بحالة Pending أو حسب دورة المراجعة الحالية.
- الشركة تستطيع الإرسال للمراجعة؛ لا تستطيع اعتماد إعلانها.
- التعديل الذي يستلزم إعادة مراجعة يمر بنفس قواعد moderation الحالية.

### 11.5 الحجوزات

التصميم المقترح:
- إضافة bookings.company_id nullable للتمييز السريع والحفاظ على السجلات الفردية.
- عند إنشاء Booking لعقار شركة، السيرفر ينسخ Company ID من العقار نفسه.
- لا يقبل company_id من Flutter أو Business Dashboard.
- Booking قديم لعقار فردي يبقى company_id = null.
- الشركة لا تشاهد إلا حجوزات العقارات التابعة لها.
- حفظ Company Snapshot يمنع تغيير تاريخ الحجز إذا نُقل العقار مستقبلًا.
- لا تغير الإضافة الحالية قاعدة أن Booking ليس Rental ولا تجعل قبول الحجز تحصيلًا أو عقدًا مكتملًا.
- أي نقل عقار بين شركتين لا يعيد كتابة ملكية الحجوزات التاريخية تلقائيًا.

### 11.6 نقل الملكية

**قرار مفتوح:** هل يسمح بنقل عقار من شركة لشركة أو من فرد لشركة؟
التوصية:
- النقل عملية منفصلة بصلاحية مركزية.
- تتطلب سببًا وتسجيلًا.
- تحفظ ملكية الحجوزات التاريخية.
- تمنع أو تتطلب معالجة خاصة إذا يوجد Booking نشط/نزاع/مستحقات.
- لا تنفذ من تعديل عادي في Form.

## 12. API & Dashboard boundaries

### 12.1 مسارات Business API المقترحة

| المسار | الاستخدام | Permission |
|---|---|---|
| /api/v1/business/auth/login | دخول موظف الشركة | Business access |
| /api/v1/business/me | بيانات المستخدم والعضويات | Active membership |
| /api/v1/business/workspaces | قائمة Workspaces المصرح بها | Membership |
| /api/v1/business/workspaces/{company}/switch | تبديل Workspace | Membership in target |
| /api/v1/business/dashboard | ملخص الشركة | company.dashboard.view |
| /api/v1/business/properties | عقارات الشركة | company.properties.* |
| /api/v1/business/bookings | حجوزات الشركة | company.bookings.* |
| /api/v1/business/staff | موظفو الشركة | company.staff.* |
| /api/v1/business/roles | الأدوار | company.roles.* |
| /api/v1/business/permissions | الصلاحيات القابلة للتعيين | Membership + delegation |
| /api/v1/business/reports | تقارير الشركة | company.reports.* |
| /api/v1/business/settings | إعدادات Workspace | company.settings.* |
| /api/v1/business/activity | سجل الشركة | company.activity.view |

هذه مسارات مقترحة وليست عقد API معتمدًا بعد. يتم توثيق Request/Response الفعلي في DOC/09 وDOC/18 قبل تنفيذها.

### 12.2 Super Admin API المقترحة

| المسار | الاستخدام |
|---|---|
| /api/v1/admin/companies | CRUD إداري للشركات |
| /api/v1/admin/companies/{company} | ملف الشركة |
| /api/v1/admin/companies/{company}/workspace | إعدادات Workspace |
| /api/v1/admin/companies/{company}/staff | موظفو الشركة |
| /api/v1/admin/companies/{company}/roles | أدوار الشركة |
| /api/v1/admin/companies/{company}/activity | سجل نشاط الشركة |
| /api/v1/admin/permissions/catalog | Permission Catalog |
| /api/v1/admin/platform-roles | أدوار المنصة |

### 12.3 Web Dashboard paths

| الصفحة | المسار المقترح |
|---|---|
| Super Admin | /admin |
| Business Login | /business/login |
| Business Dashboard | /business |
| Company Properties | /business/properties |
| Company Bookings | /business/bookings |
| Company Staff | /business/staff |
| Company Roles | /business/roles |
| Company Reports | /business/reports |
| Company Settings | /business/settings |

يظل تصميم Business Dashboard متوافقًا مع قرار المشروع الحالي: Laravel Blade shell + Vite + TypeScript، ما لم يعتمد قرار جديد.

## 13. Spatie configuration & implementation safeguards

### 13.1 Package compatibility

- المشروع يستخدم Laravel 13 وPHP ^8.3.
- spatie/laravel-permission غير موجود في composer.json عند المراجعة.
- وثائق Spatie الحالية تذكر دعم Laravel 12/13 مع PHP 8.3+ وإصدارات Permission 7.x–8.x؛ المقترح استخدام Constraint ^8.0 بعد فحص آخر إصدار مستقر وComposer resolution وقت التنفيذ.
- لا يُسجل أي Package على أنه مثبت قبل ظهوره في composer.json وcomposer.lock ونجاح الاختبارات.

### 13.2 Teams setup

التكوين التصميمي:
- تفعيل teams=true.
- ضبط team_foreign_key=company_id.
- تنفيذ Configuration قبل Migration الأولى للحزمة.
- إنشاء أدوار الشركة مع team_id = company_id.
- إنشاء أدوار المنصة في Global Context، مع قرار واضح لعمل Gate قبل/بعد Team Context.
- وضع Team Middleware قبل SubstituteBindings حتى يكون Authorization/Scoped Binding في الترتيب الصحيح.
- عند تبديل الشركة، يتم setPermissionsTeamId() ثم تنظيف roles وpermissions relations وإعادة التحقق.
- كل Queue Job/Command يحدد Team ID بنفسه ويعيد القيمة الأصلية بعد التنفيذ.
- اختبار Laravel Octane/long-running workers إن استُخدمت لاحقًا، لمنع تسرب سياق شركة بين الطلبات.

### 13.3 Global access strategy

- Platform routes تعمل في Platform Context واضح؛ لا تستخدم Team ID شركة من Session أو Request.
- Company routes لا تعمل إلا بعد التحقق من Company Membership وStatus وCompany Status.
- Super Admin bypass مركزي مبني على Platform Membership موثوق، مع Audit، وليس على قيمة Role يرسلها العميل.
- Platform Staff لا يحصل تلقائيًا على كل صلاحيات الشركات؛ يحتاج صلاحية Global مناسبة أو وصولًا محددًا موثقًا.
- صلاحية Company لا يمكنها منح Platform Role أو Platform Permission.
- guard_name يجب أن يكون موحدًا بين Web وSanctum لنفس User model أو تتم إدارة اختلافه بوضوح. لا تنشئ Roles مكررة بسبب Guard mismatch.

## 14. Authentication & Session design

### 14.1 الحفاظ على Auth الحالي

حاليًا:
- Flutter يستخدم Sanctum Bearer Tokens.
- Admin Web يعتمد Web Session ويتحقق من UserRole::Admin وstatus=approved.
- Admin Dashboard يصدر token خاصًا باسم rento-admin-dashboard.
- Public Login يقبل الحساب approved دون فصل Business-only بعد.

### 14.2 Business Auth المقترح

- Business login منفصل واجهةً ومسارات عن Admin Login وFlutter Login.
- يمكن استخدام User model نفسه حتى يدعم الشخص أكثر من سياق.
- الـ Business authentication يثبت User ثم يثبت Membership/Company Status قبل إصدار جلسة/Token.
- Business access لا يعتمد على users.role=owner لأن الموظف ليس مالك العقار.
- جلسة Business تحمل Company Context موثوقًا أو Membership ID، ولا تعتمد على قيمة من المتصفح.
- المستخدم متعدد الشركات يختار Workspace من قائمة عضوياته فقط.
- تغيير Workspace يحدث بعد Authorization ثم يُحدّث Team Context وينظف Permission relations.

### 14.3 Flutter compatibility gate

- لا تتغير Public Registration values من غير تنسيق.
- لا يُسمح لحساب Business-only بتسجيل الدخول عبر Flutter Public Login.
- حساب Owner/Tenant/Student موجود ينضم للشركة دون تغيير دوره الأصلي.
- حساب Admin الحالي لا يتحول تلقائيًا إلى Super Admin.
- يجب اختبار Login وMe وLogout وToken revocation والحالات pending/blocked قبل وبعد التغيير.

## 15. Audit & sensitive actions

### 15.1 أحداث Platform Audit

- إنشاء/تعديل/تعليق/تفعيل شركة.
- فتح Workspace من Super Admin.
- تغيير إعداد Global أو Company Override مركزيًا.
- إنشاء/تعديل Platform Role.
- تعيين/سحب Platform Permission.
- تعيين/سحب Primary Owner.
- مشاهدة أو تصدير بيانات حساسة لغرض إداري.
- محاولة تجاوز عزل الشركات أو صلاحيات المنصة.
- نقل عقار بين شركات أو تغيير مصدر ملكية.
- عمليات مالية إدارية حساسة.

### 15.2 أحداث Company Audit

- دعوة/إنشاء/تعديل/إيقاف/إزالة موظف.
- قبول أو إلغاء دعوة.
- إنشاء/تعديل Role.
- تعيين/سحب Role.
- إضافة/سحب Permission أو Delegation.
- إضافة/تعديل/أرشفة/إرسال عقار للمراجعة.
- تغيير السعر أو التأمين أو الإتاحة.
- مشاهدة بيانات مستأجر حساسة إذا كانت قابلة للتدقيق.
- قبول/رفض/تحديث Booking.
- تصدير تقارير.
- تغيير إعدادات Workspace.

### 15.3 حقول السجل

- actor_user_id
- actor_membership_id إن وجد
- company_id nullable للأحداث العالمية
- action
- subject_type
- subject_id
- before_values وafter_values على allowlist
- reason للعمليات الحساسة
- ip_address
- user_agent
- request_id
- created_at

لا يتم تسجيل Passwords أو Invitation Tokens أو Sanctum tokens أو مفاتيح Firebase أو محتوى المستندات الخاصة أو بيانات هوية غير لازمة. السجلات Append-only، والصلاحيات للقراءة والتصدير منفصلة.

## 16. Security acceptance tests

كل اختبار لازم يتنفذ على MySQL مماثل للإنتاج، بالإضافة إلى SQLite حيث يكون الاختبار مناسبًا. لا يكفي اختبار أن العنصر اختفى من Sidebar؛ لازم API يرفض العملية.

| ID | السيناريو | النتيجة المتوقعة |
|---|---|---|
| SEC-CW-01 | Company A تطلب Property ID تابعًا لـ B | رفض 404/403 دون كشف بيانات |
| SEC-CW-02 | Company A تغيّر company_id في Body | تجاهل القيمة غير الموثوقة أو رفض Validation |
| SEC-CW-03 | Company A تطلب Booking تابعًا لـ B | رفض |
| SEC-CW-04 | Manager A يطلب Staff/Role من B | رفض |
| SEC-CW-05 | موظف بدون Membership | 403 |
| SEC-CW-06 | Membership suspended/removed | رفض فوري |
| SEC-CW-07 | Company suspended | منع الدخول والكتابة والتقديم |
| SEC-CW-08 | محاولة نشر عقار لشركة موقوفة | رفض |
| SEC-CW-09 | Manager يمنح Permission لا يمتلكها | رفض |
| SEC-CW-10 | Manager يتجاوز Delegation Ceiling | رفض |
| SEC-CW-11 | Manager يمنح platform.* | رفض |
| SEC-CW-12 | Manager يعدل Role/Delegation لنفسه لزيادة صلاحياته | رفض |
| SEC-CW-13 | حذف/تعليق آخر Primary Owner | رفض |
| SEC-CW-14 | نقل ملكية الشركة بدون صلاحية مركزية | رفض |
| SEC-CW-15 | User عضو في A وB ويبدل السياق | كل سياق يرى بيانات وصلاحيات شركته فقط |
| SEC-CW-16 | Permission cache بعد تبديل Team | لا تتسرب صلاحيات الفريق السابق |
| SEC-CW-17 | Queue job لشركة A بعد Job لشركة B | لا يتسرب Team Context |
| SEC-CW-18 | Business-only account يحاول Flutter Login | رفض واضح |
| SEC-CW-19 | Owner قديم يسجل دخول Flutter | يظل يعمل |
| SEC-CW-20 | Student/Tenant قديم يسجل دخول Flutter | يظل يعمل |
| SEC-CW-21 | Owner Property CRUD الحالي | نفس السلوك والـ Response |
| SEC-CW-22 | Owner Booking index/approve/reject الحالي | نفس الملكية والسلوك |
| SEC-CW-23 | Flutter Property Resource لعقار فردي | نفس الحقول والأنواع |
| SEC-CW-24 | Flutter Booking Resource للحجز الفردي | نفس الحقول والأنواع |
| SEC-CW-25 | محاولة Company approval لعقارها | رفض؛ الاعتماد مركزي |
| SEC-CW-26 | دعوة منتهية أو مستخدمة | رفض |
| SEC-CW-27 | دعوة بريد موجود دون إثبات ملكية/تسجيل دخول | لا تنشأ عضوية |
| SEC-CW-28 | Company A تحاول تصدير سجل B | رفض |
| SEC-CW-29 | Super Admin يفتح Workspace | مسموح ومسجل |
| SEC-CW-30 | Platform Auditor يحاول تعديل | رفض |

## 17. Migration & backward-compatibility safeguards

### 17.1 ترتيب المراجعة قبل Migrations

1. فحص Schema الإنتاج الفعلي، وليس Migration files فقط.
2. مراجعة Foreign Keys وIndexes وDelete Rules.
3. جرد كل استعمال لـ properties.user_id وowner() وuser->properties().
4. مراجعة Flutter model/DTO الذي يستهلك owner وبيانات العقار.
5. مراجعة API contract في DOC/09 وحقول DOC/18.
6. مراجعة Admin auth middleware والـ web session/ Sanctum tokens.
7. إعداد Data migration plan وRollback plan.
8. اختبار نسخة Production-like من Backup على Staging.

### 17.2 Migrations تدريجية

- لا حذف أو إعادة تسمية users.role.
- لا تعديل Registration role contract دون توافق Flutter.
- إنشاء جداول الشركات والعضويات والدعوات أولًا.
- إعداد Spatie Teams قبل Migration الحزمة.
- إضافة properties.company_id Nullable أولًا.
- جعل properties.user_id Nullable فقط بعد تعديل العلاقات والاستعلامات والـ Resources واختبارها.
- إضافة قيد أن مصدر الملكية فرد أو شركة، وليس الاثنين.
- إضافة created_by_user_id وMembership reference وفق التصميم النهائي.
- إضافة bookings.company_id Nullable؛ لا يعاد تفسير حجوزات الأفراد القديمة.
- لا Backfill لعقارات شركة إلا من مصدر بيانات موثق.
- لا تُحذف سجلات شركات/موظفين/حجوزات تاريخية.
- لا يتم تحويل حسابات Admin كلها إلى Super Admin آليًا.

### 17.3 Production rules

- Backup كامل للـ DB والملفات قبل التنفيذ.
- Migration rehearsal على MySQL 8.4 أو إصدار Production المطابق.
- قياس مدة Migration وأثر Locks.
- طرح Schema توسعيًا أولًا، ثم Code يدعم القديم والجديد، ثم تفعيل Feature Flag.
- إبقاء مسار Rollback للـ Manifest والكود والـ DB.
- لا migrate:fresh أو db:wipe أو destructive seeding.
- لا تفعيل Business Listing في Flutter قبل Contract Test وإصدار عميل متوافق عند الحاجة.

## 18. Phased implementation plan

| Phase | المخرجات | الحالة الحالية | بوابة الخروج |
|---|---|---|---|
| 0 — Compatibility Audit | مراجعة Repository migrations وAPI/Auth ومسارات Flutter المعروفة | **جزئي:** مراجعة الكود تمت؛ فحص Schema الإنتاج الفعلي ونسخة Flutter الحالية ما زال مطلوبًا | لا نقاط توافق حرجة مجهولة، مع تقرير DB/Flutter/Staging |
| 1 — Permission Core | Spatie 8.x، Teams config، Permission Catalog، Global/Company authorization tests | **منفذ على الفرع:** 8.5.0، Teams، Permission Catalog؛ SQLite/MySQL CI ناجح | مراجعة PR وCI أخضر |
| 2 — Platform Admin Access | Platform memberships، أدوار الإدارة، انتقال آمن من Admin role الحالي | **جزئي:** membership + Super Admin role + grant command؛ لا ترقية تلقائية للحسابات القديمة | تصنيف يدوي للحسابات ومراجعة واجهة إدارة الصلاحيات |
| 3 — Company Foundation | Companies، memberships، owner، invitations، lifecycle، settings | **جزئي:** companies/memberships/suspension/audit وcreate manager موجودة؛ owner/invitations/settings غير مكتملة | استكمال lifecycle وسياسات الملكية والدعوات |
| 4 — Business Dashboard | Login، Workspace switch، dashboard، staff/roles/settings UI | **جزئي:** Login/workspaces/staff/delegation APIs وواجهة Responsive لمدير الشركة منفذة؛ ربط إدارة الموظفين من لوحة السوبر أدمن وإعدادات الشركة UI لا تزال متبقية | استكمال واجهة السوبر أدمن وإعدادات الشركة والربط الكامل |
| 5 — Property Management | Company properties/photos/pricing/deposit/availability/submit | لم يبدأ | لا تغيير يكسر Owner APIs |
| 6 — Booking Integration | Company booking inbox/respond/contact controls/audit | لم يبدأ | الحجوزات الفردية كما هي |
| 7 — Flutter Company Listings | Provider representation، company public profile، compatibility release | لم يبدأ | Flutter Contract/E2E passed |
| 8 — Pilot & Scale | تجربة شركة أولى ثم ثانية، مراقبة وعزل وأداء | لم يبدأ | Go/No-Go موثق |

## 19. Open decisions — approval gate

دي توصيات وأسئلة ما زالت تحتاج اعتماد صريح. لا تُعاملها كأنها قرارات نهائية.

| ID | السؤال | التوصية | تأثيره |
|---|---|---|---|
| CW-OPEN-01 | هل للشركة Primary Owner واحد أم أكثر؟ | واحد أساسي مع Managers مفوضين | Ownership/last-owner protection |
| CW-OPEN-02 | من ينقل ملكية الشركة؟ | Super Admin فقط، مع موافقة/تأكيد موثق | Membership |
| CW-OPEN-03 | هل يجوز نقل Property بين شركة وفرد أو شركتين؟ | مركزي فقط، مع قفل الحجوزات/الالتزامات القائمة | Property/Booking history |
| CW-OPEN-04 | ما السلوك عند Suspended Company ولديها حجوزات قائمة؟ | منع الحجوزات الجديدة مع بقاء إدارة الدعم/المعالجة بواسطة RENTO | Operations/support |
| CW-OPEN-05 | هل نفس البريد يدخل Flutter وBusiness Dashboard؟ | نعم للحسابات الموجودة متعددة السياق؛ Business-only لا يدخل Flutter | Authentication |
| CW-OPEN-06 | هل Business dashboard يستخدم Web Session منفصلًا أم Sanctum token؟ | يعاد استخدام User مع سياق/Token مربوط بالعضوية بعد اختبار Auth | Session/token design |
| CW-OPEN-07 | ما guard_name الرسمي للأدوار؟ | توحيد guard المستخدم مع User model مع اختبار web وsanctum | Spatie |
| CW-OPEN-08 | ما سياسة انتهاء/إبطال Business Sessions؟ | إعادة فحص Membership/Company في كل Request مع revocation فوري | Security |
| CW-OPEN-09 | هل Company Manager يستطيع إنشاء Manager آخر؟ | فقط لو لديه delegation صريحة لهذه الصلاحية | Delegation |
| CW-OPEN-10 | هل Company Owner يمكن إيقافه من السوبر أدمن؟ | نعم عبر عملية نقل ملكية/تعيين بديل أولًا | Ownership |
| CW-OPEN-11 | ما حدود العقارات والموظفين؟ | إعداد مركزي قابل لتخصيص الباقات دون تحديد أرقام حتى اعتمادها | Plans |
| CW-OPEN-12 | هل يوجد اشتراك مدفوع للشركات؟ | خارج هذه المرحلة حتى اعتماد السعر والتحصيل والشروط | Billing |
| CW-OPEN-13 | هل للموظف أكثر من Company Workspace في نفس الجلسة؟ | Workspace واحد نشط لكل Request/Session مع Switch صريح | Team context |
| CW-OPEN-14 | ما مستوى بيانات Tenant التي يراها Booking Manager؟ | اسم وبيانات لازمة فقط؛ الهاتف Permission منفصل | Privacy |
| CW-OPEN-15 | ما مدة الاحتفاظ بسجلات الشركة بعد الإغلاق؟ | تعتمد بعد مراجعة قانونية/خصوصية | Retention |
| CW-OPEN-16 | من يملك التعامل مع الحجوزات أثناء تعليق الشركة؟ | RENTO Support/Operations وفق صلاحية منفصلة | Suspended workflow |

## 20. Definition of Done لهذا النظام

لا تعتبر الميزة جاهزة إلا عند تحقق كل الآتي:
- Super Admin يقدر ينشئ ويدير كل الشركات ويفتح كل Workspace ويعلق ويعيد التفعيل.
- الشركة تدير موظفيها وأدوارها ضمن حدودها.
- Delegation Engine يمنع أي Permission Escalation.
- Company A لا تستطيع قراءة أو تعديل أي Resource في B.
- تغيير Active Team لا يسرّب Roles أو Permissions.
- Logs مركزية وخاصة بكل شركة وتُسجل العمليات الحساسة.
- تعليق العضوية/الشركة يسحب الوصول فورًا وفق السياسة.
- العقارات الفردية والحجوزات القديمة تحتفظ بعلاقاتها وسلوكها.
- Owner/Student/Tenant/Broker Flutter login ومساراتهم وResponses لا تتكسر.
- Business-only users ممنوعون من Public Flutter Login.
- Company Listings لا تظهر للعامة قبل اعتماد RENTO.
- جميع Security Acceptance Tests في القسم 16 تمر على MySQL مماثل للإنتاج.
- DOC/09 وDOC/18 وDOC/21 وDOC/24 وDOC/25 وDOC/28 محدثة.
- Backup وMigration rehearsal وRollback موثقين قبل Production.

## 21. Approval checklist

### متطلبات المنتج المؤكدة
- [x] Super Admin central control لجميع الشركات والـ Workspaces.
- [x] استقلال بيانات كل شركة وموظفيها وأدوارها.
- [x] Super Admin ومدير الشركة المصرح له ينشئان الموظفين.
- [x] تفويض الصلاحيات في حدود الممنوح فقط.
- [x] الحفاظ على حسابات الأفراد وFlutter وواجهات API الحالية.
- [x] اعتماد عقارات الشركات من RENTO.

### قرارات معمارية تم اعتمادها وبدأ تنفيذها
- [x] Single database + company_id لعزل الـ Workspaces.
- [x] Spatie Teams مع `team_foreign_key=company_id`.
- [x] فصل حساب Business عن Flutter Login واستخدام مسار دخول منفصل للوحة الشركات.
- [x] السوبر أدمن ومدير الشركة المصرح له ينشئان الموظفين ويفوضان في حدود الصلاحيات الممنوحة.

### قرارات لا تزال تحتاج اعتمادًا قبل مراحل Property/Booking/Launch
- [ ] Primary Owner واحد مع Managers مفوضين.
- [ ] جعل `properties.user_id` nullable وإضافة `company_id` مع قيد XOR.
- [ ] إضافة `bookings.company_id` كـ snapshot nullable.
- [ ] هل Token/Session يرتبط بعضوية واحدة أم يمكن تبديل Workspace مع فحص Membership في كل Request؟
- [ ] قواعد خطط وحدود الشركات.
- [ ] سياسة الدعوات والتحقق من البريد وإعادة تعيين كلمات مرور الموظفين.

### Approval status

**الحالة الحالية: موافقة على متطلبات إدارة الشركات والموظفين واتجاه Single Database + Spatie Teams؛ بقية قرارات ملكية العقار/الحجز والجلسات/الخطط تظل مفتوحة.**
لا يبدأ تعديل Property/Booking schema أو تفعيل إعلانات الشركات قبل إغلاق القرارات المفتوحة واختبارات التوافق مع Flutter والـ Staging.

## 21A. Implementation checkpoint — 2026-11-16

**Branch:** `main`  
**PR:** [#26 — merged](https://github.com/mazensabry2712/Rento/pull/26)  
**Main merge commit:** `e7cec8c57c68861c624bfee949fdf6d98bc93fc7`  
**PR head tested:** `1c9407974e2c13d8fa303550de59ddab7ccb2d56`  
**CI:** [Run 43766964797](https://github.com/mazensabry2712/Rento/actions/runs/43766964797) — both jobs passed. SQLite and MySQL 8.4: 313 tests / 1,955 assertions each. Composer audit, NPM audit, Pint and Vite/TypeScript build passed.

Implemented code in this slice:
- Spatie Permission 8.5.0, Teams, reserved Platform team ID 0 and positive company IDs.
- Companies, company memberships, explicit platform memberships and workspace audit logs.
- Permission catalog, company manager/staff roles and explicit Super Admin grant command.
- Platform company create/list/suspend APIs; company login/workspace/logout APIs.
- Staff list/create, permission delegation, staff status endpoints.
- Responsive Company Dashboard login/workspace selector and staff/permissions management UI.
- Central RENTO Companies page with create company/manager and suspend/reactivate UI; nav visibility checks Platform Super Admin state.
- Permission delegation ceiling and company-membership isolation tests.
- Business-only accounts are blocked from Flutter login and public registration still excludes Business.

Not included in this slice:
- Central Super Admin staff-management UI, full global permission administration UI, company settings UI and invitations.
- Company invitations, email activation and password-reset lifecycle.
- Company ownership fields on properties, booking company snapshots and related resources.
- Company property submission/moderation, company booking inbox/actions and settings UI.
- Production schema inspection, migration rehearsal on a production-like copy, Flutter E2E and real Staging acceptance.

**Important:** CI migrations ran only on ephemeral test databases. The code is on main, but nothing was migrated or deployed to Production.


## 21B. Follow-up implementation checkpoint — 2026-11-16

**Head before this follow-up:** `efea25600390fbeed422e5373cae79bdd623c7e9` on `main`.

Additional implementation now present on main:
- `properties.company_id` and `properties.created_by_user_id` nullable fields are present; legacy `user_id` remains required and unchanged. This is an initial association model, not the final ownership XOR / ownership-transfer model.
- A company can create, list and view its own properties, then submit them for RENTO moderation.
- Company booking inbox/detail and approve/reject API operations exist and are isolated through the linked property company.
- The company dashboard contains staff, property and booking sections. Property operations now include create/list/show/submit/update/archive/availability and private photo upload/delete; booking operations include list/show/approve/reject.
- Property resources now expose company identity for company-managed listings without exposing the internal Business Manager's phone. Public search cards show the registered company name only; detail responses use the registered company contact phone.
- Suspended or soft-deleted company listings are excluded from public discovery and public photo delivery. Legacy individual listings with no company remain under the existing rules.

Still incomplete:
- Full company ownership semantics, user_id nullability/XOR invariant, ownership transfer and booking company snapshot.
- Company profile/settings, central Super Admin employee-management and fine-grained global permission UI.
- Employee invitations, activation/verification, password recovery and secure credential delivery.
- Real Flutter rendering/contract tests for the new company field and company owner presentation.
- Staging migration rehearsal, production backup/rollback acceptance and deployment.

**Booking policy note:** Current Owner and Company controllers both count approved bookings as occupied capacity and set availability to `rented` when a numeric capacity becomes full. This does not mean a Rental/lease record exists. The product must confirm this capacity rule before it is changed.

**Verification note:** These changes are being committed to `main`. Do not mark them Done until the new SQLite + MySQL CI run is green. Nothing in this checkpoint authorizes a Production migration or deployment.

## 22. Technical references

### Repository files reviewed
- [User Model](https://github.com/mazensabry2712/Rento/blob/main/app/Models/User.php)
- [UserRole Enum](https://github.com/mazensabry2712/Rento/blob/main/app/Enums/UserRole.php)
- [Property Model](https://github.com/mazensabry2712/Rento/blob/main/app/Models/Property.php)
- [Booking Model](https://github.com/mazensabry2712/Rento/blob/main/app/Models/Booking.php)
- [AuthController](https://github.com/mazensabry2712/Rento/blob/main/app/Http/Controllers/Api/V1/AuthController.php)
- [AdminAuthController](https://github.com/mazensabry2712/Rento/blob/main/app/Http/Controllers/Admin/AdminAuthController.php)
- [Admin Web Access Middleware](https://github.com/mazensabry2712/Rento/blob/main/app/Http/Middleware/EnsureAdminWebAccess.php)
- [OwnerPropertyController](https://github.com/mazensabry2712/Rento/blob/main/app/Http/Controllers/Api/V1/OwnerPropertyController.php)
- [OwnerBookingController](https://github.com/mazensabry2712/Rento/blob/main/app/Http/Controllers/Api/V1/OwnerBookingController.php)
- [PropertyResource](https://github.com/mazensabry2712/Rento/blob/main/app/Http/Resources/Api/V1/PropertyResource.php)
- [API Routes](https://github.com/mazensabry2712/Rento/blob/main/routes/api.php)
- [Properties Migration](https://github.com/mazensabry2712/Rento/blob/main/database/migrations/2026_11_04_000003_create_property_management_tables.php)
- [Bookings Migration](https://github.com/mazensabry2712/Rento/blob/main/database/migrations/2026_11_06_000001_create_bookings_table.php)

### Official technical references
- [Spatie Teams Permissions](https://spatie.be/docs/laravel-permission/v8/basic-usage/teams-permissions)
- [Spatie Package Prerequisites](https://github.com/spatie/laravel-permission/blob/main/docs/prerequisites.md)
- [Spatie Extending Models](https://spatie.be/docs/laravel-permission/v8/advanced-usage/extending)
- [Laravel Authorization](https://laravel.com/docs/13.x/authorization)

---
**وثيقة تصميم فقط. أي اختلاف بين هذا المقترح والكود الحالي يُحسم أثناء Phase 0 قبل تغيير Schema أو API.**


**Property management follow-up:** Company API and responsive dashboard now support partial edits, archive, availability changes after moderation, categorized photo upload and photo deletion. The dashboard exposes actions only when the member has the corresponding delegated permission. The edit form currently covers title, monthly rent, deposit, rooms, bathrooms, district and notes. Photo upload follows the existing rules of 6–30 images per upload, max 30 images per property, and 5 MB per image. These changes do not complete the final company ownership/XOR/transfer model or Flutter/Staging/Production acceptance.


**Permission-aware action metadata:** Property and booking list responses expose boolean action capabilities for the authenticated member. The Company Dashboard uses these flags to show the actions the member may perform without requiring `company.staff.view`. Each write endpoint still enforces its own permission and company isolation. This additive metadata is CI verified on main commit `4e0afc512895d2bd234a5ce2f3cc432196694c85`: SQLite and MySQL 8.4 each passed 327 tests / 2,067 assertions (workflow run 43775285559).
