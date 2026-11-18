# RENTO — Rental Lifecycle Phase 3

**Implementation branch:** \`feature/rental-mutual-cancellation\`  
**Base:** \`main\` at \`47fb5a10794c6eec6c3636f4bdfc6472f6ed553c\`  
**Status:** Implemented and locally verified on the feature branch. SQLite and isolated MySQL 8.0.46 migration/test gates passed; the branch remains Draft/unmerged. Hosted MySQL 8.4 CI, dependency audit resolution, Flutter integration/device E2E and Staging rehearsal remain open.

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

## Verification snapshot — 2026-11-18

### Local SQLite
- Full suite after the final PHP formatting commit: **396 passed / 2,702 assertions**.
- Focused suites: RentalLifecycleAmendmentsTest **6 passed / 60 assertions**; CompanyBookingManagementTest **13 passed / 108 assertions**.
- Pint passed on all 16 changed PHP files; `git diff --check` passed.
- Vite production build passed on the preceding application commit; the final commit is PHP formatting-only.

### Isolated local MySQL 8.0.46
- Created a new empty database `rento_rental_phase3_mysql_clean`; the pre-existing `rento_rental_phase3_test` database was left untouched after inventory showed 60 existing tables.
- All **44 migrations** passed on the clean database.
- The Rental Phase 3 cancellation/renewal migration `down()` removed only its two new tables; core tables remained present. Its `up()` was then re-applied successfully.
- The company tenant-contact permission backfill was separately exercised with two synthetic company-manager roles: the pre-existing manual grant was preserved, the grant introduced by the migration was tracked and removed by `down()`, the permission catalog row remained, and `up()` restored the applied state. Synthetic test fixtures were removed afterward.
- Full MySQL suite: **395 passed / 2,698 assertions / 1 skipped**. The skipped test is the existing company tenant-contact backfill rollback regression, which explicitly runs only on transactional SQLite because MySQL DDL implicitly commits outside the surrounding `RefreshDatabase` transaction; the equivalent `down()` behavior was tested separately on the disposable MySQL database as described above.

## Acceptance gates still required

- Execute the full migration/test workflow against **MySQL 8.4**. Local machine currently has MySQL **8.0.46**, so it is not a substitute for the configured CI service.
- Restore GitHub Actions runner allocation and obtain current-head SQLite/MySQL 8.4 CI results. Latest run `44303766747` failed in both jobs before any step executed (`runner_id=0`, empty step lists); root cause is not established. GitGuardian passed its secret scan.
- Resolve the outstanding high-severity NPM development dependency audit advisory without force-downgrading Vite or suppressing the audit. The previous production-only audit found no production dependency vulnerabilities.
- Implement the corresponding Flutter screens/actions and complete installed-device E2E. The RENTO repository contains no Dart/Flutter sources; the connected GitHub repository search did not identify the Flutter app repository.
- Complete Staging migration rehearsal, API/browser acceptance and backup/restore verification before any Production release. This branch is not merged or deployed.