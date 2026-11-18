# RENTO — Business Decisions & Open Questions

**Snapshot date:** 2026-11-17  
**Purpose:** Keep product, finance, operations and legal rules explicit before they become code.

> القرارات أدناه تجمع ما هو موثق ومعتمد حاليًا، وما لا يزال يحتاج اعتمادًا. لا تعتبر أي توصية افتراضية موافقة من صاحب المنتج. راجع DOC/13 للاحتفاظ بسجل القرارات التاريخي، وحدث هذا الملف عند أي اعتماد جديد.

## 1. Approved decisions already reflected in the current system

| ID | Area | Approved/current rule | Implementation note |
|---|---|---|---|
| BD-01 | Public roles | Student, Tenant, Owner and Broker. Admin is internal and cannot be selected in public registration. Broker shares property-management capabilities with Owner under current code. | Implemented |
| BD-02 | API architecture | Laravel REST API under `/api/v1`; internal Admin uses Blade + Vite + TypeScript. | Implemented |
| BD-03 | Booking requester | Student and normal Tenant may create booking requests. | Implemented |
| BD-04 | Booking owner authority | Only the owner of the property can approve or reject its pending booking request. | Implemented |
| BD-05 | Booking states | `pending / approved / rejected / cancelled`. | Implemented |
| BD-06 | Booking cancellation | Requester can cancel a Pending request only. | Implemented |
| BD-07 | Booking is not Rental | Owner approval does not automatically create a completed lease or set property availability to rented. | Enforced boundary |
| BD-08 | Booking owner inbox | Owner sees only requests for their own properties and sees the requester's governorate. | Implemented |
| BD-09 | Favorites roles | Student, Tenant and Owner may use Favorites. | Implemented |
| BD-10 | Favorite owner data | Favorite response contains owner full name and phone only; do not add owner email/ID. | Implemented |
| BD-11 | Notifications | Laravel Database Notifications are the source for in-app notifications, scoped to the receiving user. | Implemented |
| BD-12 | Notification events | Booking received/approved/rejected/cancelled and property approved/rejected events. | Implemented |
| BD-13 | FCM token lifecycle | Login may submit device FCM token; logout removes the current device token only. | Implemented |
| BD-14 | FCM delivery | FCM HTTP v1 sender and queued sending code exist. Actual production delivery requires credentials, worker and device test. | Operational check pending |
| BD-15 | Reviews | Student/Tenant can submit one review per property tied to an owner-approved booking; reviews are moderated and only approved reviews are public. | Implemented; not proof of completed rental |
| BD-16 | CMS | Ads and Legal Tips support localized content and publication controls in Admin. | Implemented |
| BD-17 | Commission settings | EGP commission can be percentage or fixed amount with explicit calculation basis/frequency/payer configuration. | Settings implemented |
| BD-18 | Launch campaign | A launch campaign is configured for a 100% discount for all roles; highest valid discount wins rather than stacking discounts. | Campaign implementation exists; legal/business policy may be revised |
| BD-19 | Financial safety | Preview/estimated commission is not a debt, collection or payment. Booking approval alone creates no payable obligation. | Enforced boundary |
| BD-20 | Deposit configuration | Default deposit is one month of the applicable selected rent (property, room or bed). Owner may explicitly supply a fixed EGP amount as a deposit offer; free-text terms remain optional. No percentage calculation, installments or refund automation. | Implemented in API; Flutter alignment and operational verification pending |
| BD-21 | Deposit snapshot | Booking preserves the fixed EGP deposit amount and optional terms from request creation; later property edits do not rewrite the booking snapshot. | Implemented |
| BD-22 | Property listing code | A permanent unique property code is generated and retained independently from property deletion. | Implemented |
| BD-23 | Search availability | Public search includes approved/eligible properties; approval status is separate from availability. | Implemented |
| BD-24 | Admin booking authority | Admin booking details are read-only; owner remains the booking decision maker. | Implemented |
| BD-25 | Admin design | Custom Blade + TypeScript dashboard; no Filament/React/Vue migration in the current scope. | Implemented |



**BD-20 clarification (2026-11-17):** The earlier fixed-deposit wording is superseded by the latest requested scope. A new property defaults to its applicable monthly rent. If the owner explicitly sends `deposit.amount`, that fixed EGP amount is stored as an offer (`deposit_is_offer=true`); omitting the amount keeps the rent-based default while optional terms may still be saved. This does not introduce percentage deposits, installments or automated deposit collection/refunds. Legacy records retain their terms and explicit amounts through the pending migration backfill.

## 2. Decisions required before future modules

| ID | Question / decision | Recommendation to evaluate | Blocks |
|---|---|---|---|
| BDQ-01 | When does an approved Booking become a Rental? | **Resolved for phase 1 on main:** owner/company staff proposes a start date from an approved Booking; the renter explicitly confirms or declines; confirmation creates a separate Rental record. Booking remains approved and is not rewritten. Physical check-in is a later transition. | Rental lifecycle |
| BDQ-02 | Can one property have multiple pending requests at once? | Current implementation allows competing pending requests from different users; the same requester cannot submit another pending/approved request for the same property. Owner approval is serialized and rechecks remaining room/bed/property capacity. Revisit if Viewing/hold slots are introduced. | Booking concurrency |
| BDQ-03 | Is move-in date required at booking time? | Keep optional until Flutter flow and product policy confirm it. | Booking/Rental changes |
| BDQ-04 | Minimum/maximum rental duration and allowed units? | Define monthly/weekly/daily rules and supported contract periods. | Rental/Contract |
| BDQ-05 | Viewing slot duration and availability rules? | Define slot length, advance notice, working hours, timezone and blackout periods. | Viewing appointments |
| BDQ-06 | Viewing cancellation/reschedule policy? | Define actor, cutoff time and no-show handling. | Viewing appointments |
| BDQ-07 | Who confirms the lease and the check-in handover? | **MVP implementation:** one rental party submits the handover; the opposite rental party must confirm or dispute. Company staff can represent the company side only with active workspace membership and company.bookings.respond. Admin is a read-only evidence reviewer, not a substitute signatory. Formal contract witnesses/signatures remain subject to legal review. | Rental/Check-in/Contract |
| BDQ-08 | What makes a rental complete? | **Operational MVP completion:** a check-out handover is submitted and confirmed by the opposite rental party; Rental becomes completed and occupancy capacity is released. This is not financial settlement: deposit assessment/refund, outstanding rent, damage valuation and owner payout remain separate. | Rental/Check-out/Refund/Settlement |
| BDQ-09 | Contract form and electronic signatures? | Obtain Egyptian legal review; define versioning, consent evidence, witnesses and enforceability. | Contracts |
| BDQ-10 | Kashier merchant readiness and enabled payment methods? | Confirm Live activation, account-specific wallet/Fawry methods, webhook configuration and the required API-key permissions. | Payment integration go-live |
| BDQ-11 | Who pays gateway fees and RENTO commission? | Explicitly define payer, calculation basis, VAT/taxes if applicable, and timing. | Finance |
| BDQ-12 | Deposit holding/collection model? | Decide whether RENTO collects/holds the deposit or records off-platform payment only. | Deposit finance |
| BDQ-13 | Deposit deduction/refund policy? | Define inspection evidence, damage dispute window, partial deductions and deadlines. | Refund/check-out |
| BDQ-14 | Owner settlement cycle? | Define payout delay, reserves, bank account validation, minimum payout and reconciliation. | Owner payout |
| BDQ-15 | Refund and cancellation policy? | Define full/partial refund cases and who can approve overrides. | Refunds |
| BDQ-16 | Dispute process and deadlines? | Define evidence rules, response windows, escalation, final authority and appeal. | Disputes |
| BDQ-17 | Support staff roles and data access? | Limit agents to assigned records and mask sensitive identity/financial data. | Support |
| BDQ-18 | Real-time chat provider? | Compare hosted realtime service with self-hosted WebSockets based on Hostinger process/port capabilities. | Messaging |
| BDQ-19 | Map/Places provider? | Compare Egyptian coverage, pricing, geocoding quality and privacy. | Maps/university proximity |
| BDQ-20 | Referral rewards and eligibility? | Define valid referral, payout/credit, caps, reversals and fraud controls. | Referrals |
| BDQ-21 | Owner subscription plans? | Define free/paid plans, entitlements, renewals, pauses, failed payments and refunds. | Subscriptions |
| BDQ-22 | Featured listing ranking and pricing? | Define placement inventory, duration, disclosure and fairness rules. | Featured listings |
| BDQ-23 | AI provider, user data and spend limit? | Define permitted data, retention, provider, model, cost ceiling and human-review policy. | AI features |
| BDQ-24 | New governorates/languages/currencies? | Expand only after launch-market quality KPIs and support capability are measured. | Expansion |

## 3. Previously established operating constraints

- Initial launch focus: Assiut and New Assiut, as documented in the earlier product decisions.
- Apartment comparison is not in the MVP until re-approved.
- Roommate matching, videos, advanced viewing appointments, SaaS and broker collaboration are future scope, not current MVP.
- Property floor/elevator and deposit details are now represented in the current Admin/property and booking details.
- Do not change a Flutter-facing field/enum without updating DOC/09 and DOC/18 and coordinating the client build.
- Do not expose a reporter's identity to the reported owner.
- Do not treat the current review eligibility as proof that a rental term was completed.
- Do not present campaign estimates as collected revenue.

## 4. Decision record template

For each new approval append a row here with:
- Decision ID.
- Date and approver.
- Final decision (not a proposal).
- Reason/business objective.
- Affected Backend tables, APIs and enums.
- Affected Admin pages/actions.
- Flutter compatibility impact.
- Legal/finance review reference if applicable.
- Migration/rollout/rollback implications.

## 5. Decision status values

- **Approved:** explicitly accepted by the product owner and ready to implement.
- **Existing behavior:** already represented in current code; changing it requires a new decision.
- **Proposed:** an option for discussion, not an instruction.
- **Pending:** implementation is blocked until answered.
- **Superseded:** replaced by a newer decision with a recorded reference.
## 6. Launch-critical legal and eligibility decisions

| ID | Topic | Current evidence / risk | Required decision |
|---|---|---|---|
| BDQ-25 | Broker role | broker is a real public registration role in UserRole::publicRegistrationValues() and shares property-management capabilities with owner. | Define broker onboarding, authority/mandate evidence, disclosures, role presentation and commission responsibility. |
| BDQ-26 | Age eligibility and lease capacity | Egyptian Civil Code Article 44 states full age at 21 Gregorian years. Registration currently has no DOB/age field. | Define browsing/request/lease-signing eligibility, guardian/legal representative workflow and minimum data collection after counsel review. |
| BDQ-27 | Personal data compliance | RENTO stores national ID (encrypted), identity/contact data, student verification documents, device tokens and activity logs. | Determine controller/processor roles, lawful bases, notices/consents, retention/deletion, DPO, PDPC license/permits, incident response and international transfer requirements. |
| BDQ-28 | RENTO's legal service role | Product may act as listing/lead facilitator, broker-like intermediary, contracting facilitator or payment intermediary depending on actual workflow. | Approve one accurate description of RENTO's service, responsibilities, fee disclosure, complaint handling and contractual liability. |
| BDQ-29 | Payment role and custody | Kashier is the selected gateway; RENTO's collection, custody, settlement and transfer role is not yet approved. | Decide whether RENTO collects only its own fees or handles funds for owners/renters; do not hold/transfer funds pending legal and CBE review. |
| BDQ-30 | Electronic lease acceptance | A click/OTP confirmation is not automatically the same as every regulated digital-signature process. | Counsel to specify acceptable evidence, identity assurance, signature provider, archiving and enforceability under Law 15/2004 and relevant rules. |
| BDQ-31 | New vs legacy rent law | Law 164/2025 concerns specified existing lease relationships governed by older rent statutes; new rental contracts require their own legal classification. | Counsel to define supported contract types and avoid reusing legacy-rent templates/policies for new leases. |
| BDQ-32 | Company and tax readiness | No company registration, commercial activity, invoicing/tax review is recorded in repository. | Confirm entity, licensed activities, tax registration, invoices/receipts and VAT/tax treatment with Egyptian counsel/accountant. |

Sources for counsel review: [Egyptian Civil Code Article 44 — ETA PDF](https://www.eta.gov.eg/sites/default/files/2024-10/law-131-1948.pdf); [PDPL research update](https://www.bakermckenzie.com/en/insight/publications/2026/10/egypt-personal-data-protection-law-update); [PDPC DPO guideline](https://pdpc.gov.eg/assets/pdf-data/Guidelines/DPOC.pdf); [CBE PSO/PSP Licensing Rules](https://www.cbe.org.eg/en/payment-systems-and-services/payment-systems-and-services-oversight/psos-and-psps-licensing-rules); [ITIDA Digital Signature](https://itida.gov.eg/English/Pages/E-Signature.aspx); [Consumer Protection Law 181/2018](https://leap.unep.org/en/countries/eg/national-legislation/consumer-protection-law-no181-2018); [Law 164/2025](https://www.eastlaws.com/legislation-full-text/en/egypt/law/04-08-2025/no-164?id=11498629&type=2).

These are questions for qualified Egyptian counsel, not legal conclusions. Never implement an age restriction, guardian consent flow, payment custody, e-signature mechanism or brokerage fee policy until the exact requirement is approved.


## 7. Deposit simplification decision — 2026-11-15

The deposit form and API are intentionally simplified to two fields:
- Required fixed amount in EGP.
- Optional free-text terms.

Installments, percentages, calculation basis, enabled status and refundable flags are removed from the product/API contract. This does not authorize RENTO to collect, hold, deduct or refund deposits; those remain separate legal and operational decisions under BDQ-12 and BDQ-13.

Legacy database columns are retained for a non-destructive transition. A new `deposit_amount` column stores the fixed amount. The migration converts only legacy property-level configurations whose amount can be derived deterministically; per-person legacy configurations remain for manual owner review.


## 8. Company workspaces and delegated staff management — 2026-11-15

### 8.1 Confirmed product decisions

| ID | Area | Confirmed rule | Implementation status |
|---|---|---|---|
| BD-33 | Central company control | One central RENTO Super Admin can create, view, configure, manage, suspend/reactivate and audit every company Workspace. | Implemented MVP on main: company lifecycle API, central company workspace, platform staff administration and sanitized audit; custom role builder and broader support/finance/moderation roles remain out of scope. |
| BD-34 | Company autonomy | Each company operates an independent Workspace for its properties, bookings, staff, company roles and permitted settings. | Implemented MVP on main: membership-scoped staff, property and booking operations, audit/settings; settings currently limited to company name and public contact data. |
| BD-35 | Staff administration | Super Admin and an authorized Company Manager may create/manage company staff and assign roles/permissions only within their own delegation limits. | Implemented for direct employee creation, role/permission delegation and status lifecycle; credential invitation/activation/password reset flow remains pending. |
| BD-36 | Tenant isolation | A company must not read or modify another company's records. Central RENTO administration retains global oversight and access. | Implemented for current company staff/property/booking/workspace routes with server-side membership, resource and permission checks plus regression tests; continue regression coverage as modules are added. |
| BD-37 | Listing moderation | Company listings remain subject to RENTO's central moderation; a company cannot approve its own public listing. | Implemented in the current property workflow: company submits for central review; company dashboard does not grant public approval. |
| BD-38 | Compatibility | Existing individual Student/Tenant/Owner/Broker accounts, property ownership, booking relationships, API responses and Flutter flows must remain compatible. | Compatibility is preserved in current code paths and existing tests; real Flutter contract/device E2E has not yet been run on the current build. |
| BD-39 | Architecture direction | Design the company module for one database, company_id scoping and Spatie Laravel Permission Teams. | Implemented in current backend configuration using Spatie Teams and company_id; platform context is isolated with reserved Team ID 0. |

### 8.2 Remaining technical/product decisions — approval still required

The full design and open decision register are in [DOC/31 — Company Workspace Control Matrix](31-COMPANY-WORKSPACE-CONTROL-MATRIX.md).

| ID | Proposal | Status / gate |
|---|---|---|
| BDQ-33 | Use one primary company owner with additional delegated managers. | Proposed; owner approval required |
| BDQ-34 | Represent property ownership as either individual user or company, never both; assess making properties.user_id nullable and adding properties.company_id. | Proposed; blocked by schema, API and Flutter compatibility audit |
| BDQ-35 | Add nullable bookings.company_id as a server-derived company snapshot for company-property bookings. | Proposed; migration and historical-data review required |
| BDQ-36 | Bind Business sessions/tokens to an active company membership and revoke access immediately when membership/company is suspended. | Implemented for per-membership access-version checks, stale token rejection and status revocation; exact single-workspace session semantics for multi-company accounts remain open. |
| BDQ-37 | Keep Spatie Permission Teams scoped by company_id and define explicit global-vs-company authorization contexts. | Implemented and covered by company/platform permission-context tests. |
| BDQ-38 | Treat company limits/plans as future entitlements; do not assume pricing, quotas or billing rules. | Pending commercial decision |

Do not interpret the remaining proposals in this section as approved product policy. The current MVP implements only the explicitly confirmed scope; Primary Owner transfer, property ownership semantics, booking snapshots, limits/plans and billing/retention decisions remain blocked until approved. See DOC/31 for the code snapshot and release gates.


## 9. Kashier payment provider decision — 2026-11-17

| ID | Area | Approved rule | Implementation note |
|---|---|---|---|
| BD-40 | Payment gateway | Kashier (كاشير) is the approved payment gateway for RENTO. | Provider selection approved after official documentation review; implement through server-side Payment Sessions v3 and Hosted Checkout. Merchant Live activation and enabled methods are not yet verified. See DOC/34. |
| BD-41 | Payment architecture | Laravel owns payable amount calculation, payment records, provider credentials, webhook verification and final payment state. Flutter receives only a local payment reference and checkout hand-off. | Approved design; additive API contract only. No payment code or schema has been implemented yet. |
| BD-42 | Payment confirmation | A customer redirect, browser message or Flutter callback is not proof of payment. Verify through a valid Kashier webhook or server-side session verification. | Required security rule in DOC/34; implementation pending. |

The provider decision does **not** approve a specific payable item, price, commission payer, deposit-custody model, refund policy, owner payout model or RENTO's regulatory role. These remain open under BDQ-11 through BDQ-15 and BD-29. The requested student fee/discount must be finalized before the backend creates an actual charge.



## 4. Product decisions raised by the 2026-11-17 feature brief
Provider selection remains approved (BD-40..BD-42). The following additional decisions are open and block the affected behavior until approved. Recommendations are not approvals.

| ID | Decision required | Working recommendation / safe default | Blocks |
|---|---|---|---|
| BDQ-30 | May RENTO collect/store religion or a landlord's religious housing preference? | Do not collect or expose either field until Egyptian privacy/legal counsel approves the purpose, lawful basis, notices/explicit consent, access, retention and required regulatory steps. Never infer religion. | Student profile and property preference |
| BDQ-31 | Google onboarding and existing-account linking | Verify Google ID token server-side. Never auto-link by matching email alone. Use a short-lived onboarding-only grant if required; preserve existing pending/blocked account gates. | Google sign-in |
| BDQ-32 | Required student education fields and lookup source | Confirm university catalog, faculty/college mapping, academic-year values and whether students can edit them after verification. Preserve existing `college`. | Student profile |
| BDQ-33 | Deposit rule and offers | Proposed default = one month of the applicable rent (property, room or bed selected). Define offer eligibility, who approves offers, override limits, rounding, expiry and migration for existing fixed deposits. | Property/room deposit calculation |
| BDQ-34 | Room reservation unit and capacity behavior | Decide whether a booking reserves a whole room or one/more beds, whether roommates can book separately, and the locking/allocation rules. | Room inventory and bookings |
| BDQ-35 | Release-one student service fee | Confirm whether EGP 50 is the final amount after displaying a 100 EGP reference amount and 50% discount, or whether “50 EGP after discount” means another calculation. Define payer, charge trigger, tax/gateway fee display and refund rules. | Kashier charge creation |
| BDQ-36 | Release-two commission model | Confirm the relationship between Student 25%, Owner 25%, Broker 15–20% of one month's rent, negotiability, payer, calculation base, coexistence/double charging, trigger, tax and refund treatment. Each obligation needs a separate policy snapshot. | Release-two commissions |
| BDQ-37 | Broker offer review workflow | Define whether a broker offer is per property, booking or rental; define permitted range, expiry, counter-offer and Admin approval authority. Pending offers are non-binding and non-payable. | Broker commission negotiation |
| BDQ-38 | Gender-restricted housing | Approve audience values and define treatment of Student vs Tenant, missing gender, account changes and exceptions. Enforce matching server-side and obtain legal/privacy review. | Property discovery/booking restrictions |
| BDQ-39 | Owner dashboard metric definitions | Use property counts by mutually exclusive moderation/availability buckets. Until Rental/check-in exists, show accepted booking requests, not current residents. Define occupancy denominator from room/bed capacity. | Owner dashboard |
| BDQ-40 | Support form guest access | Decide whether guests may submit tickets; if yes, require contact validation, rate limiting and spam protection. Define categories, SLA, attachments and support roles. | Support tickets |
| BDQ-41 | Public social/contact settings ownership | Confirm which Admin role can edit WhatsApp, TikTok, Facebook, Instagram, email and support phone; validate link formats and change audit. | Public contact settings |
| BDQ-42 | Identity-document requirements for Owners | Confirm exact identity document, whether front/back are required, acceptable file formats/size, review states, re-submission and retention. Keep files private. | Owner verification |
| BDQ-43 | Property exact address visibility | Decide when exact address is revealed (e.g. after owner approval/accepted viewing) and whether map coordinates are approximate for guests. | Guest property detail |
| BDQ-44 | Room-price and commission period | Confirm whether room/bed rent is monthly and whether release-two 25% is calculated on one month of the selected bed or whole-room amount. | Room pricing and commission |
| BDQ-45 | Additional phone usage | Define which number is primary, whether secondary phone can be used for login/OTP, visibility, and verification requirements. Safe default: optional contact-only number; never authentication unless separately verified. | Profile and contact exposure |

### Status of latest requested scope

- Approved as requirements to design: guest browsing, Google sign-in, profile completion, private ID uploads, student education fields, optional contact numbers, per-room details/media, owner two-tab dashboard, support and public social links, Kashier as selected provider.
- Not yet approved for implementation: religion and religious listing preference, final deposit-offer mechanics, exact release-one payable amount/trigger, release-two percentage coexistence, room/bed reservation semantics, gender eligibility policy details, guest support-ticket rules and exact-address disclosure.
- No item in this new brief should be marked implemented until code, migrations, tests, API contract and environment checks exist.


## 10. Implementation vs approval status — 2026-11-17

The requested backend/API work has been added incrementally on `main` (guest-safe details, Google onboarding, education/contact fields, private identity and student-verification documents with restricted resubmission, room inventory/media, matching-gender checks, owner dashboard, support/contact settings, broker offer review and Kashier checkout/webhook plumbing). This technical implementation does **not** resolve outstanding business, finance or legal approvals above.

- Religion and religious listing preferences remain excluded.
- Kashier student checkout is feature-flagged off by default until merchant credentials, Live methods, payable trigger, refund and legal role are approved.
- Release-two percentages and broker offer approvals do not create payable ledger entries by themselves.
- Owner statistics count approved booking requests, not confirmed residents.
- WhatsApp/social URLs are Admin-managed but actual business contact values still need to be entered.
- Guest action continuation after Google login requires client-side Flutter state/handoff.

 

**Deposit migration note:** a legacy row with no deposit amount receives the new default amount equal to monthly rent while its existing free-text terms remain intact. Terms by themselves do not change the default into an amount offer; an explicitly supplied fixed amount is the offer. This preserves the approved BD-20 simple fixed-amount/optional-terms model while satisfying the rent-based default requested for new listings.

**Pending account FCM note:** device tokens may be registered during normal registration, Google completion, or restricted pending document-retry login. No normal application access token is issued by registering an FCM device.


**BD-20 migration clarification:** a legacy explicit amount is classified as a fixed offer only when it differs from the property's monthly rent. If the previous amount is null, migration fills the rent default while preserving any optional terms. Terms by themselves never imply an amount offer.

**Contact privacy clarification (2026-11-17):** Property search/detail shows display name but hides phone from unrelated visitors, including signed-in accounts. Phone is visible to listing Owner/Broker, Admin, a requester with an approved booking, or authorized staff in the matching company workspace. Favorites remain the approved exception and return owner display name and phone only.


**Rental operational lifecycle clarification — 2026-11-17:** confirmed means the renter accepted the proposed Rental terms; it does not prove possession. Active means the check-in handover was confirmed by the opposite party. Completed means the check-out handover was confirmed by the opposite party and property capacity has been released. A damage flag is not a monetary assessment, and no amount is deducted from or refunded out of the deposit by these handover transitions.


## 10. Rental lifecycle phase-3 engineering guardrails — 2026-11-18

The backend phase-3 implementation uses the following limited operational safeguards for the existing Rental records. These are implementation mechanics for the MVP and **do not close the legal, commercial or financial decisions still listed under BDQ-04, BDQ-08, BDQ-09 and BDQ-13 through BDQ-16**.

- Before check-in, either rental party may submit a cancellation request and the other party must explicitly accept or decline. Only mutual acceptance cancels the Rental and releases occupancy. A declined or withdrawn request changes neither Rental status nor occupancy.
- Once a check-in handover has been submitted, the pre-check-in cancellation path is closed. A checked-in/active Rental must use the existing opposite-party-confirmed check-out process; this implementation does not introduce post-check-in early termination.
- For a finite future rental end date, the owner or authorized company side may propose a later date. The renter alone accepts or declines; the effective end date changes only after acceptance. No new price is calculated and existing rent/deposit snapshots remain unchanged.
- An unresolved cancellation request blocks check-in; an unresolved renewal proposal blocks check-out. Either can be withdrawn by its original requester or resolved by the required opposite party.
- These workflows do not calculate cancellation charges, overdue rent, proration, damages, deposit deductions/refunds, commission, collection or owner payouts. They do not constitute an e-signed contract.

Status: implemented in source on feature/rental-mutual-cancellation for review only. These guardrails are not a replacement for explicit product-owner approval of notice periods, eligibility windows, post-check-in early termination, penalties/refunds, contract duration or legal enforceability.
