# RENTO — Launch Readiness & Go/No-Go Assessment

**Assessment date:** 2026-11-16  
**Reviewed code baseline:** `22c52215310dee1fb56cc43514ed677dd2613872`  
**Scope:** Backend API + Admin Dashboard + business operations. Flutter is an existing client and must be protected from breaking API changes.

> **Decision today: NO-GO for broad commercial launch.** A controlled, limited pilot may be considered only after the P0 gates below have named owners and sufficient evidence. This is an engineering/business readiness assessment, not legal, tax, investment or financial advice.

## 1. Executive decision

RENTO has a substantial Laravel 13 API and Admin foundation, and main now includes the Company/Platform control MVP: central company lifecycle, limited Platform Staff roles, delegated Company Staff, company properties/bookings, tenant-contact permission isolation, company settings/audit and membership token revocation. The most recent full local SQLite result supplied by the project owner was 349 tests / 2,295 assertions at commit `8f7c54f`; it preceded the latest rollback-safe backfill migration, atomic Company Staff permission update change, Bearer-only dashboard transport and their regression tests, which still require a fresh run. The latest added checks also cover Company suspend/reactivate invalidation and multi-company token isolation. Recent GitHub Actions attempts could not allocate a Runner (`runner_id=0`, `steps=[]`), so there is no latest CI or MySQL 8.4 result. This remains code/local-test evidence, not production, Flutter-device, Staging, legal or market validation.

That evidence does **not** prove that production is deployed to the same commit, external services are configured, real-device push works, customer support is staffed, listings are verified, customer contracts are approved, or the business can lawfully collect and settle funds.

### Readiness rating (indicative, not a measured KPI)

| Dimension | Assessment | Why |
|---|---:|---|
| Backend/Admin code foundation | 7/10 | Many product workflows and tests exist; full E2E/runtime proof remains outstanding |
| Production/operations | 4/10 | Current production commit, SMTP, workers, restore, monitoring and smoke-test evidence are not present in this repository review |
| Financial operations | 2/10 | Deposit/commission configuration and snapshots exist; collection, refunds, reconciliations and owner payouts do not |
| Trust & safety | 4/10 | Admin moderation, student verification and reports exist; owner authority verification and dispute operations need completion |
| Legal/compliance readiness | Not verified / launch blocker | No counsel sign-off, PDPC status, approved terms, entity/tax evidence or contract review in repository |
| Market/supply readiness | Not verified / launch blocker | No current verified inventory/owner pipeline/consumer demand evidence supplied |
| Marketing/unit economics | Not verified | No approved CAC budget, channel attribution, conversion baseline or sustainable monetization decision supplied |

These scores are judgmental summaries of known evidence and must not be presented as audited facts.

## 2. Launch options

| Launch type | Decision | Conditions |
|---|---|---|
| Demo / investor presentation | GO with caveats | Use test/demo accounts and clearly label any non-production flows |
| Closed pilot with invited users | CONDITIONAL GO | Resolve legal/privacy/age rules, verify supply, test production-like flows, staff support and avoid unapproved fund handling |
| Open public beta | NO-GO today | Requires all P0 technical, privacy, safety and operational gates |
| Broad commercial launch with payments/contracts | NO-GO today | Requires signed legal/business approvals, rental lifecycle, verified contracts and finance infrastructure |

## 3. P0 launch gates

### A. Legal entity and service role
- [ ] Confirm the contracting legal entity and its permitted commercial activities.
- [ ] Determine whether RENTO is a listing/lead platform, broker/intermediary, rental contracting facilitator or payment intermediary; the actual service terms and conduct must match the classification.
- [ ] Confirm commercial registration, tax registration, invoicing/receipt and applicable tax treatment with Egyptian counsel/accountant.
- [ ] Approve Arabic terms of use, privacy notice, listing rules, fee disclosures, complaint policy and liability allocation.
- [ ] Define owner/broker mandate evidence and disclose when a listing is published by a broker rather than the property owner.

**Why blocked:** No signed entity, tax, legal-structure or platform-role evidence has been supplied.

### B. Personal data protection
RENTO processes national IDs, names, phone numbers, email addresses, student verification documents, device tokens and operational logs.

- [ ] Obtain an Egyptian PDPL applicability and gap assessment.
- [ ] Identify controller/processor roles and all processors/sub-processors (hosting, email, analytics, push, storage and AI if used).
- [ ] Confirm required PDPC license/permits/accreditation and DPO requirements.
- [ ] Document lawful processing bases, notices/consents, purpose limits, retention/deletion periods and data-subject request handling.
- [ ] Confirm server/storage locations and any cross-border transfers and obtain required approvals/contractual safeguards.
- [ ] Define a breach triage/reporting procedure and incident contact.
- [ ] Review encryption, access control, private files, logs, backups and staff access.
- [ ] Publish privacy documentation matching actual system behavior.

**Regulatory research snapshot:** Law 151/2020 and Executive Regulations 816/2025 are in force. Legal sources report the one-year reconciliation period as expiring around 31 October to early November 2026, depending on publication/date calculation. This assessment is dated 14 November 2026; treat the period as elapsed and ask counsel to confirm the exact legal calculation and all applicable obligations. Sources: [Baker McKenzie, 7 Oct 2026](https://www.bakermckenzie.com/en/insight/publications/2026/10/egypt-personal-data-protection-law-update), [LegalIn guide reviewed 30 Oct 2026](https://legalin.law/en/our-knowledge/guide/personal-data-protection-law/), and [PDPC DPO categories](https://pdpc.gov.eg/assets/pdf-data/Guidelines/DPOC.pdf).

### C. User age and contracting capacity
- [ ] Decide the age requirement separately for browsing, registering, requesting contact/viewing, booking and signing a binding lease.
- [ ] Define guardian/legal-representative participation and evidence where required.
- [ ] Decide minimum data needed to verify eligibility; do not add date of birth/national ID processing without privacy review.
- [ ] Align Flutter fields, API validation, Admin review and support procedures.

**Legal research:** Article 44 of Egyptian Civil Code Law 131/1948 states full age at 21 full Gregorian years. This requires counsel to determine the legal effect on RENTO's specific flows; it does not automatically mean every student under 21 must be barred from browsing. [ETA official Civil Code PDF](https://www.eta.gov.eg/sites/default/files/2024-10/law-131-1948.pdf).

### D. Owner and property verification
- [ ] Require proof of ownership or a legally sufficient authorization/mandate for every public listing.
- [ ] Validate owner identity against the submitted authority evidence.
- [ ] Define acceptable document types, expiration, reviewer checklist and rejection reasons.
- [ ] Provide a verified/unverified distinction that customers can understand.
- [ ] Keep documents private and log each reviewer decision.
- [ ] Define re-verification triggers and fraud escalation.

### E. Customer protection and contract operations
- [ ] Define RENTO's responsibility before, during and after lead facilitation.
- [ ] Approve a written rental contract template per supported rental type.
- [ ] Define rent amount, duration, due dates, increases, deposit amount/basis, refund timing, utility obligations, handover, damage evidence, early termination and dispute handling.
- [ ] Review whether electronic acceptance is legally sufficient for the intended contract and whether a regulated digital-signature provider is needed.
- [ ] Define the process for complaints, no-show, misleading listing, owner/tenant misconduct and takedown.
- [ ] Ensure listing price, deposit, fees, availability and broker role are disclosed accurately.

Consumer Protection Law 181/2018 and E-Signature Law 15/2004 may be relevant depending on RENTO's actual role and contract flow. Have counsel assess the application rather than assuming the platform is either fully exempt or directly subject to every supplier rule. References: [Law 181/2018](https://leap.unep.org/en/countries/eg/national-legislation/consumer-protection-law-no181-2018), [Law 15/2004](https://wipolex-res.wipo.int/edocs/lexdocs/laws/en/eg/eg050en.html), [ITIDA digital signature](https://itida.gov.eg/English/Pages/E-Signature.aspx).

### F. Payments and deposits
- [ ] Decide whether all money is paid directly between parties or through RENTO's licensed payment partner.
- [x] Payment gateway provider selected: Kashier. This does not by itself approve the RENTO fund-custody or payment-intermediary model.
- [ ] Confirm RENTO's Kashier merchant account is Live-active and that the required wallet methods and Fawry are enabled in the actual merchant configuration.
- [ ] Confirm the Kashier integration/contract is suitable for the intended payment flow and obtain legal advice on whether the RENTO model itself requires any CBE license/registration.
- [ ] Define who holds the deposit, who refunds it, what deductions are allowed and how disputes are handled.
- [ ] Define RENTO commission, payer, trigger, fee display, tax and refund interactions.
- [ ] Do not accept, hold, pool or transfer customer funds before this model is approved.
- [ ] Build and test payment ledger, idempotent webhooks, reconciliation, refunds and owner settlements before claiming in-app payment is available.

The CBE publishes licensing rules for payment system operators and payment service providers under Law 194/2020. A licensed partner may be appropriate, but counsel must assess RENTO's specific model. [CBE PSO/PSP Licensing Rules](https://www.cbe.org.eg/en/payment-systems-and-services/payment-systems-and-services-oversight/psos-and-psps-licensing-rules).

### G. Production operations
- [ ] Confirm production Hostinger branch/commit equals the reviewed release commit.
- [ ] Confirm web and CLI PHP versions/extensions and MySQL version.
- [ ] Confirm HTTPS, APP_DEBUG=false, APP_KEY, APP_URL, secure cookies and trusted proxy settings.
- [ ] Configure real SMTP and verify OTP delivery, throttling and recovery.
- [ ] Configure/supervise database Queue Worker and failed-job alert/retry process.
- [ ] Configure Firebase credentials securely and send a test to a real registered device.
- [ ] Confirm public/private storage behavior and unauthorized download denial.
- [ ] Create production DB/files backup and complete a restore drill.
- [ ] Add error monitoring, uptime checks, disk/DB/queue alerts and incident contacts.
- [ ] Run end-to-end smoke tests on production after deployment and keep rollback commit/instructions.

**Repository evidence:** .env.example defaults to MAIL_MAILER=log; queue defaults to database; Firebase sender and queue jobs are implemented, but no live credential/worker/device evidence is checked into the repo. Never store secrets in Git. Do not run destructive migrations or cleanup commands against production data.

## 4. P1 pilot and go-to-market gates

### Supply
- [ ] Choose the exact pilot neighborhoods/universities and coverage area.
- [ ] Recruit owners and brokers with written onboarding/authority checks.
- [ ] Build a count of real, available listings by area, type, price band and occupancy.
- [ ] Confirm photos, price, deposit, floor, elevator, location and availability with listing owner.
- [ ] Set listing freshness/expiry and re-confirm availability.
- [ ] Assign staff to call or message owners and verify lead response time.

### Demand
- [ ] Interview students and tenants from each pilot university/area.
- [ ] Establish top needs: price, commute, gender/housing type, capacity, deposit and safety.
- [ ] Prepare waitlist or invite funnel and track source.
- [ ] Test onboarding and search with representative real users.

### Operations/support
- [ ] Assign named owner for support and moderation.
- [ ] Publish business hours and response target.
- [ ] Create support channels (phone/WhatsApp/email) and record consent/communications.
- [ ] Create standard playbooks for fake listings, scam reports, disputes, document access, account blocks and security incidents.
- [ ] Define handoff/escalation between support, property reviewer, legal and finance.

### Marketing and economics
- [ ] Approve customer segments and value proposition for owner, student and tenant.
- [ ] Choose channels and budgets for campus ambassadors, university communities, social channels, referrals and owner acquisition.
- [ ] Define conversion events and UTM/source tracking.
- [ ] Choose a monetization model; do not treat the current 100% commission discount as a sustainable long-term revenue strategy.
- [ ] Calculate contribution margin per successfully completed rental, support cost and any payment provider fees.
- [ ] Review competitor positioning and set differentiators for verified student housing and transparent deposits.

## 5. Pilot scorecard — set targets before inviting users

Do not invent numeric targets after seeing the results. Product owner should approve targets before the pilot starts.

| Metric | Definition | Target | Current value |
|---|---|---|---|
| Verified active listings | Listings with approved owner authority and availability confirmed within the freshness window | Pending approval | Not supplied |
| Owner response rate | Valid leads receiving owner response within agreed SLA / all valid leads | Pending approval | Not supplied |
| Search-to-lead conversion | Unique users who submit a lead / unique users who start search | Pending approval | Not supplied |
| Lead-to-viewing conversion | Leads that result in completed viewings / valid leads | Pending approval | Not measured |
| Viewing-to-rental conversion | Completed rentals / completed viewings | Pending approval | Not measured |
| Listing complaint rate | Substantiated listing complaints / active listings | Pending approval | Not measured |
| Time to resolve complaint | Median time from complaint creation to final disposition | Pending approval | Not measured |
| Push delivery success | Delivered FCM test pushes / valid target device tokens | Pending device test | Not measured |
| App/API reliability | Successful critical requests / total critical requests | Pending approval | Not measured |
| Support first response | Median first response time | Pending approval | Not measured |
| CAC | Acquisition spend / new activated customer under agreed definition | Pending approval | Not measured |
| Completed-rental contribution | Collected platform revenue minus variable provider/support/refund costs | Pending approval | Not measured |

## 6. Go / No-Go rule

### GO for a limited pilot only when
- All relevant P0 legal/privacy/age/contracting gates are reviewed by qualified Egyptian counsel.
- No money is collected/held by RENTO without approved payment/legal model.
- Real pilot inventory is verified and available.
- Support, complaint and incident ownership is assigned.
- Production commit, backups, restore and smoke tests are evidenced.
- Critical Flutter-to-API flows pass end to end.
- Admin can moderate listings and users without exposing private documents.

### GO for broad commercial launch only when
- Rental lifecycle and contract workflow are usable.
- Trust/dispute workflows are staffed and auditable.
- Payment/refund/settlement are fully reconciled if money flows through RENTO.
- Legal entity, taxes, privacy and customer terms are approved.
- Pilot metrics meet pre-approved targets and economics are sustainable.
- Monitoring, support and rollback are proven at production scale.

## 7. Evidence log

| Date | Evidence | Status |
|---|---|---|
| 2026-11-14 | Main code baseline c749a8e...; PR #19 CI passed 303 tests / 1,888 assertions, Pint, dashboard TS build and test migrations | Historical CI evidence only |
| 2026-11-14 | Master docs/tracker/package inventory committed to main | Verified repository state |

| 2026-11-14 | PR #21 merged: MySQL 8.4 migrations and full suite; PR #22 merged: dashboard token revocation on web logout; PR #23 merged: Node 24 Actions, npm ci, Composer/NPM audits | Verified CI; 304 tests / 1,893 assertions on SQLite and MySQL 8.4; no Composer advisories; NPM 0 vulnerabilities |
| 2026-11-14 | Production Hostinger commit, real SMTP/FCM/worker, restore, inventory, legal approvals and market metrics | Not verified / evidence outstanding |
| 2026-11-16 | Company/Platform MVP and permissions hardening on main; local SQLite 349 / 2,295 passed at `8f7c54f`; rollback-safe migration/test added afterward and awaits rerun | Partial verification; not release approval |
| 2026-11-16 | GitHub Actions run `43875465186`, including retry attempt 2, ended before any runner/step (`runner_id=0`, `steps=[]`); SQLite and MySQL jobs did not execute | CI infrastructure blocked; no latest CI result |
| 2026-11-16 | Three new migrations in this slice; no Production migration, deployment, Staging rehearsal, backup/restore test or rollback drill performed | Not deployed; release gate open |

## 8. Related documents

- [Master Roadmap](23-MASTER-ROADMAP.md)
- [Master Task Tracker](24-MASTER-TASK-TRACKER.md)
- [Packages & Tech Stack](25-PACKAGES-AND-TECH-STACK.md)
- [Business Decisions](28-BUSINESS-DECISIONS.md)
- [Definition of Done](29-DEFINITION-OF-DONE.md)
- [Company & Platform Release Runbook](32-COMPANY-PLATFORM-RELEASE-RUNBOOK.md)


## 9. Launch gates for the 2026-11-17 requested scope

The detailed target behavior is specified in [DOC/35 — Requested API Scope & Acceptance](35-REQUESTED-API-SCOPE-AND-ACCEPTANCE.md). These are additional release gates, not completed implementation:

- [ ] Guest property detail is public only for approved listings and exposes a sanitized response; exact address, owner private contacts and identity documents remain protected.
- [ ] Google sign-in validates ID tokens server-side, does not silently link accounts by email, and cannot bypass role/account approval or restricted profile completion.
- [ ] Student and Owner identity documents use private storage, explicit review permissions, audit access and retention/deletion controls.
- [ ] Religion collection and religion-based housing preference remain disabled until documented Egyptian legal/privacy approval.
- [ ] Room/bed inventory and concurrent last-bed reservation are tested; existing property-only bookings still work.
- [ ] Deposit calculations, offer eligibility and historical booking snapshots are approved and reconciled.
- [ ] Gender/audience eligibility is enforced by the server and has approved product/privacy policy.
- [ ] Owner dashboard metrics reconcile with listing/booking data; accepted bookings are not described as current residents until verified Rental/check-in exists.
- [ ] Support form, WhatsApp links and social settings are validated, rate-limited where applicable, and editable only by authorized Admin roles.
- [ ] Kashier merchant activation, enabled methods (especially Fawry), approved charge purpose/payer/trigger, webhook tests and legal fund-flow review are complete before customer collection.
- [ ] Existing Flutter API behavior and company workspace isolation pass regression tests after every API change.

The request specification and contract appendices do not change the current NO-GO assessment for broad commercial launch.
