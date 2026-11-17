# RENTO — Master Product & Engineering Roadmap

**Document version:** 1.0  
**Prepared:** 2026-11-16  
**Repository:** `mazensabry2712/Rento`  
**Baseline branch:** `main`  
**Reviewed code baseline:** `9bfee282dce87442e20e3180de267aa5475dee45`

> هذه هي خارطة التنفيذ الرئيسية الحالية. وجود Feature في الخطة لا يعني أنها منفذة. الحالة الفعلية موثقة في [Master Task Tracker](24-MASTER-TASK-TRACKER.md)، والاعتمادات في [Packages & Tech Stack](25-PACKAGES-AND-TECH-STACK.md).
>
> Company Workspaces وPlatform Staff لهما MVP منفذ على `main` ضمن النطاق المحدد في DOC/31 وDOC/24. هذا لا يعني اكتمال invitations أو custom role builder أو ownership transfer أو خطط/فوترة الشركات، ولا يعني اجتياز MySQL/Staging/Flutter/Production gates. راجع [DOC/32 — Release Runbook](32-COMPANY-PLATFORM-RELEASE-RUNBOOK.md).

## 1. Product direction

RENTO منظومة لإدارة السكن والإيجار، وليست مجرد قائمة إعلانات. يجب أن تغطي رحلة المستخدم من اكتشاف العقار والتحقق منه، إلى المعاينة والحجز والإيجار، ثم الدفع والتسوية والدعم وإنهاء الإيجار.

### Delivery scope

- **Backend API:** Laravel 13 REST API تحت `/api/v1`.
- **Admin Dashboard:** لوحة داخل Laravel باستخدام Blade shell + Vite + TypeScript، وتُقدّم ملفاتها كأصول ثابتة من `public/build`.
- **Flutter:** تطبيق العميل قائم ومتكامل مع الـ API. لا نعيد بناء Flutter ضمن هذه الخطة؛ نتحقق من توافق العقد معه ونحافظ على المسارات والحقول الحالية.
- **Production:** الاستضافة الحالية تحتاج PHP وMySQL والـ Queue Worker والإعدادات والخدمات الخارجية اللازمة. أي اعتماد على Process دائم أو WebSocket يجب مراجعته مع قيود الاستضافة قبل اختياره.

### Non-negotiable rules

1. لا نكسر أي Endpoint أو Response قائم يعتمد عليه Flutter.
2. لا نعيد كتابة نظام يعمل إلا عند وجود سبب تقني مثبت.
3. لا نغيّر API contract دون تحديث DOC/09 وDOC/18 واختبار التوافق.
4. لا نخلط طلب الحجز بإيجار مكتمل، ولا قبول الحجز باستحقاق عمولة أو تحصيل.
5. لا نعامل إعداد العمولة أو معاينتها كسجل مالي محصل.
6. كل تعديل مالي أو إداري حساس يجب أن يكون قابلًا للمراجعة والتتبع.
7. لا تُثبّت Package قبل إثبات الحاجة وفحص التوافق والترخيص والأمان.
8. لا تُشغّل migrations على Production قبل نسخة احتياطية ومراجعة خطة rollback.
9. لا تُعتبر الشاشة مكتملة لو كانت تعرض بيانات تجريبية أو أزرارًا غير متصلة بالـ API.
10. لا تُعلن ميزة مكتملة دون اختبارات Backend، وصلاحيات، وValidation، وتوثيق، واختبار تشغيل عند الحاجة.

## 2. Priority definitions

| Priority | Meaning |
|---|---|
| P0 | شرط للاستقرار والإطلاق التجاري الآمن |
| P1 | أساسي لإدارة الإيجار والمنصة بشكل احترافي |
| P2 | تطوير التجربة والنمو والتميّز |
| P3 | ابتكار وتوسع بعد ثبات التشغيل |

الترتيب لا يعني أن كل عناصر المرحلة غير منفذة؛ راجع Tracker لمعرفة ما هو Done أو Partial أو Not Started.

## 3. Delivery phases

### Phase 0 — Baseline audit & release control

**Goal:** نعرف بدقة ما يعمل، وما يحتاج استكمالًا، وما ينقصه تحقق تشغيل.

**Backend**
- مراجعة Routes وControllers وRequests وResources وPolicies/Middleware.
- مطابقة API contract مع DOC/09 وDOC/18، ثم مع مصدر Flutter الفعلي عند إتاحته.
- مراجعة migrations والعلاقات والفهارس وقيود الملكية والخصوصية.
- مراجعة queues وnotifications وFCM وstorage وmail وdatabase config.
- مراجعة الاختبارات والـ CI وتحديد ما لا تغطيه اختبارات SQLite.
- فحص الاعتمادات المثبتة عبر composer.json/lock وpackage.json/lock.

**Admin**
- حصر جميع الأقسام والإجراءات والـ API التي تستدعيها.
- اختبار الأدوار والحالات الفارغة والأخطاء والـ pagination والفلاتر.
- التأكد من أن الإجراءات الحساسة تتطلب صلاحية وسببًا عند اللزوم.
- التحقق من أن الأرقام المعروضة لها تعريف واضح ومصدر صحيح.

**Release / operations**
- مقارنة آخر Commit على GitHub بآخر Commit على Production.
- مراجعة إعدادات PHP وMySQL وQueue وSMTP وStorage وFirebase على Staging/Production.
- تأكيد Backups وRollback وDeployment checklist.

**Exit criteria:** وجود Tracker صحيح، وعدم وجود اختلاف توثيق حرج غير معلّم، ووجود نتيجة اختبار حديثة، ومعرفة ما هو غير متحقق على بيئة التشغيل.

### Phase 1 — Launch readiness

**Goal:** إغلاق فجوات الوظائف الأساسية الموجودة قبل توسيع المنتج.

**Backend**
- استقرار التسجيل والدخول والأدوار وحالات الحساب واستعادة كلمة المرور.
- استكمال ملفات المستخدم والتحقق من الطالب وخصوصية المستندات.
- إدارة العقارات والصور والمرافق والموقع والطابق والمصعد والتأمين.
- اعتماد العقار وإيقافه وأرشفة الإعلان وإدارة التوافر.
- البحث والفلاتر والترتيب والمفضلة ومشاهدات العقار.
- طلبات الحجز ورد المالك وإلغاء الطلب المسموح.
- إشعارات قاعدة البيانات وإدارة FCM tokens.
- البلاغات والتقييمات وCMS والإعدادات الحالية.
- مراجعة الأمن، rate limits، validation، الملكية، وتسريب بيانات المستخدمين.

**Admin**
- Overview ومؤشرات الأداء الحالية.
- المستخدمون والحالات والحظر وسحب Tokens.
- العقارات والمراجعات والتفاصيل.
- الحجوزات للعرض والمتابعة دون الاستيلاء على قرار المالك.
- مستندات الطلاب والبلاغات والتقييمات.
- المرافق والمحتوى والإعلانات والنصائح القانونية.
- إعدادات العمولة والحملات ومعاينة الحسابات وسجل القيود الحالي.
- تكامل Firebase وسجل نشاط الإدارة.

**Exit criteria:** الرحلات الحالية تعمل في Staging، وأي تكامل خارجي مثل Push أو البريد تم اختباره فعليًا أو تم توثيق تعطيله/اعتماده كشرط إطلاق.

### Phase 2 — Rental operations

**Goal:** تحويل Booking Request إلى دورة إيجار كاملة قابلة للإدارة.

**Backend**
- Viewing Appointments: Availability Slots، حجز موعد، قبول/رفض، منع التعارض، إلغاء وإعادة جدولة.
- Rental Entity مستقلة عن Booking.
- قواعد إنشاء الإيجار بعد تحقق الشروط المعتمدة.
- تاريخ بداية ونهاية ومدة الإيجار وحالاته.
- Contract records ونسخ العقود والموافقات وسجل التعديلات.
- Move-in / check-in record، محضر استلام، صور وملاحظات.
- Move-out / check-out record، محضر خروج، تلفيات وملاحظات.
- إدارة الإلغاء المبكر والتجديد وانتهاء المدة.
- أهلية مراجعة الإيجار بعد اكتماله وفق سياسة واضحة.

**Admin**
- تقويم المعاينات وحالاتها.
- قائمة الإيجارات النشطة والمنتهية والمتأخرة والملغاة.
- تفاصيل العقد والإصدارات والموافقات.
- متابعة محاضر الاستلام والخروج.
- تقارير الإيجارات وحالات التأخير.
- صلاحيات منفصلة للتشغيل والدعم والمراجعة عند اعتمادها.

**Dependencies:** سياسات المواعيد، وتوقيت بداية الإيجار، ودور قبول المالك، ونموذج العقد ومراجعته القانونية.

**Exit criteria:** إمكانية تتبع رحلة الإيجار من طلب المعاينة حتى إنهائه، مع سجل موثوق لكل انتقال حالة.

### Phase 3 — Financial infrastructure

**Goal:** إنشاء دورة أموال قابلة للمراجعة وليست مجرد إعدادات وحاسبات.

**Backend**
- اختيار وتكامل بوابة دفع مصرية معتمدة.
- Payment Intent/Transaction records مع Idempotency.
- Webhook signature verification ومنع التكرار.
- Payment ledger غير قابل للتعديل الصامت.
- Deposit collection وrefund rules.
- Commission ledger مبني على عقد/إيجار مكتمل موثق.
- Owner settlement وpayout tracking.
- Refunds وpartial refunds وحالات فشل الاسترداد.
- Reconciliation مع تقارير مزود الدفع والبنك.
- إيصالات وسجل رسوم وخصومات وكوبونات.
- حدود واضحة بين المبلغ المتوقع والمستحق والمحصل والمسترد.

**Admin**
- قائمة معاملات الدفع مع البحث والفلاتر.
- تفاصيل العملية والـ webhook والمرجع الخارجي.
- متابعة فشل الدفع والاسترداد.
- كشف حساب المالك والتسويات.
- مراجعة قيود العمولات.
- تقارير إجمالي التحصيل وصافي المستحقات.
- Audit log للقرارات والتعديلات المالية.
- صلاحيات maker/checker للعمليات الحساسة عند الحاجة.

**Dependencies:** مزود الدفع، الرسوم، طرف تحمّل العمولة، سياسة التأمين، refund/cancellation policy، حسابات التسوية، والاستشارة القانونية.

**Exit criteria:** لكل حركة مالية مصدر وحالة ومرجع خارجي/داخلي وسجل تدقيق؛ ولا يتم اعتبار Booking approval عملية تحصيل.

### Phase 4 — Trust & safety

**Goal:** رفع مستوى التحقق والحماية ومعالجة مشاكل السوق.

**Backend**
- Verification workflow للملاك.
- تحقق من ملكية/تفويض العقار.
- Verification status وevidence history.
- Risk rules وrisk scoring قابلة للتفسير.
- اكتشاف صور/إعلانات مكررة بمراجعة بشرية.
- User/property flags ومراقبة إساءة الاستخدام.
- Complaints وsupport tickets.
- Disputes مرتبطة بالإيجار والدفع والعقد.
- سياسات تعليق الحساب/الإعلان والتصعيد.
- حفظ الأدلة والقرارات وسجل التغييرات.

**Admin**
- قوائم مراجعة هوية المالك والعقار.
- صفحة Risk cases مع أسباب التصنيف.
- إدارة الشكاوى وتذاكر الدعم.
- إدارة النزاعات مع التسلسل الزمني والمرفقات.
- توثيق القرار والمسؤول والسبب.
- تقارير زمن الاستجابة والحالات المتكررة.
- فصل صلاحيات المراجع والدعم والمشرف المالي عند اعتمادها.

**Dependencies:** المستندات المطلوبة، أسلوب إثبات الملكية، سياسات التعامل مع المستندات والخصوصية، وإجراءات حل النزاع.

**Exit criteria:** كل حالة لها مالك مسؤول ومسار قرار وسبب وسجل مراجعة، ولا توجد قرارات آلية غير قابلة للتفسير.

### Phase 5 — Advanced user experience

**Goal:** تقديم قيمة تتجاوز البحث التقليدي.

**Backend**
- Messaging/conversations بين الأطراف مع حظر وإبلاغ.
- خرائط تفاعلية ونطاق جغرافي.
- مسافة الجامعة والخدمات بعد اختيار مزود Places/Maps.
- Recommendations مبنية على تفضيلات واضحة.
- Roommate profiles وmatching.
- Group booking وقواعد مسؤولية المجموعة.
- Virtual tours/videos مع سياسة تخزين ومراجعة.
- Owner analytics وتقارير أداء العقار.
- تحسين الإشعارات والتفضيلات.

**Admin**
- Moderation للمحادثات عند وجود بلاغ فقط وبحدود الخصوصية.
- إدارة ومراجعة الفيديو والجولات.
- إدارة قواعد التوصيات والتصنيفات.
- مؤشرات أداء الملاك والعقارات.
- أدوات مراجعة ملفات المطابقة والمجموعات.

**Dependencies:** اختيار مزود الخرائط، وسياسة البيانات، وموافقة الخصوصية، وتحديد قدرة الاستضافة على WebSockets أو اختيار مزود مستضاف.

**Exit criteria:** المزايا تعمل على بيانات حقيقية، وتراعي الخصوصية والملكية، ولا تعتمد على واجهة شكلية فقط.

### Phase 6 — Growth & monetization

**Goal:** بناء مصادر دخل ونمو قابلة للقياس.

**Backend**
- Featured Listings مع ترتيب وفترة صلاحية وقيود ظهور.
- Owner subscription plans وrenewals/cancellations.
- Referral codes وattribution ومكافحة إساءة الاستخدام.
- Coupons/campaigns بقواعد عدم تكديس الخصومات.
- University partnerships وcampaign tracking.
- SEO metadata وpublic listing pages.
- Conversion events وattribution.
- Marketing analytics وربط مصادر الزيارات والتحويل.

**Admin**
- إدارة الخطط والاشتراكات.
- إدارة الإعلانات المميزة.
- إدارة الكوبونات والحملات والإحالات.
- تقارير التحويلات ومصادر العملاء.
- متابعة انتهاء الاشتراك والفشل في التجديد.
- تقارير تكلفة اكتساب العميل عند توافر بيانات الإنفاق.

**Dependencies:** أسعار الباقات، الضرائب، سياسة التجديد، بوابة الدفع، وتعريف الإيراد المعتمد.

**Exit criteria:** إيرادات قابلة للمطابقة، ومصدر العميل والتحويل معروف، والتقارير لا تخلط بين قيمة الحملة والإيراد المحصل.

### Phase 7 — AI & expansion

**Goal:** استخدام الذكاء الاصطناعي لتقوية المنتج، ثم التوسع دون الإضرار بالجودة.

**Backend**
- AI Search Assistant.
- Smart Recommendations.
- Duplicate listing detection.
- Support ticket classification.
- Demand and occupancy analytics.
- AI safety, moderation, explainability, and cost controls.
- multi-language infrastructure.
- Governorate/city expansion and market-specific configuration.
- Multi-currency only when a real cross-border use case is approved.

**Admin**
- مراقبة جودة الاقتراحات ومعدل قبولها.
- مراجعة نتائج اكتشاف التكرار.
- تقارير الطلب والتوقعات.
- إعدادات حدود الاستدعاءات والتكلفة ومزود AI.
- إدارة اللغات والمدن والأسواق.

**Dependencies:** جودة البيانات، سياسات الخصوصية، مزود AI وتكلفته، مؤشرات قياس النجاح، وسياسات كل سوق.

**Exit criteria:** يمكن قياس دقة الميزة وتكلفتها ومعدل فائدتها، مع طريقة إيقاف/تراجع واضحة.

## 4. Recommended execution order

1. اعتماد Baseline Tracker وتحديث الحقيقة الحالية.
2. إغلاق Launch Readiness والفجوات التشغيلية دون إعادة بناء الموجود.
3. تصميم حالات Rental وViewing وعقود الإيجار واعتماد القرارات.
4. بناء Rental Operations مع Admin workflows والاختبارات.
5. اعتماد بوابة الدفع والسياسات، ثم بناء Financial Infrastructure.
6. توسيع Trust & Safety بالتوازي فقط عندما تتوفر السياسات المطلوبة.
7. بناء المحادثات والخرائط والتحليلات.
8. النمو والاشتراكات والإحالات.
9. AI والتوسع الجغرافي واللغوي.

## 5. Feature delivery workflow

كل Feature تنفذ في دورة مستقلة:
1. Read current code and related DOCs.
2. Write acceptance criteria and identify backward-compatibility risks.
3. Define DB/API changes and migration/rollback plan.
4. Implement Backend with authorization and validation.
5. Implement Admin screens/actions against real APIs.
6. Add Feature tests for success, denial, validation, ownership and state transitions.
7. Update DOC/09, DOC/18, Admin docs and business decisions as applicable.
8. Run CI and staging smoke tests.
9. Deploy only after backup, reviewed migration, and rollback readiness.
10. Update the Tracker with commit, tests, environment and evidence.

## 6. Definition of release readiness

- Critical user journeys pass end-to-end on Staging.
- No unresolved P0 authorization, privacy, payment or data-loss defect.
- Flutter API compatibility is checked for changed contracts.
- Queue, mail, storage, push and external integrations have explicit health checks.
- Backups have a tested restore path.
- Production deployment is traceable to a reviewed commit.
- Operations/support know how to review, resolve and escalate incidents.

## 7. Related documents

- [Master Task Tracker](24-MASTER-TASK-TRACKER.md)
- [Packages & Tech Stack](25-PACKAGES-AND-TECH-STACK.md)
- [Backend API Implementation Plan](26-BACKEND-IMPLEMENTATION-PLAN.md)
- [Admin Dashboard Implementation Plan](27-ADMIN-IMPLEMENTATION-PLAN.md)
- [Business Decisions](28-BUSINESS-DECISIONS.md)
- [Requested API Scope & Acceptance](35-REQUESTED-API-SCOPE-AND-ACCEPTANCE.md)
- [Definition of Done](29-DEFINITION-OF-DONE.md)
- Existing API contract: [DOC/09](09-API-CONTRACT.md)
- Existing field mapping: [DOC/18](18-SCREEN-FIELD-MAPPING.md)
- Existing product overview and requirements: [DOC/01](01-PROJECT-OVERVIEW.md), [DOC/02](02-FUNCTIONAL-REQUIREMENTS.md)

## 8. Commercial launch gates

A commercial launch is not approved by code completion alone. Before a public launch, the product owner must record evidence for:
- Legal entity, tax and permitted activity review.
- PDPL review and required licenses/permits/DPO/transfer safeguards.
- Age/contracting/guardian rules.
- Property-owner authority verification and listing accuracy process.
- Clear platform role and public fee disclosures.
- Contract and deposit policies reviewed by Egyptian counsel.
- Licensed payment partner and approved settlement model if collecting funds.
- Support staffing, escalation and incident response.
- Real, available, verified inventory for the launch geography.
- Pilot results with agreed conversion, response and complaint metrics.
- Production commit, backup/restore evidence, monitoring and tested rollback.

See [DOC/30 — Launch Readiness & Go/No-Go](30-LAUNCH-READINESS-AND-GO-NO-GO.md).
