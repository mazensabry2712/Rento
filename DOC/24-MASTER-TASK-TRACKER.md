# RENTO — Master Task Tracker

**Snapshot date:** 2026-11-20  
**Main code implementation baseline:** d4bb0272d154001f3923cc443eb1069bf81bfca4 on main. This source baseline includes the seat-booking feature, Company Workspace dashboard/operations UI, individual Owner/Broker web portal, private handover evidence flows and viewing-slot edit controls. Latest GitHub Actions run 44687045322 failed with both jobs reporting steps=null; no test/build steps ran, so the code is not CI-verified. Production was last verified earlier at fe7276d8c4e293c9806e4fcb027a6be764684d00; the seat-booking migration 2026_11_20_000002_add_room_seat_booking_and_full_room_discount.php and new dashboard frontend have not been confirmed on Production.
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
| CI-01 | Database CI | Workflow includes SQLite and MySQL 8.4 migrations/full Pest suite; historical CI passed at earlier company-workspace baselines. Current-head runs `44273807789`, `44274311098` and `44274743624`, including the rerun attempts, failed before runner allocation (`runner_id=0`, zero steps); current head has no executed CI result. |
| CI-02 | Dependency security | Composer and NPM audit steps are configured; last successful audit evidence is from an earlier baseline. Re-run both audits on current main before release. |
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
| PROPERTY-05 | Deposit configuration | Required fixed EGP amount and optional free-text terms; no calculation modes, basis, installments or refundable flag |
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
| ADMIN-SEC-01 | Admin security | Web logout also revokes leftover `rento-admin-dashboard` tokens; unrelated personal API tokens remain valid |

**Verification evidence:** Historical CI runs passed earlier snapshots (including SQLite/MySQL 8.4, Pint and dashboard build), but they do not verify the latest Company/Platform hardening commits. Latest owner-provided local result on `8f7c54f`: 349 tests / 2,295 assertions passed on SQLite; the rollback-safe migration/test commit came afterward and requires a fresh local run. Current GitHub Actions run `43875465186` and its retry did not allocate a Runner (`runner_id=0`, `steps=[]`), so neither SQLite CI nor MySQL 8.4 CI actually executed for that head.

### Partial — operational check pending

| ID | Area | What's implemented | Remaining |
|---|---|---|---|
| ROOM-BOOKING-01 | Seat-level / whole-room booking | Merged to main in `74f11031`; physical bed inventory, explicit bed IDs, exclusive whole-room reservation, configurable discount, immutable rent snapshot and legacy `beds_count` compatibility | Run targeted/full Pest, Pint, SQLite and MySQL 8.4 migration/tests; review concurrency/backfill behavior; Flutter UI/device verification; deploy only after fresh backup and release rehearsal |
| OWNER-WEB-DASHBOARD-01 | Individual Owner/Broker web portal | /owner Blade + Vite/TypeScript shell; API login/me Bearer session; home metrics/occupancy, property list/filter/create/edit/photo upload/delete/visibility/submit, rooms/beds, booking decisions, viewing slot create/edit/close and appointment decisions, Rentals and check-in/out evidence workflows | Source and route test are committed; no successful current-head Vite/Pest/Pint/browser verification. No financial ledger/refund/settlement or direct messaging UI; production deployment not performed |
| FCM-02 | Real push delivery | HTTP v1 sender and queued dispatch code | Configure service-account credentials securely, keep Queue Worker running, test a real Android/iOS device and invalid-token cleanup |
| LINK-01 | Deep links | DeepLinkController / route foundation exists | Confirm final domain, fallback behavior, Android App Links, iOS Universal Links and real installed-app routing with Flutter |
| VIEWING-01 | Viewing appointments | Explicit owner-created slots, public availability, renter requests, owner/company approval, conflict prevention, cancellation, owner-approved rescheduling, completion and Admin read-only queue API | Local tests/Pint/CI pending; Flutter integration/device E2E and product decisions for working hours, advance notice and no-show/cancellation cutoffs remain open |
| GOOGLE-01 | Google Sign-In | Server-side RS256 ID-token verification, one-time hashed onboarding token, role-specific profile completion, private document submission, existing-account linking without email auto-link, pending-account token policy and FCM token carry-forward are implemented. Added controller-level feature tests and a precise Flutter contract. | Production `GOOGLE_CLIENT_ID` is absent; Web OAuth Client ID and matching Flutter `serverClientId`/Android OAuth SHA configuration are still required. GitHub Actions did not allocate runners for the new tests; run the targeted and full suites once runner capacity is restored. Flutter source/device flow is not yet available for verification. |
| FIN-01 | Commission setup | EGP commission settings, campaigns, preview and read-only entries | Verified Rental completion, payable ledger, collection, refunds and owner payout are not implemented |
| REVIEW-02 | Rental review eligibility | Review workflow is tied to an owner-approved booking | Tighten eligibility after verified rental completion is introduced |
| OPS-01 | Production deployment | Current main commit and known earlier production baseline are documented in conversation | Recheck live Hostinger branch/commit and deploy state before any release; last known production inspection was behind main |
| INTEG-01 | Flutter compatibility | API docs and Postman coverage exist | Run contract tests and real client flow using the exact current Flutter source/build |
| MAP-01 | Property location | Latitude/longitude fields and admin details exist | Interactive map, nearby places and university-distance logic are not established by coordinate storage alone |

### Partial — scope limited

| ID | Area | Current limit |
|---|---|---|
| FIN-02 | Deposit | Fixed EGP amount and optional terms are stored and snapshotted in bookings; no electronic collection/refund lifecycle |
| FIN-03 | Commission entries | Current Admin list is not a complete double-entry/settlement ledger |
| ADMIN-13 | Fine-grained roles inside legacy Admin | Existing operational Admin pages still use `role:admin`; separate Platform Staff roles now exist for the central company console (Viewer, Operator, Auditor), but a general role builder and granular moderation/support/finance roles are not implemented. |
| ANALYTICS-01 | Overview metrics | Current dashboard has operational counts/trends; it is not a full owner/business BI layer |
| COMPANY-WORKSPACE-01 | Company Workspaces & delegated RBAC | Main includes central company lifecycle, delegated staff/permissions, property and booking management, settings/audit, plus a Company home dashboard, room/bed UI, viewing management, Rental/check-in/check-out/handover UI and private handover evidence upload/download. Company room-list API now eager-loads bed inventory and reservation aggregates; a regression test was added. Company and Owner portals also support editing viewing slots. | **Partial — verification and product scope remain:** latest main has no successful current-head Pest/Pint/Vite/MySQL/browser run; no Staging/Production release evidence. Financial ledger/collection/refunds/owner settlement/reconciliation and direct messaging are not implemented. Also open: generic custom Platform Role Builder, invitation/forced-password lifecycle, mandatory MFA, Primary Owner transfer, ownership-transfer workflow and booking company snapshot. |
| SUPPORT-01 | Support tickets | Guest/authenticated intake, categories, Admin-controlled priority/assignment/status/replies, private attachments with server SHA-256 metadata and owner/Admin-scoped downloads; Admin dashboard inbox with filters, pagination, details, attachment downloads, triage/reply form and approved-assignee lookup. | **Partial — operational/client/verification gates pending:** connect Flutter support form/history, define service owner, working hours, SLA and escalation rules, review spam/abuse protection, and run migrations/tests/Pint/Vite/CI plus browser verification. No checks or deployment were run for this additive batch at the owner's request. |

### Not started / decision required

| ID | Priority | Feature | Backend deliverables | Admin deliverables / dependency |
|---|---|---|---|---|
| RENTAL-01 | P0 | Rental entity/lifecycle | **Partial — phases 1–2 on main:** independent Rental proposals; renter confirmation; mutually confirmed check-in/out; active/completed statuses; private checklist/photo evidence; dispute/revision; company-scoped workflows; Admin monitoring; capacity release after confirmed checkout | Still open: post-confirmation cancellation/renewal, overdue/late rules tied to an approved duration and billing schedule, operational queues, contracts/e-signature, financial collection/refunds/settlement and Flutter integration/E2E |
| CONTRACT-01 | P1 | Rental contracts | Contract templates, versions, parties, acceptance evidence | Contract review, versions and status; legal approval/e-signature requirements |
| CHECKIN-01 | P1 | Move-in/check-in | **Partial — implemented on main:** check-in handover with checklist, readings, private photos, other-party confirmation/dispute/revision; moves Rental from confirmed to active only after confirmation | Admin read-only evidence/history; mobile UI/device E2E and operational review still pending |
| CHECKOUT-01 | P1 | Move-out/check-out | **Partial — implemented on main:** check-out handover, key/furniture/damage checklist, readings, private photos, other-party confirmation/dispute/revision; marks Rental completed and releases occupancy capacity without changing historical Booking status | Deposit assessment/refund and owner settlement remain blocked in REFUND-01/SETTLE-01; Admin evidence review, Flutter UI and E2E pending |
| CANCEL-01 | P1 | Rental cancellation | Early cancellation, penalties and refund interaction | Cancellation review; define policy first |
| PAYMENT-01 | P1 | Payment gateway | Kashier Payment Sessions/Hosted Checkout, local payment intents, signed webhooks and idempotent status transitions | Payment monitoring; confirm merchant activation, enabled wallets/Fawry, credentials and approved payable purposes |
| LEDGER-01 | P1 | Payment ledger | Immutable transaction entries and audit references | Searchable ledger and financial drill-down |
| REFUND-01 | P1 | Refund management | Full/partial refund state machine and provider sync | Refund approval/reconciliation; define refund policy |
| SETTLE-01 | P1 | Owner settlements | Payout calculation, holds, payout status and references | Owner statements and payout reconciliation |
| RECON-01 | P1 | Reconciliation | Match provider/bank reports to internal transactions | Unmatched/mismatched transactions queue |
| RECEIPT-01 | P1 | Receipts/invoices | Numbered receipts and tax/legal metadata as required | Print/export and audit retrieval |
| DISPUTE-01 | P1 | Disputes | Case lifecycle, evidence, outcomes and deadlines | Dispute queue, timeline, evidence and decisions |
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
| DEC-01 | When does Booking become a Rental? | **Resolved for phase 1:** an approved Booking remains a Booking; owner/company proposes a start date; renter explicitly confirms; a separate Rental record is created. See BDQ-01 in DOC/28. |
| DEC-02 | Are multiple pending bookings allowed for one property/requester? | Existing behavior allows competing pending requests from different users; duplicate pending/approved requests by the same requester/property are blocked; approval rechecks capacity under locks. Review again with viewing/holding workflow. |
| DEC-03 | Move-in date required? Minimum/maximum rental period? | Rental proposal requires starts_on; ends_on is optional. Minimum/maximum rental duration and contract units remain undecided and are not enforced in phase 1. |
| DEC-04 | Viewing slot duration, advance notice, cancellation and rescheduling | VIEWING-01 |
| DEC-05 | Contract form, e-signature and legal enforceability | CONTRACT-01 |
| DEC-06 | Kashier is selected; verify Live merchant activation, enabled payment methods (especially Fawry), credentials and webhook setup | PAYMENT-01 / DOC/34 |
| DEC-07 | Deposit collection, holding, refund, damage deduction and installments | FIN-02 / REFUND-01 |
| DEC-08 | Commission payer, amount, basis, frequency and collection trigger | LEDGER-01 |
| DEC-09 | Owner payout cycle, reserve/hold and reconciliation | SETTLE-01 |
| DEC-10 | Dispute timelines, evidence, authority and outcome rules | DISPUTE-01 |
| DEC-11 | Support team roles and response targets | SUPPORT-01 |
| DEC-12 | Realtime chat provider and hosting capability | CHAT-01 |
| DEC-13 | Map/Places provider, pricing and location privacy | MAP-02 |
| DEC-14 | Referral rewards and subscription plan pricing | REFERRAL-01 / SUB-01 |
| DEC-15 | AI provider, permitted data, cost limits and human review | AI-01..AI-05 |
| DEC-17 | Company primary owner, property ownership schema, company booking snapshot, Business guard/session lifecycle and Flutter provider contract | COMPANY-WORKSPACE-01 |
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
| 2026-11-16 | PR #26 squash-merged to main as `e7cec8c57c68861c624bfee949fdf6d98bc93fc7`. PR-head CI run 43766964797 passed: SQLite + MySQL 8.4, 313 tests / 1,955 assertions per job, Composer/NPM audits, Pint and responsive dashboard Vite/TypeScript build. Main push CI was triggered separately. No production migration or deployment. |
| 2026-11-16 | Platform/Company hardening on main: fixed platform staff access guard tests; added Platform and Company membership access-version revocation checks, staff/company privacy boundaries and audit/settings UI; local SQLite full suite 349 / 2,295 passed at `8f7c54f`. After that run, the Tenant Contact backfill rollback was made provenance-aware and a rollback regression test was added (`afc781c` / `6074435`); latest tests must be rerun. CI retry `43875465186` still failed before runner allocation. DOC/31 v2.4 and companion docs refreshed; no Production migration/deploy. |
| 2026-11-17 | Kashier selected as RENTO's payment gateway after reviewing official Payment Sessions, Hosted Checkout, Flutter SDK, webhook, API-key, Live activation and refund documentation. Added DOC/34 payment integration design. Documentation only: no payment code, migrations, credentials, merchant activation, Live test or deployment. |
| 2026-11-17 | Added DOC/35 for the complete requested API scope; aligned DOC/09 API contract, DOC/18 field mapping, DOC/24 tracker, DOC/26 implementation plan and DOC/28 business decisions. Documentation-only updates; no application code, migrations, Flutter files or Production settings changed. |
| 2026-11-17 | Repository workflow instruction: all future implementation and documentation changes are committed directly to `main`; no feature branches/PRs unless explicitly requested. Guest property detail change landed directly on main at `bb0fd28`. Superseded PR #27 was closed. GitHub Actions run 44087615510 failed before any steps started; application tests did not execute. |

## 5. Business launch blockers — evidence required

These are not code-only tasks. They require documents, named owners, external verification or explicit business/legal approval.

| ID | Priority | Gate | Current evidence | Required before |
|---|---|---|---|---|
| LEGAL-01 | P0 | PDPL readiness | Application stores national ID, phone/email, student documents and activity data; no compliance evidence in repository | Limited public beta |
| LEGAL-02 | P0 | User age/legal capacity | Registration currently has no date-of-birth/age eligibility gate; Civil Code Article 44 sets full age at 21 | Rental/contract signing |
| LEGAL-03 | P0 | Contract and guardian rules | No approved rental contract/guardian workflow in code | Rental lifecycle |
| LEGAL-04 | P0 | Property authority | Admin moderation exists; ownership/authorization verification evidence workflow is not complete | Public property launch |
| LEGAL-05 | P0 | Consumer disclosures and platform role | Legal role (listing/lead facilitator vs broker/contracting/payment intermediary) is not formally approved | Terms, fees and launch |
| LEGAL-06 | P0 | Payment regulatory model | Kashier is selected, but RENTO's role in collecting/holding/transferring customer funds and the required legal/PSP model are not approved | Any in-platform collection or fund transfer |
| COMPANY-01 | P0 | Legal entity/tax setup | No company registration, activity, tax, invoicing or accountant sign-off evidence in repository | Commercial launch |
| OPS-01 | P0 | Production release | Current production commit and live environment have not been verified in this audit | Public launch |
| OPS-02 | P0 | Mail/OTP | .env.example defaults to MAIL_MAILER=log; live SMTP delivery is not evidenced | Account recovery/public beta |
| OPS-03 | P0 | Queue/FCM | Queue jobs and FCM sender exist; worker uptime and real-device delivery are not evidenced | Push-dependent flows |
| OPS-04 | P0 | Backup/restore | No current production backup/restore evidence in repository | Public launch |
| SUPPLY-01 | P0 | Verified supply | No current count of verified, available listings or signed owner participation | Geographic pilot |
| SUPPORT-01 | P0 | Support operations | No named support owner, service hours, response target or escalation rota documented | Public beta |
| GTM-01 | P1 | Go-to-market | No measured acquisition channel, marketing budget, campaign attribution or funnel baseline | Public launch |
| KPI-01 | P1 | Pilot scorecard | No agreed pilot targets for qualified listings, response rate, viewing conversion, booking conversion and complaint rate | Pilot exit |

### Age and contracting note

The official Egyptian Civil Code text published by the Egyptian Tax Authority states in Article 44 that the age of majority is 21 full Gregorian years. This must be reviewed by Egyptian counsel in the context of RENTO's specific user flows. Do not automatically block students from browsing or using non-contractual features. Define who may submit a request, who may sign the lease, whether a guardian/legal representative is required, and what identity/consent evidence can lawfully be collected. Source: [Egyptian Civil Code Law 131/1948 — ETA PDF](https://www.eta.gov.eg/sites/default/files/2024-10/law-131-1948.pdf).

### Current regulatory research references (not legal advice)

- [Egyptian Personal Data Protection Law No. 151/2020 and Executive Regulations 816/2025 — LegalIn research guide](https://legalin.law/en/our-knowledge/guide/personal-data-protection-law/)
- [Baker McKenzie — Egypt PDPL update, 7 October 2026](https://www.bakermckenzie.com/en/insight/publications/2026/10/egypt-personal-data-protection-law-update)
- [PDPC — Data Protection Officer categories (official guideline)](https://pdpc.gov.eg/assets/pdf-data/Guidelines/DPOC.pdf)
- [Central Bank of Egypt — PSO/PSP licensing rules](https://www.cbe.org.eg/en/payment-systems-and-services/payment-systems-and-services-oversight/psos-and-psps-licensing-rules)
- [Law 15/2004 — E-Signature; WIPO Lex text](https://wipolex-res.wipo.int/edocs/lexdocs/laws/en/eg/eg050en.html)
- [ITIDA — Digital Signature](https://itida.gov.eg/English/Pages/E-Signature.aspx)
- [Consumer Protection Law 181/2018 — UNEP legislation record](https://leap.unep.org/en/countries/eg/national-legislation/consumer-protection-law-no181-2018)
- [Law 164/2025 — certain existing lease relationships](https://www.eastlaws.com/legislation-full-text/en/egypt/law/04-08-2025/no-164?id=11498629&type=2)

The PDPL executive-regulation compliance grace period is reported by Egyptian legal sources as ending around 31 October to early November 2026, depending on date calculation/publication reference. As this tracker snapshot is 14 November 2026, treat the transition period as elapsed and obtain immediate counsel confirmation of the exact deadline, RENTO's controller/processor status, licensing/permit/DPO requirements, breach response, retention and cross-border transfer controls. Do not rely on this summary as legal advice.

CBE licensing rules govern entities operating payment systems or providing payment services. Prefer a duly licensed bank/PSP partner for collection and settlement; have counsel determine whether RENTO's planned role triggers any direct registration/licensing requirement. Do not hold or route customer funds until the model is approved.

### Gate status

No item above should be marked Done from a written plan alone. Required evidence includes signed legal advice/approval where relevant, registration documents, provider contracts, production test results, live inventory reports and named operational owners.


## 6. CI baseline update — MySQL 8.4

- PR [#21](https://github.com/mazensabry2712/Rento/pull/21) merged to main as `12e73bbe544c308e71ce19840aa78ff7dedf5c1d`.
- Workflow: [run #479](https://github.com/mazensabry2712/Rento/actions/runs/43644001049).
- SQLite job: **303 passed, 1,888 assertions**; Pint and TypeScript/Vite build passed.
- MySQL 8.4 job: migrations passed and **303 passed, 1,888 assertions**.
- First MySQL run exposed a test-only assumption that AUTO_INCREMENT starts at 1. The assertion in AdminFirebaseTest now checks the stored status instead of a fixed id.
- This verifies CI against MySQL 8.4. It does not replace a migration rehearsal against the exact Hostinger MySQL version, production backup/restore, or live end-to-end smoke tests.


## 7. Admin session security verification

- PR [#22](https://github.com/mazensabry2712/Rento/pull/22) merged to main as `4079d05afa6c6b7b9ae68586d53baeb1cd5efaf7`.
- Web logout now revokes all remaining personal access tokens named `rento-admin-dashboard` before invalidating the Laravel web session.
- Other tokens for the same administrator (for example, an unrelated API client token) are preserved.
- Regression test: `revokes administrator dashboard tokens on web logout but preserves unrelated API tokens`.
- CI [run #485](https://github.com/mazensabry2712/Rento/actions/runs/43644373003): SQLite **304 passed / 1,893 assertions**, MySQL 8.4 **304 passed / 1,893 assertions**, Pint and dashboard build passed.


## 8. CI supply-chain and runtime modernization

- PR [#23](https://github.com/mazensabry2712/Rento/pull/23) merged to main as `e4f19450bf10abca54d03238b1df8b7f5b359e0f`.
- Workflow uses `actions/checkout@v7` and `actions/setup-node@v7` with Node 24, replacing older Node 20-era action versions.
- Frontend dependencies install with `npm ci`, using the committed lockfile.
- CI runs `composer audit --locked` and `npm audit --audit-level=high`.
- [Workflow run #491](https://github.com/mazensabry2712/Rento/actions/runs/43644644251) passed both DB jobs: SQLite **304 tests / 1,893 assertions**, MySQL 8.4 **304 tests / 1,893 assertions**; Pint and TypeScript/Vite build passed; Composer reported no security advisories and NPM reported **0 vulnerabilities**.
- This is a point-in-time dependency scan and CI result. Continue regular audits and separately verify production PHP/MySQL/runtime configuration.


## 9. Deposit contract simplification — 2026-11-15

- Product/API contract reduced to required `deposit.amount` and optional `deposit.terms`.
- Added a dedicated `properties.deposit_amount` field to avoid reinterpreting legacy `deposit_value` data.
- Legacy configuration columns are retained; only deterministic property-level legacy amounts are backfilled. Per-person legacy settings require owner review.
- Added acceptance tests for required amount, optional terms, partial updates and immutable booking snapshots.
- Branch CI and Flutter client alignment are pending; do not mark the work Done until both are verified.


## 10. Company workspace follow-up — 2026-11-16

- Follow-up work continues directly on `main` after `efea25600390fbeed422e5373cae79bdd623c7e9`.
- Added first-class `Property::company()` and `Company::properties()` relationships.
- Public property search, index, detail and public photo queries now exclude company listings whose workspace is suspended or soft-deleted. Individual listings with no company association retain their prior visibility behavior.
- Property resources keep the current `owner` response shape for Flutter; company-managed listings display the company name and registered company contact phone instead of the internal Business Manager's personal phone.
- Search-card responses continue to hide phone and owner IDs. Detailed responses include the registered company contact phone.
- Added regression coverage in `tests/Feature/PropertySearchTest.php` for company representation and suspended-company visibility.
- The current Company and legacy Owner booking controllers both treat approved bookings as occupied capacity and mark a numeric-capacity property as `rented` when full. This is not a separate Rental lifecycle; confirm product meaning before changing.
- The follow-up must not be marked Done until the current main-push SQLite/MySQL CI is green. No Staging/Production migration or deployment was performed.


## 12. Company property dashboard completion slice — 2026-11-16

- The responsive company dashboard exposes property edit, photo management, availability and archive controls only when the current member has the corresponding delegated permission.
- Photo management uses authenticated requests for private image previews; private photo access remains scoped to the active company and `company.properties.view` (or explicit Platform Super Admin).
- Edit currently covers title, monthly rent, deposit amount/terms, rooms, bathrooms, district and notes. It is a safe subset of the broader property update API.
- Upload UI validates 6–30 selected images per upload; API validates the total property limit (30), image type and 5 MB file size.
- Photo deletion and edits send an already-submitted listing back to RENTO moderation.
- Archive is a soft delete. Existing individual Owner routes and payloads were not changed.
- CI must pass for this dashboard + docs push before acceptance. No staging/production migration or deployment has occurred.


### CI result — Company property dashboard
- Commit: `0d1ab975e1c10d10668b55a029859a763bdf1b02`.
- GitHub Actions: [run 43774846500](https://github.com/mazensabry2712/Rento/actions/runs/43774846500) — SQLite and MySQL 8.4 both passed.
- Each database job: **322 tests passed / 2,026 assertions**. Pint, Composer audit, NPM audit and Vite/TypeScript build also passed.
- A follow-up adds capability metadata to property/booking list responses so property/booking actions remain visible to delegated staff who do not have staff-list access. That follow-up requires its own CI run before acceptance.


## 13. Latest capability metadata verification — 2026-11-16

- Main head at verification: `4e0afc512895d2bd234a5ce2f3cc432196694c85`.
- CI: [run 43775285559](https://github.com/mazensabry2712/Rento/actions/runs/43775285559) — SQLite and MySQL 8.4 both passed **327 tests / 2,067 assertions** each.
- Composer audit, NPM audit, Pint and TypeScript/Vite build passed.
- New permission metadata tests prove a staff member with only property-view permission does not receive create/update/delete/submit capabilities, and a staff member with only booking-view permission does not receive booking-response capability.
- The same run also verifies the Admin activity search fixture after replacing a numeric query token with a unique text path token to avoid MySQL auto-increment ID collisions.
- No Staging/Production migration or deployment was performed.


## 14. Platform & Company control hardening — 2026-11-16

- Reviewed code baseline: `6074435d8959104e59ca0281766902904ccb9288`; all changes continue directly on `main`.
- Implemented MVP scope: central company management, three fixed Platform Staff roles, Platform Staff lifecycle, Company Staff delegation/status controls, membership version-bound tokens, Company Property and Booking workflows, tenant-contact permission isolation, company settings/audit, central platform audit, and capability-aware dashboards.
- The role model is intentionally bounded: there are no user-built Platform Roles, no broad Support/Finance/Property Moderator modules, and no employee invitation/forced-password-reset flow.
- Protected Admin/Company dashboard API calls send their scoped Bearer tokens only and omit browser web-session cookies; web login/session refresh/logout routes remain on the web-session + CSRF flow.
- Company staff permission updates now lock the target membership and commit the permission pivot and audit event in one DB transaction; actor delegation is rechecked in that transaction. Regression tests cover successful audited updates and denial of permission escalation.
- Company suspension/reactivation now increments every membership access version for that company in the same transaction as the status change/audit. Company login locks company rows before membership rows so it cannot mint a token from a version racing a suspension. A regression test verifies only the target company membership is invalidated and other active workspace access is preserved; it awaits rerun.
- The latest locally supplied full SQLite result before the last two migration-focused commits was **349 passed / 2,295 assertions** at `8f7c54f`. The targeted Admin/Platform Staff suite was **25 passed / 197 assertions** at the same commit.
- The later backfill migration now tracks only assignments it creates so rollback will not remove pre-existing manual grants. A regression test covers preserving prior grants and removing only backfilled grants. The rollback-specific test is restricted to transactional SQLite because MySQL DDL implicitly commits; MySQL rollback must be rehearsed on the disposable database described in DOC/32. Company staff permission update/audit atomicity and update-endpoint escalation tests were also added. All changes after `8f7c54f` require a fresh full test run.
- GitHub Actions workflow defines MySQL 8.4, but both jobs in run `43875465186` and the retry terminated with `runner_id=0` and no steps. No current MySQL pass is claimed.
- `composer validate`, `composer audit --locked` and `npm run build` passed at an earlier baseline `5942fec`; repeat against latest main.
- Production baseline remains `5e54049fc92ce52140c5ba58faf04344a12ab0f7` as last known in this review. No new migration, deploy or live mutation was run.
- Remaining release gates: rerun local complete suite after latest commits; obtain an actual MySQL 8.4 run; verify Composer/NPM audits, Pint and Vite build on the same SHA; rehearse all three migrations on a MySQL copy; verify Flutter contract on the actual client; execute browser E2E on Staging; create/restore backup and test rollback; then obtain a written Go/No-Go before Production. Detailed commands and acceptance criteria: [DOC/32 — Company & Platform Release Runbook](32-COMPANY-PLATFORM-RELEASE-RUNBOOK.md).


## 15. Kashier payment integration decision — 2026-11-17

- Provider decision: **Kashier approved**.
- Design: server-created Payment Sessions v3 with Hosted Checkout; Flutter receives only the RENTO payment reference and checkout hand-off, never provider secrets.
- Wallets are documented by Kashier. Fawry is identified in Kashier's Live method documentation but cannot be exercised in the hosted-checkout Sandbox; availability must be checked against the specific Live merchant configuration and verified with a low-value Live smoke transaction/refund.
- Webhook signature verification uses the environment-specific Payment API Key and the x-kashier-signature HMAC process; transaction status is read from data.status, and processing must be idempotent.
- Detailed design and proposed additive API contract: [DOC/34 — Kashier Payment Integration Design](34-KASHIER-PAYMENT-INTEGRATION-DESIGN.md).
- Remaining gates: merchant credentials/activation, actual enabled methods, payable product/pricing and payer decisions, deposit custody/refund policy, legal payment role, webhook registration, Flutter E2E and Staging verification.
- No payment source code, database migration, credentials, Production configuration or customer collection was changed as part of this decision record.


## 16. Requested API scope added 2026-11-17
**Specification:** [DOC/35 — Requested API Scope & Acceptance](35-REQUESTED-API-SCOPE-AND-ACCEPTANCE.md). The statuses below reflect the reviewed code/doc baseline, not a completed implementation.

| ID | Priority | Feature | Current status | Dependency / guard |
|---|---|---|---|---|
| GUEST-DETAIL-01 | P0 | Guest property detail with private-field filtering | Implemented on main; owner locally ran 354 tests / 2,357 assertions at 90d6580 before the current feature batch | Guest sees safe details; exact address and private contact remain hidden |
| AUTH-GOOGLE-01 | P1 | Google ID-token sign-in | Partial — main has RS256 signature/JWK-certificate verification, Google subject linking and approved-account token flow; no client/device E2E | Requires GOOGLE_CLIENT_ID, Flutter ID-token flow and user-side checks |
| PROFILE-COMPLETE-01 | P1 | Post-Google profile completion | Partial — one-use hashed onboarding grant and role-specific profile/document validation are implemented; no Flutter handoff/E2E | Account remains pending admin approval; Google token does not bypass approval |
| IDENTITY-OWNER-01 | P1 | Owner identity document upload/review | Partial — private Student/Owner/Broker ID-card upload, protected storage with server SHA-256 metadata, Admin queue/download/approve/reject APIs and dedicated `/admin/identity-documents` screen with filters/details/review actions | Approve retention/privacy policy and access-audit requirements; connect Flutter upload/retry UX and verify browser/API/build/migration behavior |
| STUDENT-EDU-01 | P1 | University + academic year + faculty mapping | Partial — additive university/academic_year fields, lookups, registration and profile updates added | College/university catalogue is currently seeded launch data; expand/approve full catalogue |
| STUDENT-SMOKING-01 | P2 | Optional student smoking status | Source implemented on main: nullable `student_profiles.smoking_status` with `smoker` / `non_smoker`; accepted during standard registration, Google profile completion and profile updates; returned only to the profile owner | Run additive migration, focused/full tests, Pint and CI; add the Student profile selector in Flutter. Future roommate matching must require an explicit sharing choice before disclosure |
| PROFILE-CONTACT-01 | P1 | Optional parent and secondary numbers | Partial — guardian_phone and secondary_phone supported in registration/profile; response privacy is owner-only | Phone-package Composer changes are still local pending main lockfile sync |
| RELIGION-01 | P0 blocked | Student religion and listing religion preference | Decision required | Sensitive personal data; legal/privacy clearance before collection |
| DEPOSIT-RULE-01 | P1 | Deposit defaults to one applicable month of rent | Partial — migration backfills legacy null deposits; default follows property/selected room or bed rent; explicit offer snapshots retained | Needs policy confirmation for multi-bed offer semantics and regression verification |
| ROOM-INVENTORY-01 | P1 | Per-room attributes/pricing/beds | Partial — room CRUD, pricing unit room/bed, features, bed capacity and booking snapshots implemented | Requires owner/Flutter UI and concurrency/legacy regression verification |
| ROOM-MEDIA-01 | P1 | Multiple images per room/space | Partial — uploads accept room_id and space_label; multiple photos retain existing routes | Requires UI for photo grouping and upload validation run |
| COMMISSION-V1-01 | P1 blocked | Student EGP 50 after 50% discount | Existing commission preview/settings are not an implemented payment obligation | Confirm final amount, reference price, payer, trigger and refunds (BDQ-35) |
| COMMISSION-V2-01 | P2 blocked | Student 25%, Owner 25%, Broker 15–20% with negotiation/review | Partial — versioned policy, broker submit/API review, `/admin/broker-offers` approve/reject workflow, and in-app/optional FCM notifications after the Admin decision are implemented | No approved financial basis/payer/trigger or ledger/settlement/collection; approval is case-specific and non-payable; release-two model remains inactive |
| GENDER-MATCH-01 | P1 | Prevent cross-gender housing requests | Partial — student discovery filtering and server-side booking/approval checks compare gender with boys/girls listing | Requires full integration/negative-case verification |
| PROPERTY-LOCATION-01 | P1 | Required governorate, district, detailed address and floor | Partial — governorate/city/district validated; detailed address and floor enforced before submit; guest exact location stays private | Requires client-side required fields and owner workflow verification |
| OWNER-DASH-01 | P1 | Combined My Listings + Statistics screen data | Partial — dashboard summary, two-tab metadata, counts, filters, occupancy and hide/restore API added | Flutter screen integration pending; accepted bookings are not rental check-ins |
| SUPPORT-01 | P1 | Support WhatsApp + form/tickets | Partial — public guest/authenticated ticket submission; category/priority/assignment/status/reply; private attachments; scoped downloads; dedicated Admin inbox and assignee lookup are implemented on main | Flutter support screens, service owner, working hours/SLA/escalations, operational abuse review, approved WhatsApp values and contact display checks remain pending |
| SOCIAL-CONTACT-01 | P1 | Public WhatsApp/TikTok/Facebook/Instagram/email settings | Partial — Admin GET/PUT settings API, dedicated `/admin/contact-settings` screen with preview, environment fallback and public GET `/api/v1/contact` are implemented | Enter the approved production WhatsApp/social/email values and verify public display in Flutter/browser; no build/API verification or deployment has been run |
| PAYMENT-KASHIER-01 | P1 blocked | Wallet/Fawry checkout through Kashier | Partial — hosted sessions, merchant method allow-list, server-side status lookup, signed webhook, Admin payment inspection API and read-only `/admin/payments` monitor are implemented | Disabled by default; merchant credentials, Live Fawry entitlement, approved payer/base/trigger/refund/custody policy and Flutter handoff remain pending; no collection/refund controls were added to the monitor |
| REGRESSION-REQUESTED-01 | P0 | Regression protection for all existing API behavior | Required before every phase | SQLite + MySQL 8.4 CI, Flutter contract checks and Staging evidence |

### Required acceptance rules for this scope
- Do not alter existing booking, property moderation, company workspace or authentication semantics while adding the features.
- Guest detail responses must not leak private contact/address/identity data.
- Google sign-in must not bypass verification, role restrictions, account approval or profile completion.
- Room/bed inventory must prevent duplicate last-bed allocation under concurrent requests.
- Deposit and commission values must be calculated from trusted server-side policy snapshots.
- Owner statistics must reconcile with the filtered listings and booking data.
- Private files and support attachments must enforce ownership and staff authorization.
- Kashier payment status must be finalized only from a valid webhook or server-side provider verification.
- No religion field or religious preference is released without a legal/privacy approval record.



## 17. Current implementation batch — 2026-11-17

The following additive backend work was committed directly to main after the previous scope baseline:

- Google ID-token verification with RS256 signature and issuer/audience/expiry/verified-email checks; one-use onboarding grants and explicit Google linking.
- Student university/academic-year fields and lookups; optional guardian and secondary phone fields with owner-only response visibility.
- Private identity-card uploads for student/owner/broker, plus admin review/download routes.
- Default deposit backfill and selected room/bed rent deposit snapshots; explicit deposit offers retained.
- Room inventory CRUD, room/bed pricing, room features, multi-bed snapshots, room photo links and room/space labels.
- Gender-specific discovery and server-side booking/approval checks; required detailed address/floor before property submission.
- Owner dashboard counts/filters, manual hide/restore, occupancy ratio and existing listing response.
- Public contact config, public support form, admin ticket workflow and broker commission offer review.
- Kashier hosted checkout creation, method entitlement lookup, payment status lookup, signed/idempotent webhook processing and admin payment inspection.
- Commission policy endpoint for version 1 and inactive version 2 rules.

**Verification status:** per owner instruction, no tests, Pint, migrations or builds were run for this batch. The 354/2,357 local test result predates these changes and is not evidence for the current head. Do not mark these rows Done until the owner runs requested tests and records SQLite/MySQL/Flutter checks.

**Operational/product blockers:** Flutter guest-action continuation and new screens; GOOGLE_CLIENT_ID; merchant Kashier credentials, webhook registration and confirmed Fawry Live entitlement; actual social/WhatsApp contact details; legal/privacy approval for religion (still intentionally excluded); agreed version-2 commission/financial rules; verification of Composer dependency changes currently present only in the owner's local working tree; actual public contact links must be entered in Admin settings.

**Deployment:** none. No Hostinger deployment, Production migration or Production configuration was performed.


**Post-batch hardening on main:** room inventory now updates total capacity and availability using occupied beds (not booking-row counts); property discovery capacity uses occupied bed sums; full address and floor are required when creating a listing; direct public photo access also enforces student-housing audience matching. These commits are part of the same untested-by-request feature batch.


**Latest hardening appended after the feature batch:** pending accounts with a rejected identity/student document can now obtain a 30-minute token restricted to the applicable upload ability; document upload endpoints accept that token but no other pending-account APIs. Student housing booking approval fails closed for non-Student/missing-gender requesters. Deleting the last room from a room-based property is blocked. Admin-managed WhatsApp accepts either a number or HTTPS URL and the public endpoint returns a `wa.me` link.

**Kashier verification:** current official docs confirm Hosted Checkout v3, URL-encoded `merchantRedirect`, GET payment-session verification at `/v3/payment/sessions/{sessionId}/payment`, merchant payment-method entitlement lookup and webhook event/signature rules. Fawry remains a Live-account entitlement check; do not treat Sandbox as proof. No tests, Pint, migrations, builds or deploys were run for this batch as requested.

 

**Company workspace completion added to main:** workspace-scoped room GET/POST/PATCH/DELETE routes now use existing company view/update permissions, re-check active membership within the mutation transaction, and write audit log events. Company room media can be uploaded using the company photo endpoint with `room_id` and `space_label`, and the room must belong to the exact company property. Company property update guards room-derived rent/capacity/room-count values.

**Concurrency and eligibility hardening:** owner/admin availability changes now lock the property and check room-aware remaining beds. New bookings also verify the company workspace is active. Property type cannot change while pending or approved booking requests exist. Public capacity filters use active room inventory, and room-based listings with every room inactive do not get treated as unlimited legacy capacity.

**Verification status remains unchanged:** no Tests, Pint, builds, migrations, staging or deployment were run for this batch at the owner's request.

 

**Room lifecycle follow-up:** adding a new room remains available on already room-based properties even after bookings exist. The initial legacy-to-room conversion stays blocked when legacy booking history exists. A room with booking history cannot be deleted; linked photos must be deleted first; the final room cannot be deleted. Public property media hides inactive-room photos and direct public photo URLs reject them.


**Rate-limit hardening:** public property photo access is capped at 120/minute; owner/company property photo uploads at 10/minute; owner/company room mutations at 30/minute. Existing identity/student document uploads remain capped at 5/minute.


**Latest follow-up:** Favorites now honor active company status and Student gender audience, eager-load company/room data and the viewer's approved-booking flag. Google onboarding common required fields are separated from role-specific profile requirements. Approved identity/student verification documents cannot be re-opened by normal upload; rejected documents remain re-submittable only through their restricted token flow. Admin user lists now include student profile data.

 

**Public visibility follow-up:** `include_rented=true` now bypasses both the available-status and remaining-capacity scopes, while explicit capacity bounds remain active. Hidden owner listings disappear from the Favorites list and cannot be newly saved; prior favorite rows remain for later restoration. Property managers cannot favorite their own listings.

 

**Pending-account notification path:** normal registration and Google profile completion now accept optional FCM device tokens, so Admin document/account decisions can generate in-app and FCM notifications before the user obtains a full approved-account token. Added event types for identity/student verification approval/rejection and account approval/blocking. Device registration remains optional and does not grant application access.

 

**Pending rejection UX:** restricted login now returns `rejection_reasons` keyed by the rejected upload field, in addition to the upload ability list. Flutter can display why each document was rejected even when FCM is unavailable. FCM token registration is supported during normal registration as well as Google onboarding/login.

 

**Room/Google follow-up:** owner and company room APIs now reject deactivation while pending or approved booking requests exist. Google onboarding start now explicitly returns `fcm_token_must_be_sent_on_complete` when the initial request contained a token; Flutter must resend it on profile completion for new accounts.

 

**FCM retry-path fix:** email/password and linked-Google login now register an optional device FCM token even when the account is pending and the response is a restricted document re-submission token. This closes the notification gap for users who did not send the token during initial registration.


**Latest privacy/migration hardening:** property detail no longer exposes owner/company phones to every authenticated visitor. Contact is shown only to the listing manager, Admin, approved booking requester, or authorized matching company workspace staff; Favorites retain the approved name-and-phone rule. Legacy deposit offer backfill now uses an explicit amount differing from rent; terms-only records preserve the default rent amount and optional terms.


**Support follow-up:** replies and status changes to a registered user's support ticket now generate in-app notifications and queued FCM through the existing dispatcher. Guest support requests remain admin-managed without a recipient account.


## 18. Support ticket workflow extension — 2026-11-17

Added a migration for support ticket category/priority and private attachment metadata, a separate attachment model, guest/authenticated upload handling, owner/admin-scoped private download endpoints, Admin filters and triage fields (category, priority, assignment, reply and status). The existing public ticket submission URI and registered-user notification behavior remain unchanged. Source only: no tests, migration run, Pint, build, CI, Flutter/Admin UI E2E or deployment was performed. Support is now Partial rather than Not started; the remaining operational and UI gates are listed in the Partial table.


## 19. Admin Support Inbox — 2026-11-17

Added `GET /api/v1/admin/support-tickets/assignees`, restricted to approved legacy Admin accounts, plus the dedicated `/admin/support-tickets` dashboard page. The page has status/category/priority/search filters, pagination, ticket detail/contact display, private attachment download, and a form to update category/priority/status, assign an approved Admin and reply. The navigation item is visible within the existing Admin-only menu boundary. Existing API endpoints and ticket payload envelopes remain additive. No migrations, tests, Pint, Vite build, CI, browser E2E, staging or production deployment were run at the owner's request.


## 20. Admin Identity Document Review — 2026-11-17

Added a dedicated `/admin/identity-documents` page to the legacy Admin dashboard. The screen filters Student/Owner/Broker ID cards by status and role, searches user identity/contact fields, displays the document metadata and student academic fields where applicable, privately downloads the file, and supports Admin approval or rejection with a reason. Identity review remains separate from student enrollment verification and account activation. No tests, Pint, Vite build, migrations, CI, browser E2E or deployment were run at the owner's request. Remaining gates are retention/privacy policy decisions, Flutter upload/retry integration and verification.


## 21. Admin Public Contact Settings — 2026-11-17

Added `/admin/contact-settings` as a separate Admin page over the existing `GET/PUT /api/v1/admin/contact-settings` APIs. It manages WhatsApp phone/HTTPS URL, support email and Facebook/Instagram/TikTok HTTPS links, shows a public-link preview, and can clear a value by saving it blank. The public `/api/v1/contact` contract remains unchanged. No tests, Pint, Vite build, CI, browser E2E, staging or production deployment were run at the owner's request. Actual approved public contact values and client display verification remain pending.


## 22. Kashier Payment Monitor and Broker Offer Review — 2026-11-17

Added the read-only `/admin/payments` screen over the existing Admin payment index/detail APIs. It filters by status/date, lists RENTO payments and opens an allowlisted detail view with payment/provider references, user/booking context and safe webhook-event metadata. It has no create/collect/refund/retry actions and does not show raw webhook payloads, signatures or credentials. Added `/admin/broker-offers` over the existing Admin broker-offer endpoints; it supports status filters, broker/property/terms review, approval for the reviewed case or rejection with a reason. Offer approval does not create a payable ledger entry or payment. Postman now includes payment monitor and broker offer review folders. No tests, Pint, Vite build, migrations, CI, browser E2E, staging or production deployment were run at the owner's request. Kashier collection and release-two commissions remain blocked by the financial/legal/merchant decisions listed in DOC/28 and DOC/34.


## 23. Broker offer decision notifications — 2026-11-17

The Admin broker-offer review API now notifies the broker after the decision transaction commits. Approval emits `broker_commission_offer_approved`; rejection emits `broker_commission_offer_rejected` with the recorded reason. Notifications use the existing NotificationDispatcher; in-app storage is immediate and FCM is queued only when configured. Added Postman steps 01–06 to submit two separate offers, approve one, reject the other and verify both broker notifications. This change does not create a ledger entry, payable debt or collection. No tests/CI/build/browser verification were run at the owner's instruction.


## 24. SHA-256 checksums for private document uploads — 2026-11-17

Added nullable `checksum_sha256` metadata to `user_documents` and `support_ticket_attachments`. Standard registration, Google onboarding, approved-account identity/student resubmission and support-ticket upload paths calculate SHA-256 from the uploaded temporary file before saving its private storage record. Authorized Admin identity-review, student-verification and support-ticket APIs expose the checksum; user-facing ticket payloads do not. Historical rows remain nullable and are not read or rewritten by the migration. Postman validates the 64-character hexadecimal format when a checksum exists while allowing legacy nulls. This metadata does not replace malware scanning or an approved document-retention policy. No migration, tests, Pint, build, CI, staging or production deployment was run at the owner's request.


## 25. Admin display of private upload checksums — 2026-11-17

The dedicated identity-card review page, the existing student-enrollment review modal and the support ticket Admin details view now show the stored SHA-256 checksum to authorized Admin reviewers. New uploads populate it from the original temporary upload; legacy records with null checksums are identified as historical. User-facing support responses remain unchanged and do not reveal checksums. This UI metadata addition was source-committed only; no build, tests, migration, CI or deployment was run.


### Rental lifecycle phase 1 — 2026-11-17

Added a separate rentals table and model without changing Booking status semantics. An approved Booking is eligible for one Rental proposal. The individual Owner/Broker or authorized company booking staff creates the proposal with a required start date and optional end date; the renter must confirm or decline. An unconfirmed proposal can be cancelled by its owner/company manager. Tenant, owner, company and Admin reads are scoped to their relationship/workspace. Rent and deposit are copied from the immutable Booking snapshots; this phase does not collect rent/deposit, create commission debt, or create payment/ledger entries.

**Still partial:** confirmed Rental is not yet an actual checked-in residence. CHECKIN-01 and CHECKOUT-01 must supply the physical handover, activation, completion and inspection transitions. Cancellation after renter confirmation, minimum/maximum duration and contract/legal policy remain open. Automated tests were added but were not run by the assistant; owner-local and MySQL 8.4/CI verification remain required.


### Rental check-in/check-out phase 2 — 2026-11-17

Added mutually confirmed handover records for check-in and check-out. The API stores structured condition checklists, optional meter readings, notes, disputes, confirmation evidence and private photo attachments with SHA-256. Either rental party can submit; only the opposite rental party can confirm or dispute. The original submitter may revise a disputed record. Company staff act only within the matching active workspace and booking-response permission; another company employee cannot confirm a handover submitted by the same company side.

Check-in confirmation transitions Rental from confirmed to active. Check-out confirmation transitions active to completed, stamps checked_out_at, and recalculates property availability. Historical Booking status remains approved. Capacity, room availability and public search filters exclude an occupancy-released booking while Admin/owner accepted-booking history remains intact.

**Verification pending:** feature tests were added for both parties, disputes/revisions, private photo access, Company Workspace party isolation and capacity reuse. They have not yet been run by the owner on this commit. MySQL 8.4/CI, Pint, Flutter UI/device E2E, staging and production remain unverified. The new 2026_11_17_230000_add_booking_occupancy_release_marker migration must run before using confirmed checkout.


### Viewing appointments API — 2026-11-17

Added owner-defined future viewing slots, public availability lookup, Student/Tenant appointment requests, owner approval/rejection/cancellation/completion, requester cancellation, owner-approved rescheduling, slot conflict prevention, one active viewing per requester/property, company workspace endpoints using existing booking view/respond permissions, notifications, and an Admin read-only appointment queue endpoint. The initial workflow deliberately uses explicitly created slot windows rather than assuming opening hours or fixed durations.

**Verification and remaining scope:** new migrations and feature tests are committed but have not yet been run locally by the owner. Pint, SQLite/MySQL 8.4 CI and API/Postman verification remain pending. Flutter viewing screens/device E2E are not implemented. Working hours, advance notice, automatic schedules, cancellation cutoffs and no-show policy remain product decisions. No Production deployment was performed.


## 26. Google Sign-In onboarding hardening — 2026-11-18

- Added `tests/Feature/GoogleAuthenticationTest.php` for unconfigured service behavior, one-time hashed onboarding tokens, prevention of automatic email-based linking, existing linked-account sign-in, pending tenant profile completion without a full token, one-time/expiry enforcement, student document requirements, and matching-email linking.
- Corrected the Google completion response message: Tenant onboarding no longer says an identity document is awaiting review when that role does not submit one.
- Expanded DOC/09 with the exact Flutter contract for ID token vs access token, `serverClientId`, onboarding token handling, multipart document uploads, FCM token carry-forward, pending-account behavior and error codes.
- Commits: `0275f1952c88a07da6e5d18f31d9ad40ba0f75d1` (response-message fix), `33260de435edb8d9d0e7d1b5634020eca111b634` (API contract), `a5bec44a93d6c0eb80daf0fe278e4faac2066f3e` (feature tests).
- Verification: GitHub Actions runs `44273807789`, `44274311098` and `44274743624`, including rerun attempts 2, failed before runner allocation (`runner_id=0`, `steps=[]`) for both SQLite and MySQL jobs. No Google test has yet executed in CI. Do not mark Google Sign-In Done.
- Production blocker: Hostinger currently reports `services.google.client_id` missing. The real Web OAuth Client ID must be supplied from the owner's Google Cloud/Firebase project; never substitute a placeholder or commit a secret. Flutter Android OAuth client/SHA configuration and real-device E2E remain pending.

## 27. Room seat booking and whole-room discount — 2026-11-20

Merged to `main` in PR #29 at `74f11031b28e9991c0f166910ac407c77c8db70e` (`Add seat-level room booking and whole-room discounts`).

Implemented in source:
- Physical selectable beds are stored in `property_room_beds`; exact booking-to-bed assignments are stored in `booking_room_beds`.
- Room owners can configure `whole_room_discount_percent` (0–100) for rooms priced per bed.
- Booking requests can send `booking_mode=bed` with `bed_ids[]`, or `booking_mode=whole_room` to reserve every active bed.
- Pending and approved bookings reserve their selected beds; rejected/cancelled/occupancy-released bookings no longer reserve them.
- Whole-room rent is calculated and snapshotted by the server. `pricing_unit=room` remains a full-room price with no percentage discount.
- Legacy clients that omit the new fields retain the `beds_count` automatic-allocation path.
- Student housing audience checks remain server-enforced.
- Added `tests/Feature/RoomSeatBookingTest.php`; test source exists but has not been executed successfully in the current environment.

**Status: Partial — operational check pending.** The merge commit is on GitHub `main`; no current-head CI run was returned for this commit, and no local Pest/Pint/build run has been reported. The new migration `2026_11_20_000002_add_room_seat_booking_and_full_room_discount.php` has not been run on Production. Do not release or use the new contract on Production until local migration/tests, MySQL verification, a fresh Production backup, deployment and post-deploy checks are completed.

**Related documentation refreshed:** DOC/08, DOC/09, DOC/15 and DOC/18.


## 28. Company and Owner dashboard UI delivery — 2026-11-20

Main source baseline: d4bb0272d154001f3923cc443eb1069bf81bfca4.

- Company Workspace now includes the home dashboard, rooms/beds, viewings and Rental/handover modules alongside the existing Staff, Properties, Bookings, Settings and Audit pages.
- Fixed Company room listing to eager-load beds and reservation aggregates; added a Feature regression test.
- Added an individual Owner/Broker web portal at /owner, including authentication via existing API, property CRUD basics/media, room inventory, bookings, viewings and Rental/handover workflows.
- Added tests/Feature/OwnerDashboardWebTest.php for the Owner web shell and login path.
- Admin remains the existing separate /admin application.
- Company/Owner finance ledger, collection/refund/settlement operations and direct chat remain unimplemented; no mock UI was added.
- Verification: latest Actions run 44687045322 reported failed jobs with no steps (steps=null). This gives no test/build evidence. Local Vite/Pest/Pint/MySQL and browser verification remain pending; no Production deployment or migration execution was performed.
