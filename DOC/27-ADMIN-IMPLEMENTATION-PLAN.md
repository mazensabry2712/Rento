# RENTO — Admin Dashboard Implementation Plan

**Current architecture:** Laravel Blade shell + Vite + plain TypeScript  
**Admin route:** `/admin`  
**Static assets:** `public/build`  
**Scope:** Internal operations, moderation, finance, support and reporting.

## 1. Architecture decisions

- Keep the dashboard inside the Laravel application.
- Blade provides the page shell; TypeScript modules render dashboard sections.
- Vite and TypeScript are build-time dependencies. Production serves compiled assets; a Node server is not needed to serve the finished dashboard.
- Do not migrate to React, Vue, Inertia or a separate SPA without a product-owner decision and a real technical requirement.
- Do not install Filament or another Admin framework as a shortcut; the custom dashboard is already implemented and integrated.
- Respect the hosting path prefix so the dashboard can run under the configured application path.
- Use the existing visual tokens and component patterns documented in DOC/21.

## 2. Current implemented dashboard modules

The following modules are documented in code and current Admin docs. Their existence does not imply every future operational workflow is already implemented.

| Module | Current scope |
|---|---|
| Overview | Database-backed counts, role/property/booking summaries, queues, views/favorites totals, activity and trend charts |
| Login/session | Approved admin login, web session, CSRF-protected token issue/refresh and logout; server-side logout revokes remaining `rento-admin-dashboard` tokens while preserving unrelated personal API tokens |
| Users | Search, filters, profile details, approve/block with reason, token revocation |
| Properties | Search, status/type/availability filters, full details, photos, floor, elevator, deposit configuration, approve/reject and availability |
| Bookings | Admin listing and read-only details, requester governorate, owner phone, property floor/elevator and saved deposit snapshot |
| Student verification | Search/filter, protected document view, approve/reject with reason |
| Reports | Report inbox, filters, details, manual administrative flags and resolution notes |
| Amenities | Search, active/usage filters, CRUD, linked-property counts and safe deletion checks |
| Commissions/campaigns | EGP configuration, fixed/percentage basis, campaign management, preview and read-only entries |
| Ads/legal tips | Localized content CRUD, upload/URL, publication status and scheduling |
| Reviews | Pending/approved/rejected moderation, reviewer/property/booking details and rejection reason |
| Activity log | Successful admin write-operation audit feed and filters |
| Firebase | Integration settings/broadcast operations exposed through Admin code; actual provider/device delivery must be tested separately |

## 2.1 Platform Staff and Company Workspace consoles

The platform/company control work is implemented as separate authorization scopes from the legacy operational Admin dashboard:

- Platform Staff use a Platform Membership and one of the fixed Company Viewer, Company Operator or Platform Auditor roles. These are not generic custom roles and do not grant ordinary Admin moderation access.
- Platform Super Admin alone manages Platform Staff. Platform Operators may create companies within their limited permission; Auditors are read-only on the sanitized Platform audit feed.
- Company Dashboard is a separate `/company` shell with Company Membership and company-scoped permissions for staff, properties, bookings, settings and audit.
- Protected dashboard API requests use explicit Bearer tokens and do not send web-session cookies; the web login/refresh/logout routes keep their session/CSRF protection.
- The legacy `role:admin` scope still powers existing operational Admin modules. It has not yet been split into the proposed User/Property/Booking/Finance/Support moderator matrix below.
- Invitations/forced-password setup, mandatory MFA, a custom role builder, Primary Owner transfer and plan/entitlements administration are not implemented.

See [DOC/21 — Admin Interface](21-ADMIN-INTERFACE.md), [DOC/31 — Control Matrix](31-COMPANY-WORKSPACE-CONTROL-MATRIX.md) and [DOC/32 — Release Runbook](32-COMPANY-PLATFORM-RELEASE-RUNBOOK.md).

### Admin authority boundaries

- Admin booking details are read-only. Owner accepts/rejects booking requests.
- An Admin cannot change a property to rented solely because a booking was accepted.
- Commission settings and previews do not collect money or create a payable obligation.
- A review approval does not prove a rental has been completed.
- Admin write logs must not capture passwords, tokens, authorization headers or document contents.

## 3. Dashboard work planned by phase

### Phase 0/1 — launch readiness
- Audit all pages against actual APIs and state transitions.
- Verify every filter, pagination control, button, empty state and error state.
- Validate totals and definitions against database queries.
- Ensure sensitive actions require confirmation/reason.
- Verify admin access isolation and audit coverage.
- Run Staging smoke tests and test deployment under the actual Hostinger path.

### Phase 2 — rental operations
- Viewing calendar and appointment queue.
- Rental list with status, owner, tenant, property and term filters.
- Rental details and timeline.
- Contract viewer/version history/approval state.
- Move-in and move-out inspection records.
- Cancellation, renewal and overdue review queues.

### Phase 3 — finance
- Payment transaction search and details.
- Provider webhook status and idempotency references.
- Deposit collection/refund view.
- Commission payable ledger (separate from preview/estimates).
- Owner statement and payout history.
- Reconciliation queue for unmatched provider/bank transactions.
- Receipt/invoice retrieval and audit trail.
- Maker/checker or secondary approval for high-risk financial actions if policy requires it.

### Phase 4 — trust and safety
- Owner and property verification queues.
- Risk case review with explainable reason signals.
- Support inbox and assignments.
- Dispute case timeline and evidence.
- Escalation, resolution and decision history.
- Account/property restriction workflows with explicit policy.

### Phase 5 — advanced experience
- Messaging safety/report workflows with privacy restrictions.
- Video/virtual-tour moderation.
- Map/nearby-service configuration.
- Owner performance analytics.
- Matching and group-booking review tools where needed.

### Phase 6 — growth
- Subscription plans and entitlements.
- Featured listing inventory.
- Referral/reward administration.
- Campaigns, coupons and attribution.
- Marketing funnel and conversion reports.

### Phase 7 — AI and expansion
- AI provider/model controls and spend limits.
- Human review for duplicate-detection suggestions.
- Recommendation quality and feedback metrics.
- Support classification suggestions with agent override.
- City/language/market configuration.

## 4. Admin navigation principles

- Group by job to be done, not by database table names.
- Keep moderation queues separate from read-only reporting.
- Show record status, actor, date, and available action clearly.
- Show reasons and history near the decision they explain.
- Use server-side filters and pagination for growing datasets.
- Do not expose full national IDs, private files or reporter identity to unauthorized staff.
- Never present estimates as paid revenue or booking acceptance as a completed rental.
- Avoid dashboard metrics whose definitions are unclear.

## 5. Future permission matrix

The existing operational Admin role remains broad. The Platform Staff roles above are a separate central-company control scope; they do not create a granular permission model for the legacy operational Admin modules. Fine-grained User/Property/Booking/Finance/Support roles below still require an approved role matrix before implementation.

| Role (proposed) | Access intent |
|---|---|
| Super Admin | All approved configuration and override actions |
| User Moderator | User status and verification |
| Property Moderator | Property verification and listing moderation |
| Booking/Rental Operations | Appointment and rental operations |
| Finance Operator | Read/prepare financial operations |
| Finance Approver | Approve payouts/refunds/high-risk changes |
| Support Agent | Assigned tickets and restricted dispute context |
| Content Manager | Ads/legal tips and public content |
| Analyst | Read-only aggregate reports |

Do not install Spatie Permission until these roles/actions are approved and the current middleware/policy model has been reviewed.

## 6. Frontend implementation standards

- Keep TypeScript strict and build with the existing Vite pipeline.
- Reuse dashboard utilities, layout and table patterns.
- Separate API transport, view rendering and state handling.
- Every action must show pending/success/error states.
- Destructive decisions require a confirmation step and recorded reason when applicable.
- Every form must show backend validation errors.
- Long lists use server-side search/filter/pagination.
- Avoid hardcoded sample business data in live screens.
- Keep accessibility, keyboard operation and responsive layouts in scope.

## 7. Admin release acceptance

- Admin login and session refresh work.
- Each section loads data from the correct protected API.
- Each displayed action has real server behavior and permission checks.
- Filtering, pagination, detail views and empty/error states work.
- Sensitive documents remain protected.
- Critical write actions are audited.
- Build passes with `npm ci && npm run build`.
- Production needs only PHP/runtime services and static `public/build` assets, not a Node web server.
- Production smoke tests run after deployment and rollback steps are documented.

See [DOC/21 — Admin Interface](21-ADMIN-INTERFACE.md), [Master Task Tracker](24-MASTER-TASK-TRACKER.md) and [Definition of Done](29-DEFINITION-OF-DONE.md).