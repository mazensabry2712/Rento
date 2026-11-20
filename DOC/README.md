# RENTO — Project Documentation

هذا المجلد هو المرجع الرسمي لتوثيق منتج RENTO، وعقد Backend API، ولوحة الإدارة، والقرارات التجارية، وخطة التنفيذ. الكود والاختبارات يحددان ما تم تنفيذه؛ أما وجود المتطلب في مستند فلا يعني أنه منفذ.

## ابدأ من هنا — Master Documents

| الملف | الغرض |
|---|---|
| [23 — Master Roadmap](23-MASTER-ROADMAP.md) | الخطة الرئيسية ومراحل التنفيذ من الإطلاق إلى AI والتوسع |
| [24 — Master Task Tracker](24-MASTER-TASK-TRACKER.md) | حالة كل Feature: Done / Partial / Not Started / Decision Required |
| [25 — Packages & Tech Stack](25-PACKAGES-AND-TECH-STACK.md) | جرد الاعتمادات المثبتة فعليًا والباكيدجات المقترحة |
| [26 — Backend Implementation Plan](26-BACKEND-IMPLEMENTATION-PLAN.md) | بنية الـ API وقواعد التنفيذ والاختبارات |
| [27 — Admin Implementation Plan](27-ADMIN-IMPLEMENTATION-PLAN.md) | هيكل لوحة الإدارة وموديولاتها الحالية والمستقبلية |
| [28 — Business Decisions](28-BUSINESS-DECISIONS.md) | القرارات المعتمدة والأسئلة التي تمنع تنفيذ بعض المزايا |
| [29 — Definition of Done](29-DEFINITION-OF-DONE.md) | معايير الاستلام والاختبار والنشر |
| [30 — Launch Readiness & Go/No-Go](30-LAUNCH-READINESS-AND-GO-NO-GO.md) | شروط الإطلاق التجاري والـ Go/No-Go والأدلة المطلوبة |
| [31 — Company Workspace Control Matrix](31-COMPANY-WORKSPACE-CONTROL-MATRIX.md) | المواصفة ومصفوفة الصلاحيات وحالة واجهات Workspace والنواقص التشغيلية |
| [32 — Company & Platform Release Runbook](32-COMPANY-PLATFORM-RELEASE-RUNBOOK.md) | أوامر التحقق المحلي وMySQL، بروفة Staging، اختبارات الأدوار، النسخ الاحتياطي وخطة Rollback وبوابات Go/No-Go |

**ترتيب القراءة:** 23 → 24 → 25 → 26/27 → 28 → 29. وقبل أي تنفيذ لنظام الشركات، اقرأ DOC/31 واحسم Approval Checklist فيه.

## Current repository baseline

- Repository: `mazensabry2712/Rento`
- Branch: `main`
- Latest reviewed source baseline: d4bb0272d154001f3923cc443eb1069bf81bfca4 (Company Workspace operations UI and individual Owner/Broker dashboard added after the seat-booking merge).
- Documentation-only follow-up commits update DOC files on `main`; they do not change the source baseline or establish test/deployment success.
- Backend: Laravel 13 / PHP `^8.3`
- API: REST JSON under `/api/v1`
- Admin: Laravel Blade + Vite + TypeScript under `/admin`
- Client: Flutter app is an existing API consumer; maintain compatibility and do not rebuild it as part of the Backend/Admin plan.

The master documents are the current source of truth for roadmap, implementation status, package inventory and open business decisions. The current Company Workspace web app now includes a home dashboard, staff, properties, rooms/beds, bookings, viewings, rentals/handovers, settings and audit pages. The individual Owner/Broker web portal is available under /owner with dashboard, properties, rooms/beds, bookings, viewings and rentals/handovers. The legacy Admin Dashboard remains a separate implemented interface under /admin. Company/Owner finance ledger, collection/refund/settlement and direct messaging remain unimplemented because complete backing APIs are not available. See DOC/24 and DOC/31 for exact gaps and release gates. Seat-level booking code is merged on main, but local/Pest/Pint/MySQL/Flutter/Staging/Production verification is not established; the new seat migration is not confirmed on Production. Older phase notes below are retained as detailed history/reference and may contain historical snapshots.

## Existing product and contract documents

| الملف | المحتوى |
|---|---|
| [00 — Foundation Audit](00-PHASE-0-FOUNDATION-AUDIT.md) | تقرير فحص تأسيسي تاريخي مع ملاحق تنفيذ سابقة |
| [01 — Project Overview](01-PROJECT-OVERVIEW.md) | تعريف المنتج |
| [02 — Functional Requirements](02-FUNCTIONAL-REQUIREMENTS.md) | المتطلبات الوظيفية والشاشات |
| [03 — Auth, Roles & Profiles](03-AUTH-ROLES-AND-PROFILES.md) | الحسابات والملف الشخصي |
| [04 — Apartments & Lifecycle](04-APARTMENTS-AND-LISTING-LIFECYCLE.md) | إضافة العقار والمراجعة |
| [05 — Search, Filters & Maps](05-SEARCH-FILTERS-AND-MAPS.md) | البحث والفلاتر والخرائط |
| [06 — Favorites, Reports, Views & Reviews](06-FAVORITES-REPORTS-VIEWS-REVIEWS.md) | التفاعل والمراجعات |
| [07 — Notifications & Viewings](07-NOTIFICATIONS-AND-VIEWINGS.md) | الإشعارات والحجوزات والمعاينات |
| [08 — Database Design](08-DATABASE-DESIGN.md) | تصميم قاعدة البيانات |
| [09 — API Contract](09-API-CONTRACT.md) | Endpoints وRequest/Response |
| [10 — Admin & Content](10-ADMIN-AND-CONTENT.md) | وحدات الإدارة والمحتوى |
| [11 — Security & Privacy](11-SECURITY-AND-PRIVACY.md) | الأمان والخصوصية |
| [12 — Advanced Roadmap](12-ADVANCED-ROADMAP.md) | تفاصيل Backlog الميزات المتقدمة |
| [13 — Decisions & Open Questions](13-DECISIONS-AND-OPEN-QUESTIONS.md) | سجل قرارات وأسئلة سابقة |
| [14 — Implementation Plan](14-IMPLEMENTATION-PLAN.md) | ملاحظات التنفيذ المرحلية التاريخية |
| [15 — Flutter/Backend Integration](15-FLUTTER-BACKEND-INTEGRATION.md) | تكامل التطبيق والـ API |
| [16 — Meeting Notes](16-MEETING-NOTES.md) | ملاحظات الاجتماعات |
| [17 — Glossary](17-GLOSSARY.md) | قاموس المصطلحات |
| [18 — Screen Field Mapping](18-SCREEN-FIELD-MAPPING.md) | مرجع الحقول بين Flutter وAPI وDB |
| [21 — Admin Interface](21-ADMIN-INTERFACE.md) | تفاصيل واجهة الإدارة الحالية |
| [22 — Brand Identity](22-BRAND-IDENTITY.md) | هوية RENTO |
| [31 — Company Workspace Control Matrix](31-COMPANY-WORKSPACE-CONTROL-MATRIX.md) | Multi-Tenancy، صلاحيات المنصة والشركات، وما نُفذ فعليًا على فرع المراجعة |

## Postman

- [Postman Collection](../postman/Rento-API.postman_collection.json)
- [Local Environment](../postman/Rento-Local.postman_environment.json) — أضف كلمات المرور محليًا فقط ولا ترفع أسرارًا.
- [Postman Guide](../postman/README.md)

## قواعد إدارة التوثيق

1. الكود يحدد ما نُفذ، والـ Tracker يلخص حالته والأدلة.
2. DOC/09 هو عقد الـ API، وDOC/18 مرجع أسماء الحقول والأنواع والقيم.
3. لا تغيّر API field أو type أو enum أو required status دون تحديث المستندات وإبلاغ Flutter.
4. لا تقبل role أو user_id أو ownership أو approval state من العميل لمنح صلاحية.
5. لا تخلط approval status مع availability status، ولا Booking مع Rental.
6. لا تخلط إعدادات العمولة أو تقديراتها مع Ledger محصل أو مستحق.
7. راجع DOC/25 قبل تثبيت Package؛ لا تكرر وظيفة موجودة في Laravel أو كود المشروع.
8. سجّل قرارات المنتج في DOC/28، ولا تحول الاقتراح إلى قرار دون اعتماد.
9. كل Feature تُسلم وفق DOC/29، ثم تُحدّث حالتها في DOC/24.
10. لا ترفع أسرار أو بيانات تشغيل حساسة إلى Git.
11. لا تنفذ Migration على Production قبل backup ومراجعة خطة rollback.
12. لا تعتبر CI أو نجاح Build إثباتًا لتكامل Firebase أو بوابة دفع أو جهاز فعلي أو Production.

## How to keep the docs current

At the start of a task, read DOC/23 and the relevant Tracker IDs. Before implementing company/workspace features, read DOC/31 and obtain approval for its open decisions. Before implementation, read related contract/design docs. At delivery, update DOC/08 (schema), DOC/09 (API contract), DOC/15 (Flutter integration), DOC/18 (field mapping), DOC/21 (Admin UI), DOC/24 (master tracker), DOC/28 (business decisions) and DOC/31 (Company Workspace and Owner UI status) as applicable. Update the Postman collection when a request/response example or test workflow changes. Include PR/commit, CI, test count and staging evidence.
