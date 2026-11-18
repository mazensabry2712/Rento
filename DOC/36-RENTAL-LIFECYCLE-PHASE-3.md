# RENTO — Rental Lifecycle Phase 3

**Implementation branch:** \`feature/rental-mutual-cancellation\`  
**Base:** \`main\` at \`47fb5a10794c6eec6c3636f4bdfc6472f6ed553c\`  
**Status:** Implemented in source on the feature branch; awaiting owner-side local test execution, Pint, SQLite/MySQL verification, CI runner availability and Flutter client integration.

## Scope added

### 1. Mutual cancellation before check-in

- Either renter or individual owner may submit a cancellation request against a confirmed Rental.
- Authorized company staff may submit on behalf of the company through the active matching workspace.
- The opposite rental party must accept or decline. The original requester may withdraw while pending.
- Only acceptance changes Rental to \`cancelled\` and releases \`bookings.occupancy_released_at\` with property/room availability recalculation in the same transaction.
- A Booking released by accepted cancellation cannot be reused to create another Rental; the renter must submit a new Booking so capacity is reserved again.
- Decline/withdraw does not change Rental status or occupancy.
- A Rental with a check-in handover (including a disputed check-in) cannot use this cancellation route. Active rentals must complete the existing mutually confirmed check-out process.

### 2. Rental term extensions

- Individual Owner or authorized Company staff may propose a later end date for an active Rental that already has a future finite agreed end date.
- The renter must accept or decline; only acceptance updates Rental \`ends_on\`.
- The previous and proposed dates, requester, responder and decision are retained in a separate request-history table.
- A pending renewal blocks check-out submission; a check-out already submitted prevents a new extension.
- The existing rent and deposit snapshots are unchanged. This API does not create a charge or alter financial terms.

### 3. API and history

- Tenant/individual owner actions use the authenticated \`/api/v1/rentals/{rental}/...\` routes.
- Company actions are scoped to \`/api/v1/company/workspaces/{company}/rentals/{rental}/...\` and revalidate active workspace membership and \`company.bookings.respond\` inside the mutation transaction.
- Rental resources expose cancellation and renewal histories to authorized tenant, owner, company and Admin readers where histories are loaded.
- Notification events are dispatched for submissions, decisions and withdrawals.

## Explicitly excluded

No contract/e-signature, rental auto-expiry, late-payment/default handling, rent schedule, proration, cancellation fee, deposit deduction/refund, payment collection, commission accrual or owner payout is added. These require approved legal/financial rules and separate implementation.

## Acceptance gates still required

- Run the migration on local SQLite and MySQL 8.4; verify rollback on disposable DB.
- Run targeted RentalLifecycleAmendmentsTest, RentalHandoverTest and CompanyBookingManagementTest, then the full Pest suite.
- Run Pint and \`npm run build\`.
- Verify company permission isolation, request ownership, duplicate requests, withdrawal/decline, occupancy release, pending-renewal/check-out locking and existing handover regressions.
- Restore reliable GitHub Actions runner allocation and obtain current-head SQLite/MySQL CI results.
- Implement the corresponding Flutter screens/actions and complete installed-device E2E.
- Stage and rehearse before Production deployment; this branch is not deployed.
