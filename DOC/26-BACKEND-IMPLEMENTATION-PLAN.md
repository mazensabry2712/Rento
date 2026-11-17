# RENTO — Backend API Implementation Plan

**Reviewed code baseline:** Laravel 13, API `/api/v1`, `main @ 22c52215310dee1fb56cc43514ed677dd2613872`  
**Scope:** Backend API and supporting server-side operations. Flutter is an existing client and must remain compatible.

## 1. Current architecture

The repository is a Laravel application containing:
- Versioned REST API for the Flutter client.
- Internal server-rendered Admin shell at `/admin`.
- Blade views and TypeScript/Vite dashboard modules.
- Eloquent models, migrations, Form Requests, API Resources, middleware, queued jobs, notifications and services.

Keep this architecture unless a measured requirement justifies change. Do not create a second backend, separate API server, SPA rewrite or microservice layer for convenience.

### Main code areas

| Area | Repository location |
|---|---|
| API routes | `routes/api.php` |
| Web/admin routes | `routes/web.php` |
| API controllers | `app/Http/Controllers/Api/V1` |
| Admin web controllers | `app/Http/Controllers/Admin` |
| Requests/validation | `app/Http/Requests/Api/V1` |
| API response resources | `app/Http/Resources/Api/V1` |
| Models | `app/Models` |
| Middleware | `app/Http/Middleware` |
| Jobs | `app/Jobs` |
| Notifications | `app/Notifications` |
| Domain/support services | `app/Services`, `app/Support` |
| Database | `database/migrations`, factories and seeders |
| Feature tests | `tests/Feature` |
| Admin TypeScript | `resources/js/admin` |

## 2. Module boundaries

### Identity & access — implemented baseline

- Public registration roles: student, tenant, owner and broker. Owner and broker share property-management capabilities under the current role model; Admin is internal and cannot be selected in public registration.
- Sanctum authentication and account status.
- OTP password reset and change password.
- Profile and avatar.
- Student verification document workflow.
- Admin moderation and token revocation.
- Admin web-session logout revokes any leftover tokens named `rento-admin-dashboard`; unrelated personal API tokens are preserved.

**Rules:** Never trust role, user ID, approval state or ownership sent by a client. Resolve actor identity from authenticated context. Keep private documents on non-public storage.

### Property management — implemented baseline

- Owner/Broker property CRUD, submission and archive.
- Photos, amenities and categorized property media.
- Approval moderation and availability.
- Search/detail resources.
- Floor, elevator and flexible deposit configuration.
- Deposit snapshot copied to a booking at request time.

**Rules:** Keep approval status separate from availability. Only approved properties may be publicly discoverable. Preserve the booking's saved deposit snapshot when property settings later change.

### Discovery & engagement — implemented baseline with known boundaries

- Public search/filter/order/pagination.
- Favorites, property views, property reports and reviews.
- CMS ads/legal tips.
- Property coordinates are stored; that alone does not provide maps or places intelligence.

**Rules:** Public Resources expose only approved fields. Favorites may be used by owners, and the nested owner data is limited to full name and phone. Reviews are moderated; the current approved-booking requirement is not proof of a completed rental.

### Booking — request workflow, not a Rental

Existing individual flow:
- Requester creates/lists/views/cancels their own pending booking.
- Owner/Broker lists requests for their own properties and approves/rejects pending requests.
- Requesters are student or tenant; the listing owner or broker account associated with the property is the decision maker under current permissions.
- Booking status: pending / approved / rejected / cancelled.
- The owner sees the requester's governorate.
- Admin booking details are read-only.

Company flow now also has:
- Company-scoped booking inbox and details, filtered through properties with the active `company_id`.
- Company users with `company.bookings.respond` can approve/reject pending requests.
- Repeated decisions and requests from another company's property are rejected.
- Tenant database notifications are dispatched after successful decisions.

**Current capacity behavior (must remain explicit):**
- Both the existing Owner and new Company booking workflows count approved bookings as occupied places.
- When an approved booking fills a property's numeric capacity, availability is set to `rented`.
- This is a capacity/listing availability rule only; it does not create a Rental record, lease dates, contract, move-in or payment event.
- Confirm this product policy before changing it; do not silently diverge the Company and Owner flows.

**Finance and lifecycle boundaries:**
- Do not create a payable commission solely because a booking was approved.
- Do not add move-in fields or extra pending-request constraints without the relevant decision.
- Do not let Admin silently become the owner decision-maker.

### Notifications & push — code implemented; runtime verification pending

- Laravel database notifications.
- User-scoped listing, unread count and read actions.
- Event triggers for booking and property moderation actions.
- Multi-device FCM token records with encrypted token values and device-specific logout.
- FCM HTTP v1 sender and queued dispatch.

**Operational requirements:** Firebase service account credentials, correct API enablement, running queue worker, retry/failed-job monitoring, invalid-token cleanup, and actual-device delivery tests.

### Rental operations — future module

Introduce a dedicated Rental entity only after the product defines when a booking becomes a rental. It must have its own:
- lifecycle/status transitions;
- property, owner and tenant references;
- start/end dates and renewal rules;
- contract reference;
- handover/check-in record;
- check-out/inspection record;
- cancellation/termination history;
- audit trail.

A Booking is a request/decision record. A Rental is the operational lease record. Do not overload Booking with the full lifecycle.

### Finance — future operational module

Separate configuration from transactions:
- Commission settings and campaign preview currently exist.
- Current commission entries are not a complete payable/payment/payout ledger.
- Deposit settings and snapshots exist; collection and refunds do not.
- Future Payment, Refund, Commission Ledger and Owner Settlement records must be auditable and tied to verified rental events.

Finance must be transaction-safe:
- Verify provider webhook signatures.
- Use idempotency keys or unique provider-event identifiers.
- Prevent duplicate collection and duplicate refunds.
- Store provider references and normalized status.
- Never treat a browser redirect as proof of payment.
- Keep expected, authorized, captured, due, paid, refunded and failed amounts distinct.
- Use database transactions and concurrency protection for financial state changes.
- Do not edit historical financial entries to match later settings; create compensating entries.

### Trust, support and disputes — future modules

- Owner/property verification workflows.
- Risk flags and explainable scoring.
- Dispute cases linked to Rental/Contract/Payment.
- Support tickets, assignments, priority and service target.
- Evidence, decision reasons, timestamps and escalation history.

Risk automation must not silently suspend or penalize users without an approved policy and auditable human review.

### Messaging — future module

- Conversation and message records.
- Authorization at conversation and message level.
- Block/report, retention and privacy rules.
- Delivery/read states only where product needs them.
- Admin access only for approved support/safety workflows.

Choose realtime delivery after checking production hosting and process supervision. Do not assume Laravel Reverb can run on shared hosting without a long-lived process and accessible ports.

## 3. API contract policy

- Keep existing `/api/v1` endpoints stable.
- Use Form Requests for input validation.
- Use API Resources for output shaping and privacy boundaries.
- Return consistent validation/error envelopes.
- Enforce role, approval, ownership and record-state authorization on the server.
- Preserve backwards compatibility where possible; add optional fields before making a field mandatory.
- If a breaking change is unavoidable, define a migration/version plan and coordinate with the Flutter client.
- Update [DOC/09 — API Contract](09-API-CONTRACT.md) and [DOC/18 — Screen Field Mapping](18-SCREEN-FIELD-MAPPING.md) for any changed request/response field or enum.

## 4. Database and migration policy

1. Inspect existing schema and data before creating a migration.
2. Add nullable/backward-compatible columns first where possible.
3. Backfill with a safe, restartable command or job.
4. Add indexes/unique constraints only after checking legacy duplicates and query patterns.
5. Use foreign keys and delete behavior intentionally.
6. Keep personal documents and payment credentials out of public storage.
7. Use database transactions for multi-record state transitions.
8. Do not use `migrate:fresh`, `db:wipe` or destructive refresh commands on shared/production databases.
9. Include rollback and recovery notes in the delivery description.
10. Test migrations on a disposable database matching the production engine/version.

## 5. Authorization and privacy checklist

- Actor comes from authenticated user context.
- Owner can access only properties and bookings they own.
- Requester can access only their own booking and notifications.
- Admin endpoints are protected by approved-admin middleware/role rules.
- Sensitive file downloads require authorization and private storage.
- Public property payloads do not expose private user fields.
- Favorites owner payload contains only approved contact fields.
- FCM tokens, secrets and payment credentials never appear in logs or API responses.
- Reports expose reporter identity only to authorized moderation roles.
- Admin write actions are recorded without logging request bodies, tokens or secrets.

## 6. Test strategy

Every Feature adds tests for:
- successful operation;
- unauthenticated request;
- wrong role;
- unapproved/blocked account;
- non-owner or wrong requester;
- invalid/missing fields and conditional validation;
- incorrect record state / repeated state transition;
- pagination/filter behavior where relevant;
- privacy and response-field exposure;
- database transaction/rollback behavior where relevant;
- duplicate webhook/idempotency for finance;
- concurrency using the production database engine for race-sensitive workflows.

Use Pest. Run targeted tests during development and the complete suite before merge/release. CI must run migrations and the full Pest suite on both SQLite and MySQL 8.4; keep Pint and the Admin TypeScript/Vite build green; run Composer and NPM security audits. CI passing does not substitute for real Firebase/payment/SMTP/device/Staging checks.

## 7. Implementation sequence

| Order | Module | Main output | Tracker |
|---|---|---|---|
| 1 | Release readiness audit | Operational checklist and API compatibility verification | Phase 0 / Phase 1 |
| 2 | Booking edge-case stabilization | Concurrency and state-policy coverage | BOOKING-01 |
| 3 | Viewing appointments | Slot and appointment lifecycle | VIEWING-01 |
| 4 | Rental lifecycle | Rental entity and lifecycle | RENTAL-01 |
| 5 | Contracts/check-in/out | Auditable lease records | CONTRACT-01 / CHECKIN-01 / CHECKOUT-01 |
| 6 | Payments and finance | Verified transactions and ledgers | PAYMENT-01 / LEDGER-01 / REFUND-01 / SETTLE-01 |
| 7 | Trust/support/disputes | Verification, tickets and case workflows | DISPUTE-01 / SUPPORT-01 |
| 8 | Messaging and advanced features | Conversation and discovery enhancements | CHAT-01 onward |
| 9 | Growth and AI | Monetization, attribution and AI modules | Phase 6 / Phase 7 |

## 8. Backend feature acceptance

A backend Feature is accepted only when:
- schema and migration are reviewed;
- endpoint and response contract are documented;
- validation and authorization are enforced;
- state transitions are explicit and transaction-safe;
- automated tests cover success and failure/abuse cases;
- logs and privacy are safe;
- required worker/provider/configuration is documented;
- Admin operations are supported where needed;
- staging verification and rollback are recorded;
- Task Tracker status and evidence are updated.

See [Definition of Done](29-DEFINITION-OF-DONE.md).

## 9. CI verification baseline

The current GitHub Actions workflow runs:
- SQLite migrations and the full Pest suite.
- MySQL 8.4 migrations and the full Pest suite.
- PHP Pint formatting validation.
- Admin TypeScript/Vite production build.

Verified in [workflow run #479](https://github.com/mazensabry2712/Rento/actions/runs/43644001049): both database jobs passed **303 tests / 1,888 assertions**. This is automated CI evidence, not proof of production runtime configuration.


## 10. Supply-chain checks in CI

The verified workflow now:
- Uses current Node 24-compatible GitHub Actions releases.
- Uses `npm ci` to install from `package-lock.json`.
- Runs `composer audit --locked`.
- Runs `npm audit --audit-level=high`.

[Run #491](https://github.com/mazensabry2712/Rento/actions/runs/43644644251) passed the Composer audit (no security vulnerability advisories found) and NPM audit (0 vulnerabilities), in addition to SQLite and MySQL 8.4 test jobs.


## 11. Company Workspaces — initial backend foundation at PR #26 (historical snapshot)

The business rules and full target design are documented in [DOC/31 — Company Workspace Control Matrix](31-COMPANY-WORKSPACE-CONTROL-MATRIX.md).

**Main merge commit:** `e7cec8c57c68861c624bfee949fdf6d98bc93fc7`  
**PR:** [#26 — merged](https://github.com/mazensabry2712/Rento/pull/26)  
**PR head tested:** `1c9407974e2c13d8fa303550de59ddab7ccb2d56`  
**CI:** [Run 43766964797](https://github.com/mazensabry2712/Rento/actions/runs/43766964797) — SQLite and MySQL 8.4 jobs passed; 313 tests / 1,955 assertions in each suite; Composer audit, NPM audit, Pint and dashboard build passed.

Implemented in this slice:
- Spatie Laravel Permission 8.5.0 with Teams and `company_id` as the team key; platform scope ID `0` is reserved.
- Company, CompanyMembership, PlatformMembership and WorkspaceAuditLog models/migrations.
- Permission catalog and per-company manager/staff role provisioning.
- Explicit `rento:grant-super-admin` command; existing `admin` accounts are not promoted automatically.
- Platform APIs to create/list/suspend companies and create the first Business Manager account.
- Company-only login, workspace listing and logout using scoped Sanctum ability.
- Staff list/create, permission delegation and membership suspension APIs.
- Separate responsive Company Dashboard at `/company/login` and `/company/{slug}`: choose workspace, list staff, add employees, edit delegated permissions and suspend/reactivate staff.
- Central RENTO Companies page: list companies, create company + initial manager, suspend/reactivate company; its navigation link is shown only for an explicitly granted Platform Super Admin.
- Permission delegation is limited to permissions the acting user currently holds; cross-company access is denied by membership checks.
- Business-only accounts are blocked from the existing Flutter login path; public registration roles remain unchanged.

Outstanding immediately after PR #26 (historical; several items were implemented by the follow-up sections below):
- Super Admin staff management, central audit, company settings and expanded platform/company lifecycle.
- Employee invitation, email verification/activation and password recovery lifecycle.
- Final company ownership semantics, `bookings.company_id` historical snapshot and ownership transfer.
- Flutter contract/E2E verification and production-like schema/backup/rollback rehearsal.

**Release status:** code and migrations are merged to `main`. CI applies migrations to ephemeral SQLite/MySQL databases only. Nothing has been migrated on Staging/Production or deployed. Do not expose company-owned listings or change existing Owner/Booking endpoints until the remaining schema/Auth/Flutter compatibility checks and tests are completed.


## 12. Company property discovery representation — 2026-11-16

- Company-linked properties are loaded with their workspace in public search, index and detail queries.
- The existing `owner` response remains backward-compatible: `full_name` uses the company name for company-managed listings, and `phone` uses the registered company contact phone rather than an internal manager's phone.
- The additional `company` object provides company ID/name; contact phone is available in detail responses, not public search cards.
- Suspended or soft-deleted company listings are excluded from public discovery and public photo delivery. Individual listings remain unaffected.
- Regression coverage is added in `tests/Feature/PropertySearchTest.php`; accept this follow-up only after the new main CI passes.


## 13. Company property lifecycle — 2026-11-16

The company property API now supports:
- `PATCH /api/v1/company/workspaces/{company}/properties/{property}`: partial update with existing property/deposit validation, capacity and approved-booking guards, amenity synchronization and audit entry. A previously submitted property returns to pending RENTO moderation after edit.
- `DELETE /api/v1/company/workspaces/{company}/properties/{property}`: soft archive in a DB transaction, followed by photo-file cleanup.
- `PATCH /api/v1/company/workspaces/{company}/properties/{property}/availability`: only after RENTO approval; available capacity is checked before reopening.
- `POST /api/v1/company/workspaces/{company}/properties/{property}/photos`: private categorized upload; 6–30 photos per upload, 30 total per property, max 5 MB each, cleanup on failure and audit logging.
- `DELETE /api/v1/company/workspaces/{company}/properties/{property}/photos/{photo}`: company-scoped deletion, with moderation reset for submitted/approved listing data when applicable.
- `GET /api/v1/company/workspaces/{company}/properties/{property}/photos/{photo}`: private image response scoped to company property and guarded by company property-view permission or explicit Platform Super Admin.

The responsive Company Dashboard now exposes edit, image management, availability and archive controls according to the current user's delegated permission catalog. The edit form is deliberately a safe subset of property fields; it does not replace the legacy Owner/Broker API. The final company ownership model remains partial: `properties.user_id` is still required and company listings are attached to the company's primary owner user, while `company_id` and `created_by_user_id` provide workspace and actor metadata. XOR/transfer and booking company snapshot decisions remain open. CI does not replace Flutter, Staging or Production verification.


## 14. Workspace endpoint capability metadata — 2026-11-16

Company property and booking list endpoints include additive boolean capability metadata derived from the authenticated actor in the active company team. This lets the dashboard show/hide property and booking actions even when a staff member is not allowed to list other employees. The API remains authoritative; every write action independently verifies its exact permission and company scope. This metadata does not alter individual Flutter routes or response resources. Verify this follow-up on SQLite and MySQL before acceptance.


## 15. Capability metadata CI acceptance — 2026-11-16

- Main commit: `4e0afc512895d2bd234a5ce2f3cc432196694c85`.
- [GitHub Actions run 43775285559](https://github.com/mazensabry2712/Rento/actions/runs/43775285559): SQLite and MySQL 8.4 both passed **327 tests / 2,067 assertions**.
- Composer/NPM security audits, Pint and dashboard TypeScript/Vite build passed.
- Permission-specific endpoint metadata and delegated-staff capability tests are accepted in CI. This is not equivalent to a real Flutter device test, Staging migration rehearsal or Production deployment.


## 16. Platform/Company control hardening — 2026-11-16

**Reviewed code commit:** `9370d90afc000cb7ea80cb2c71cfa5fbdd4ee48a`  
**Status:** Code implemented on `main`; current full local suite and release verification are pending rerun after the latest changes.

Current implementation extends the PR #26 foundation with:

- Central company list/create/status lifecycle and a separate Platform Staff administration flow.
- Three fixed Platform Staff roles: Company Viewer, Company Operator and Platform Auditor. They are separate from legacy operational `role:admin`; no generic Platform Role Builder or granular legacy Admin moderator roles exist yet.
- Platform Staff login, membership status/version checks, scoped Sanctum tokens and restrictions from ordinary Admin pages and Flutter public login.
- Company Staff creation, role/permission delegation bounded by the actor's current permissions, employee status changes and membership access-version checks. Updating an employee's permissions locks the target membership and writes the permission change plus its audit event atomically. Company suspend/reactivate also increments all membership access versions transactionally; Company login locks Company rows before Membership rows to prevent stale-token issuance during the status transition.
- Company property lifecycle/media APIs and dashboard controls, central moderation boundary, company booking inbox/response controls and separate tenant-contact permission.
- Company settings limited to company name/public contact email/phone, and sanitized Company/Platform audit endpoints and dashboard views.
- Company and Platform token versions invalidate old credentials after suspension/reactivation; staff must log in again.
- Browser dashboards omit web-session cookies on protected Bearer API calls. Web login/session refresh/logout retain their session + CSRF flow.
- Three release migrations: tenant-contact permission backfill, Platform Membership access version, Company Membership access version. The backfill tracks only permissions created by that migration so rollback will not remove a prior manual grant.
- Latest owner-supplied local SQLite full suite before the final migration/frontend changes: **349 tests / 2,295 assertions** at `8f7c54f`. The new rollback regression test and the latest Bearer-only frontend transport change require a fresh run.
- Current GitHub Actions workflow includes MySQL 8.4, but recent jobs failed before runner allocation (`runner_id=0`, `steps=[]`); no current-head CI/MySQL pass is claimed.
- No Staging migration, Production migration, backup/restore, rollback drill or deployment has been performed.
- Remaining: rerun full suite, obtain actual MySQL 8.4 execution, same-SHA Composer/NPM audits/Pint/Vite build, rehearse migrations on Staging, execute browser E2E and Flutter contract/device tests, prove backup restore/rollback, and obtain written Go/No-Go. See [DOC/32 — Company & Platform Release Runbook](32-COMPANY-PLATFORM-RELEASE-RUNBOOK.md).


## 17. Kashier payment integration design — 2026-11-17

Kashier is the approved provider. The implementation target is Payment Sessions v3 with Hosted Checkout. Create payments server-side, calculate amounts from trusted RENTO records, return only a local payment reference plus checkout hand-off to Flutter, and finalize the payment from a verified and idempotent webhook or server-side session verification. Use Hosted Checkout for the requested wallet + Fawry scope; do not assume the published Flutter SDK includes Fawry. Fawry must be enabled and verified on the RENTO Live merchant account because Kashier's hosted-checkout Sandbox cannot test it. Provider credentials remain server-only. No payment amount, commission payer, deposit custody, refund or owner payout policy is implied by provider selection.

Full API contract, state model, signature algorithm, test/live requirements, refund rules and outstanding approvals: [DOC/34 — Kashier Payment Integration Design](34-KASHIER-PAYMENT-INTEGRATION-DESIGN.md).


## 18. Requested RENTO API scope — 2026-11-17
The detailed feature contract and acceptance criteria live in [DOC/35](35-REQUESTED-API-SCOPE-AND-ACCEPTANCE.md). This section fixes the delivery order and compatibility rules.

### 18.1 Sequence

1. **Guest detail and API regression baseline:** move the existing detail GET to public-safe read access at the same URI; filter owner contact, exact address, private documents and moderation fields. Keep writes protected and preserve response envelope.
2. **Identity/onboarding:** add verified Google ID-token flow, restricted profile-completion grant, optional guardian/secondary phones and owner identity-document workflow. Preserve current pending/approved/blocked account rules.
3. **Student profile and location:** add university/academic year without renaming `college`; align required property governorate/district/address/floor with existing clients.
4. **Deposit and room inventory:** server-calculated one-month deposit proposal, explicit offer snapshots, Room entity, room/bed price unit and room-linked multi-photo uploads. Backfill existing data conservatively; maintain property-only legacy booking path.
5. **Eligibility and owner analytics:** audience compatibility enforced server-side; combined owner listings/statistics data with unambiguous moderation, availability, booking and occupancy definitions.
6. **Support and public links:** Admin-managed contact/social settings, support ticket API, rate limits and staff authorization.
7. **Kashier payment implementation:** only after payable product, final price, payer, trigger, refund/custody and legal payment role are approved. Follow DOC/34 exactly; test/live keys remain server-only.
8. **Release-two commissions:** separate policy version and pending broker-offer review. Implement only after payer/base/coexistence and legal/tax decisions are signed off.

### 18.2 Backward-compatibility controls

- Existing `monthly_price`, `deposit_amount`, `deposit_terms`, property photo routes, `housing_type`, booking create/response, existing owner property routes and Company workspace endpoints remain supported.
- New fields should be nullable/additive during migration, then required only for new submissions after old Flutter builds and stored records are accounted for.
- Do not add a mandatory Room foreign key to legacy Booking records.
- Use additive API resources or optional response fields; do not rename/remove keys in DOC/09 until Flutter version rollout is coordinated.
- Preserve company membership and cross-company isolation on any room/property/dashboard endpoint.

### 18.3 Release gates

No payment collection before BDQ-35/36-related price/payer/trigger and BD-29 legal custody role are resolved. No religion fields before BDQ-30 clearance. No public release of exact address or identity documents. Each phase must pass SQLite and MySQL 8.4 migrations/full Pest suite, existing regression tests, Pint, dependency audit, Flutter contract compatibility and Staging smoke tests before deployment.


## 19. Actual implementation status on main — 2026-11-17

The additive API and schema work described in DOC/09 and DOC/18 now exists in source: Google token verification/onboarding, profile fields, identity uploads and restricted re-upload grants, rooms and room-linked photos, room/bed booking snapshots, gender eligibility, deposit defaults/offers, owner dashboard, public contact/admin settings, support tickets, broker-offer review and Kashier session/webhook plumbing.

This is **source implementation, not release verification**. The owner requested tests to be run separately. Therefore no feature in this batch is marked CI-verified; migrations have not been executed in this work session; Flutter compatibility and device flows remain pending. The payment feature flag remains disabled, and v2 commissions/religion/financial custody remain blocked by DOC/28 decisions.

 

## 20. Company room inventory — source implementation on main

Company workspace room management is now implemented as separate workspace-scoped endpoints. The implementation reuses `company.properties.view` and `company.properties.update`, the active workspace mutation guard, and the WorkspaceAuditLog. Company photo uploads can link to a room and label a space after verifying room/property/company ownership. Company property update rejects conflicting room-derived pricing/capacity/room-count values.

Public discovery and capacity filters account for active room beds and approved occupied beds. Owner and Admin manual availability changes serialize against booking approval under a property row lock. This is still source-level implementation only and remains unverified by Pest/Pint/SQLite/MySQL and Staging as requested.
