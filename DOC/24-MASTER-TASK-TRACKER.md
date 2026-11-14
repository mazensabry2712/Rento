# RENTO — Master Task Tracker

**Snapshot date:** 2026-11-14  
**Baseline:** `main @ c749a8e9ac3fa2dccc0b3d95e86a271ed2b447bf`  
**Rule:** الحالة هنا تصف ما تدعمه ملفات الكود والاختبارات والتوثيق المتاحة، ولا تعني أن Production أو Flutter device flow تم اختباره تلقائيًا.

> حدّث هذا الملف عند بداية/نهاية كل Feature. أضف Commit/PR ونتيجة CI ونتيجة Staging في سجل التحديثات. لا تغيّر الحالة إلى Done لمجرد وجود Route أو شاشة.

## 1. Status legend

| Status | Meaning |
|---|---|
| **Done — CI verified** | التنفيذ موجود في الكود، وله اختبارات ناجحة مرتبطة به |
| **Partial — operational check pending** | الكود موجود، لكن تكامل خارجي أو تحقق تشغيل أو جزء من الرحلة لم يكتمل |
| **Partial — scope limited** | يوجد إصدار أولي، لكن لا يغطي دورة العمل الكاملة |
| **Not started** | لا يوجد تنفيذ مكتمل موثق لهذه الميزة في خط الأساس |
| **Decision required** | لا يبدأ التنفيذ قبل اعتماد قرار منتج/مالي/قانوني |
| **Not in current scope** | خارج نطاق Backend + Admin الحالي |

## 2. Current baseline summary

### Done — CI verified

| ID | Area | Implemented scope |
|---|---|---|
| AUTH-01 | Authentication | Register/Login/Logout/Me with Sanctum, role-aware validation |
| AUTH-02 | Accounts | Account approval/block status, protected admin moderation |
| AUTH-03 | Password | OTP password reset and authenticated password change |
| PROFILE-01 | Profile | Profile update, avatar upload, protected national-ID handling |
| STUDENT-01 | Student verification | Private document upload, admin review/approve/reject |
| LOOKUP-01 | Lookups | Governorate/college lookup APIs for current launch data |
| PROPERTY-01 | Property CRUD | Owner create/update/archive/list/show/submit |
| PROPERTY-02 | Property media | Categorized photo uploads with protected access rules |
| PROPERTY-03 | Property details | Amenities, floor and elevator fields |
| PROPERTY-04 | Property moderation | Admin approve/reject, status and availability controls |
| PROPERTY-05 | Deposit configuration | Flexible deposit configuration (fixed/percentage, calculation basis, refundable flag, installments/terms) |
| PROPERTY-06 | Deposit snapshot | Booking stores the deposit terms/calculation snapshot for later display |
| SEARCH-01 | Discovery | Public search, filters, ordering, pagination and property details |
| FAVORITE-01 | Favorites | Student/Tenant/Owner favorites; restricted owner contact fields in response |
| BOOKING-01 | Booking requests | Requester create/list/show/cancel pending; owner inbox and approve/reject |
| NOTIFY-01 | Database notifications | Notification creation, list, unread count, read-one/read-all and ownership isolation |
| FCM-01 | Device tokens | Multi-device FCM token lifecycle, encrypted token storage, device-specific logout |
| REPORT-01 | Property reports | User reports, admin flags, status workflow and resolution notes |
| VIEW-01 | Property views | Deduplicated recorded views with configurable window |
| REVIEW-01 | Reviews | Student/Tenant review submission tied to owner-approved booking; admin moderation |
| CMS-01 | Ads & legal tips | Localized CMS CRUD, activation and publication scheduling |
| ADMIN-01 | Dashboard | Database-backed overview and current summary metrics |
| ADMIN-02 | User management | Search/filter/details, approve/block and token revocation |
| ADMIN-03 | Property management | Search/filter/details, approve/reject, availability and current property fields |
| ADMIN-04 | Booking administration | Search/filter/read-only details, requester governorate, owner phone and saved deposit snapshot |
| ADMIN-05 | Student documents | Protected document review and decisions |
| ADMIN-06 | Reports | Admin inbox, detail, manual flags and resolution |
| ADMIN-07 | Amenities | CRUD, usage protection, active/inactive states and filters |
| ADMIN-08 | Commissions UI | Commission settings, campaigns, preview calculator and read-only entries |
| ADMIN-09 | Reviews | Pending/approved/rejected moderation and audit details |
| ADMIN-10 | Activity | Admin successful-write activity log and filtering |
| ADMIN-11 | Firebase controls | Admin-side Firebase integration/broadcast management code and tests exist; actual push delivery is separate |
| ADMIN-12 | CMS | Ads/legal tips management, scheduling and localization |

**Verification evidence:** PR #19 was merged into the baseline commit above. Its GitHub Actions run passed with 303 tests and 1,888 assertions, including Pint, dashboard TypeScript build and test migrations: [CI run 43641134148](https://github.com/mazensabry2712/Rento/actions/runs/43641134148). This is CI evidence, not a claim that every real integration/device/production journey was tested.

### Partial — operational check pending

| ID | Area | What's implemented | Remaining |
|---|---|---|---|
| FCM-02 | Real push delivery | HTTP v1 sender and queued dispatch code | Configure service-account credentials securely, keep Queue Worker running, test a real Android/iOS device and invalid-token cleanup |
| LINK-01 | Deep links | DeepLinkController / route foundation exists | Confirm final domain, fallback behavior, Android App Links, iOS Universal Links and real installed-app routing with Flutter |
| FIN-01 | Commission setup | EGP commission settings, campaigns, preview and read-only entries | Verified Rental completion, payable ledger, collection, refunds and owner payout are not implemented |
| REVIEW-02 | Rental review eligibility | Review workflow is tied to an owner-approved booking | Tighten eligibility after verified rental completion is introduced |
| OPS-01 | Production deployment | Current main commit and known earlier production baseline are documented in conversation | Recheck live Hostinger branch/commit and deploy state before any release; last known production inspection was behind main |
| INTEG-01 | Flutter compatibility | API docs and Postman coverage exist | Run contract tests and real client flow using the exact current Flutter source/build |
| MAP-01 | Property location | Latitude/longitude fields and admin details exist | Interactive map, nearby places and university-distance logic are not established by coordinate storage alone |

### Partial — scope limited

| ID | Area | Current limit |
|---|---|---|
| FIN-02 | Deposit | Settings and booking snapshot exist; no electronic collection/refund lifecycle |
| FIN-03 | Commission entries | Current Admin list is not a complete double-entry/settlement ledger |
| ADMIN-13 | Roles inside Admin | Admin access is protected, but fine-grained moderator/support/finance roles are not enabled |
| ANALYTICS-01 | Overview metrics | Current dashboard has operational counts/trends; it is not a full owner/business BI layer |

### Not started / decision required

| ID | Priority | Feature | Backend deliverables | Admin deliverables / dependency |
|---|---|---|---|---|
| VIEWING-01 | P1 | Viewing appointments | Slots, requests, owner decision, conflict prevention, cancel/reschedule | Calendar and viewing queues; decide slot duration, limits and cancellation rules |
| RENTAL-01 | P0 | Rental entity/lifecycle | Rental records and state transitions independent from Booking | Active/ended/late/cancelled rental queues; define when approved booking becomes rental |
| CONTRACT-01 | P1 | Rental contracts | Contract templates, versions, parties, acceptance evidence | Contract review, versions and status; legal approval/e-signature requirements |
| CHECKIN-01 | P1 | Move-in/check-in | Handover record, date, checklist, photos and notes | Check-in review and history |
| CHECKOUT-01 | P1 | Move-out/check-out | Exit inspection, damages, deposit assessment | Check-out review and deposit decision |
| CANCEL-01 | P1 | Rental cancellation | Early cancellation, penalties and refund interaction | Cancellation review; define policy first |
| PAYMENT-01 | P1 | Payment gateway | Provider adapter, intents, verified webhooks, idempotency | Payment transaction monitoring; choose Egypt-ready provider |
| LEDGER-01 | P1 | Payment ledger | Immutable transaction entries and audit references | Searchable ledger and financial drill-down |
| REFUND-01 | P1 | Refund management | Full/partial refund state machine and provider sync | Refund approval/reconciliation; define refund policy |
| SETTLE-01 | P1 | Owner settlements | Payout calculation, holds, payout status and references | Owner statements and payout reconciliation |
| RECON-01 | P1 | Reconciliation | Match provider/bank reports to internal transactions | Unmatched/mismatched transactions queue |
| RECEIPT-01 | P1 | Receipts/invoices | Numbered receipts and tax/legal metadata as required | Print/export and audit retrieval |
| DISPUTE-01 | P1 | Disputes | Case lifecycle, evidence, outcomes and deadlines | Dispute queue, timeline, evidence and decisions |
| SUPPORT-01 | P1 | Support tickets | Ticket, category, priority, assignment, status, SLA | Support inbox and agent workflow |
| CHAT-01 | P1 | Messaging | Conversations/messages, authorization, blocking/reporting | Support access policy and abuse reports; choose realtime hosting approach |
| MAINT-01 | P2 | Maintenance | Maintenance requests, assignment and status | Maintenance queue and property history |
| EXPENSE-01 | P2 | Owner expenses | Expense records and optional receipt files | Expense review and reporting |
| MATCH-01 | P2 | Roommate matching | Roommate profiles, criteria and privacy controls | Match review/reporting |
| GROUP-01 | P2 | Group booking | Group members, primary requester and shared status | Group booking management; define liability/deposit sharing |
| VIDEO-01 | P2 | Virtual tours/videos | Video metadata, upload/storage/transcoding/moderation | Video review and playback health |
| MAP-02 | P2 | Nearby services/university proximity | Places provider, geo queries and distance calculations | Provider/configuration and content review |
| RECO-01 | P2 | Recommendations | Rule-based recommendations first, measured ranking later | Recommendation performance dashboard |
| OWNER-BI-01 | P1 | Owner analytics | Views, favorites, leads, booking conversion and occupancy events | Owner performance reports; event definitions required |
| FEATURED-01 | P2 | Featured listings | Paid placement entitlement and expiry | Campaign/listing placement management |
| SUB-01 | P2 | Owner subscriptions | Plans, renewals, access entitlements | Plan catalog, subscription actions and failed renewals |
| REFERRAL-01 | P2 | Referrals | Referral identity, attribution, eligibility and abuse controls | Referral performance and reward operations |
| SEO-01 | P2 | SEO/public landing | Public listing metadata and indexable fallback pages | CMS metadata, preview and noindex controls |
| AI-01 | P3 | AI search assistant | Intent extraction and search orchestration | Prompt/configuration/cost controls |
| AI-02 | P3 | Smart recommendations | Recommendation provider and feedback loop | Quality and conversion reporting |
| AI-03 | P3 | Duplicate detection | Image/text similarity and review signals | Human review queue; no automatic punitive action without review |
| AI-04 | P3 | Support classification | Ticket categorization suggestions | Agent override and accuracy measurement |
| AI-05 | P3 | Demand analytics | Aggregated demand estimates | Forecast dashboards and model limitations |
| I18N-01 | P3 | Multi-language | Translation strategy and locale-aware resources | Translation management and quality review |
| EXPAND-01 | P3 | Geographic expansion | City/governorate configuration and market rules | Geographic content management |

### Decision required before implementation

| ID | Decision | Must be agreed before |
|---|---|---|
| DEC-01 | When does Booking become a Rental? | RENTAL-01 |
| DEC-02 | Are multiple pending bookings allowed for one property/requester? | Booking concurrency/validation changes |
| DEC-03 | Move-in date required? Minimum/maximum rental period? | RENTAL-01 / CONTRACT-01 |
| DEC-04 | Viewing slot duration, advance notice, cancellation and rescheduling | VIEWING-01 |
| DEC-05 | Contract form, e-signature and legal enforceability | CONTRACT-01 |
| DEC-06 | Payment provider, currencies, fees and webhook rules | PAYMENT-01 |
| DEC-07 | Deposit collection, holding, refund, damage deduction and installments | FIN-02 / REFUND-01 |
| DEC-08 | Commission payer, amount, basis, frequency and collection trigger | LEDGER-01 |
| DEC-09 | Owner payout cycle, reserve/hold and reconciliation | SETTLE-01 |
| DEC-10 | Dispute timelines, evidence, authority and outcome rules | DISPUTE-01 |
| DEC-11 | Support team roles and response targets | SUPPORT-01 |
| DEC-12 | Realtime chat provider and hosting capability | CHAT-01 |
| DEC-13 | Map/Places provider, pricing and location privacy | MAP-02 |
| DEC-14 | Referral rewards and subscription plan pricing | REFERRAL-01 / SUB-01 |
| DEC-15 | AI provider, permitted data, cost limits and human review | AI-01..AI-05 |
| DEC-16 | New markets, languages and currency requirements | I18N-01 / EXPAND-01 |

## 3. Launch-readiness checklist

- [ ] Verify latest production commit and compare with main.
- [ ] Confirm production PHP version and required extensions.
- [ ] Confirm MySQL version, backups and restore procedure.
- [ ] Confirm queue worker is running and supervised.
- [ ] Confirm SMTP/OTP delivery.
- [ ] Confirm storage privacy and public storage link.
- [ ] Confirm Firebase credentials and real device push delivery.
- [ ] Confirm Flutter API contract against current build.
- [ ] Test registration, login, property creation/review, search, favorite, booking and owner decision end-to-end.
- [ ] Test user blocking, token revocation, private documents and file access.
- [ ] Test admin dashboard on production-like URL/path prefix.
- [ ] Capture smoke-test evidence and rollback reference.

## 4. Update log

| Date | Change |
|---|---|
| 2026-11-14 | Initial master tracker established against main commit c749a8e. PR #19 CI: 303 tests / 1,888 assertions. |
