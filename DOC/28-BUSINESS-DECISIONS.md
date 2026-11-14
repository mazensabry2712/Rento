# RENTO — Business Decisions & Open Questions

**Snapshot date:** 2026-11-14  
**Purpose:** Keep product, finance, operations and legal rules explicit before they become code.

> القرارات أدناه تجمع ما هو موثق ومعتمد حاليًا، وما لا يزال يحتاج اعتمادًا. لا تعتبر أي توصية افتراضية موافقة من صاحب المنتج. راجع DOC/13 للاحتفاظ بسجل القرارات التاريخي، وحدث هذا الملف عند أي اعتماد جديد.

## 1. Approved decisions already reflected in the current system

| ID | Area | Approved/current rule | Implementation note |
|---|---|---|---|
| BD-01 | Public roles | Student, Tenant, Owner. Admin is internal and cannot be selected in public registration. | Implemented |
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
| BD-20 | Deposit configuration | Property deposit supports configurable calculation type/value/basis, refundable flag, terms and installments. | Implemented |
| BD-21 | Deposit snapshot | Booking preserves the deposit calculation/terms snapshot from request creation; later property edits do not rewrite the booking snapshot. | Implemented |
| BD-22 | Property listing code | A permanent unique property code is generated and retained independently from property deletion. | Implemented |
| BD-23 | Search availability | Public search includes approved/eligible properties; approval status is separate from availability. | Implemented |
| BD-24 | Admin booking authority | Admin booking details are read-only; owner remains the booking decision maker. | Implemented |
| BD-25 | Admin design | Custom Blade + TypeScript dashboard; no Filament/React/Vue migration in the current scope. | Implemented |

## 2. Decisions required before future modules

| ID | Question / decision | Recommendation to evaluate | Blocks |
|---|---|---|---|
| BDQ-01 | When does an approved Booking become a Rental? | Require explicit owner/tenant confirmation and a start date, then create a separate Rental record. | Rental lifecycle |
| BDQ-02 | Can one property have multiple pending requests at once? | Decide whether requests are competing leads or one exclusive reservation; then enforce with transaction/constraint. | Booking concurrency |
| BDQ-03 | Is move-in date required at booking time? | Keep optional until Flutter flow and product policy confirm it. | Booking/Rental changes |
| BDQ-04 | Minimum/maximum rental duration and allowed units? | Define monthly/weekly/daily rules and supported contract periods. | Rental/Contract |
| BDQ-05 | Viewing slot duration and availability rules? | Define slot length, advance notice, working hours, timezone and blackout periods. | Viewing appointments |
| BDQ-06 | Viewing cancellation/reschedule policy? | Define actor, cutoff time and no-show handling. | Viewing appointments |
| BDQ-07 | Who confirms the lease and the check-in handover? | Specify owner, tenant and optional Admin evidence/confirmation. | Rental/Check-in |
| BDQ-08 | What makes a rental complete? | Use check-out confirmation and final settlement rules; do not infer from date alone. | Reviews/commission/refunds |
| BDQ-09 | Contract form and electronic signatures? | Obtain Egyptian legal review; define versioning, consent evidence, witnesses and enforceability. | Contracts |
| BDQ-10 | Payment gateway provider? | Select an Egypt-supported provider based on settlement, refunds, recurring payments, fees and compliance. | Payment integration |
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