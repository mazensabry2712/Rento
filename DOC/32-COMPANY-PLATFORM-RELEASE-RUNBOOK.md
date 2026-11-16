# RENTO — Company & Platform Release Runbook

**Date:** 2026-11-16  
**Scope:** Company Workspace, Platform Staff, delegated permissions, access-version migrations and dashboard release  
**Current reviewed code commit:** `22c52215310dee1fb56cc43514ed677dd2613872`  
**Release decision:** **NO-GO for Production until every required gate in this runbook has evidence.**

> This runbook is operational guidance, not a record that Staging or Production actions have been performed. No Production migration, deployment, backup/restore or rollback drill has been executed as part of this review.

---

## 1. Current facts and release risks

- The latest owner-supplied local SQLite suite result is **349 tests / 2,295 assertions** at `8f7c54fbd1a9364c4e40f9f90e5c509e9c7bf7f3`.
- That result predates the rollback-safe change to the company tenant-contact permission backfill and its new regression test, plus the dashboard Bearer-only fetch change. The full suite and build must be rerun against the latest `main`.
- GitHub Actions defines both SQLite and MySQL 8.4 jobs. Recent attempts ended before allocating a runner (`runner_id=0`, no steps); they are **not** test results.
- Three migrations are in this release slice:
  1. `2026_11_16_120001_backfill_company_booking_contact_permission`
  2. `2026_11_16_120002_add_platform_membership_access_version`
  3. `2026_11_16_120003_add_company_membership_access_version`
- The access-version migrations default existing memberships to version `1`. Existing Platform/Company dashboard tokens do not contain the corresponding version abilities, so staff must sign in again after migration to receive current tokens.
- The contact-permission backfill tracks only role grants it creates. Its rollback removes those tracked grants and preserves grants that already existed before the migration. Company staff permission changes are transactionally coupled to their audit event. Suspending/reactivating a company increments all of that company's membership access versions; old tokens remain invalid for that company after reactivation, while unrelated active company memberships are not invalidated. Login locks Company rows before Membership rows to serialize against this transition.
- The company and platform dashboards send their protected API requests with Bearer credentials only; login/logout and web-session refresh remain on their intended web-session routes.
- The latest known Production code baseline is `5e54049fc92ce52140c5ba58faf04344a12ab0f7`. The reviewed `main` is substantially ahead. Confirm the actual deployed SHA before planning any rollback.

## 2. Local verification — latest main

Run from Windows PowerShell 5.1. Do not delete, reset or clean untracked Postman/archive files. Inspect them with `git status --short` and preserve them.

```powershell
cd C:\Herd\Rento

git status --short
git pull --ff-only origin main
git rev-parse HEAD

composer validate --no-check-publish
composer audit --locked
vendor/bin/pint --test

npm ci --no-audit --no-fund
npm audit --audit-level=high
npm run build

php artisan test --compact
```

Record the exact SHA, test count/assertions, exit code and build/audit output. A green local result is useful evidence but does not replace MySQL 8.4 or Staging verification.

## 3. MySQL 8.4 verification — isolated database only

The full test suite uses database-refreshing test traits. It may drop and recreate tables in the configured test database. **Never point this command at the normal development database or Production.**

1. Confirm the local MySQL server is 8.4 (or record its exact version).
2. Create a new, empty, dedicated database named `rento_ci_test` with `utf8mb4` character set and a compatible collation. Use phpMyAdmin/MySQL Workbench or the local MySQL client.
3. Configure the environment in the same PowerShell window:

```powershell
$env:APP_ENV = "testing"
$env:DB_CONNECTION = "mysql"
$env:DB_HOST = "127.0.0.1"
$env:DB_PORT = "3306"
$env:DB_DATABASE = "rento_ci_test"
$env:DB_USERNAME = "root"
$env:DB_PASSWORD = "YOUR_LOCAL_MYSQL_PASSWORD"
$env:DB_URL = ""

php artisan test --compact

Remove-Item Env:APP_ENV,Env:DB_CONNECTION,Env:DB_HOST,Env:DB_PORT,Env:DB_DATABASE,Env:DB_USERNAME,Env:DB_PASSWORD,Env:DB_URL -ErrorAction SilentlyContinue
```

4. Verify the result is 100% green and save the exact MySQL version, test count/assertions and output.
5. Do not reuse `rento_ci_test` for personal data or other application work. The suite is allowed to refresh this isolated database.

If the MySQL PDO extension is missing, install/enable it in the local PHP 8.4 runtime before running this gate; do not switch the project’s production PHP runtime to work around a local test setup issue.

## 4. Staging migration rehearsal

Use a dedicated Staging environment with the same PHP extensions and a MySQL version compatible with Production. Restore a recent Production backup into Staging only after following the organization’s data-handling policy; mask personal data where appropriate.

### Before migration

- [ ] Confirm the Staging domain and application root.
- [ ] Record `git rev-parse HEAD` for the code currently on Staging.
- [ ] Record PHP, Laravel and MySQL versions.
- [ ] Confirm queue worker, scheduler, storage and mail configuration.
- [ ] Create a Staging database backup and verify that the backup file exists and is non-zero.
- [ ] Perform a restore test into a separate disposable database; a backup that has never been restored is not a verified backup.
- [ ] Review `php artisan migrate:status` and identify the exact three pending migrations.
- [ ] Run `php artisan migrate --pretend` and inspect the generated SQL.

### Apply to Staging

Only after the backup and restore test pass:

```bash
php artisan migrate --force
php artisan migrate:status
php artisan optimize:clear
```

Do not run `migrate:fresh`, `migrate:refresh`, `db:wipe` or seeders against a database containing user data.

### Validate the migration data effects

- [ ] Confirm all expected `company_manager` roles exist and have the intended tenant-contact permission after the backfill.
- [ ] Confirm a manager role that had a manual tenant-contact grant before backfill retains it after a rollback rehearsal on a disposable copy.
- [ ] Run the tenant-contact backfill `down()` on a disposable SQLite DB in the automated regression suite and on an isolated disposable MySQL DB during the manual migration rehearsal. Do not run migration `down()` inside the MySQL `RefreshDatabase` PHPUnit transaction.
- [ ] Confirm the backfill tracking table `company_manager_tenant_contact_permission_backfills` contains only roles granted by the migration.
- [ ] Confirm every existing Platform Membership has `access_version = 1`.
- [ ] Confirm every existing Company Membership has `access_version = 1`.
- [ ] Confirm there are no unexpected membership rows, duplicate roles or permission leaks between Team IDs.
- [ ] Confirm old Platform/Company tokens are rejected and a fresh login creates tokens with the current membership-version ability.
- [ ] Suspend/reactivate a company and confirm every membership version for that company increments; old tokens stay invalid for that company after reactivation, while another active company membership in the same token remains accessible.
- [ ] Record the number of affected company-manager roles and memberships. Do not expose passwords or raw tokens in evidence.

## 5. Staging browser and API acceptance

Run with dedicated test accounts, not real customer accounts.

### Platform roles

- [ ] Super Admin signs in and can create, view, suspend and reactivate a company.
- [ ] Company Viewer can view companies but cannot create, suspend, manage staff or access ordinary Admin pages.
- [ ] Company Operator can create companies but cannot manage Platform Staff.
- [ ] Platform Auditor can read sanitized audit logs but cannot write.
- [ ] Platform Staff cannot log in through Flutter public authentication and receives no mobile token.
- [ ] Suspending a Platform Staff member blocks their current token/session. Reactivating them does not revive old credentials; a new login is required.

### Company roles and isolation

- [ ] Company Manager creates staff and delegates only permissions they currently hold.
- [ ] A read-only employee cannot change company staff, company properties, bookings or settings without the corresponding permission.
- [ ] A staff member in Company A cannot read or modify Company B records by changing a route slug or resource ID.
- [ ] Suspending a staff member blocks their old Company token. Reactivation requires a fresh Company login.
- [ ] Suspending a company blocks member workspace access and hides its listings from public discovery as designed.
- [ ] Company Settings only accept the allowlisted company name/contact fields.
- [ ] Company and Platform audit feeds expose only allowlisted/sanitized metadata.
- [ ] Company Booking phone data is hidden without `company.bookings.view_tenant_contact` and visible only with that explicit permission.
- [ ] Private property-photo previews require the current Company Bearer token and the appropriate company/resource permission.

### Existing user journeys

- [ ] Student/Tenant/Owner/Broker login and profile flows still work.
- [ ] Owner property CRUD, photos, search, favorites and booking responses remain unchanged.
- [ ] Public property resources retain the response fields/types expected by the current Flutter build.
- [ ] Booking status, deposit snapshot and capacity behavior are unchanged from the approved product contract.
- [ ] No Company-only field or role is required in the public Flutter login/register request.

## 6. Flutter contract and real-client test

The current review did not have access to the actual Flutter repository/build, so this gate remains open.

- [ ] Test the exact Flutter version intended for release against Staging.
- [ ] Cover registration/login/logout/me for Student, Tenant, Owner and Broker.
- [ ] Cover Owner property list/create/update/photos/submit and existing public property/search responses.
- [ ] Cover booking create/list/show/cancel and Owner approve/reject.
- [ ] Cover favorites, FCM token submission/removal, notifications and private document/photo access.
- [ ] Capture request/response evidence for changed API resources and compare types/required fields with DOC/09 and DOC/18.
- [ ] Confirm no Flutter code depends on a Company/Platform dashboard route or Business role.

Do not turn this gate green based only on Postman or feature tests.

## 7. Backup, deployment and rollback controls

- [ ] Confirm the deployed Production commit and compare it with the reviewed release commit.
- [ ] Confirm there is enough disk space for a full database and uploaded-file backup.
- [ ] Back up the Production database and uploaded private/public files.
- [ ] Verify backup integrity and restore it to an isolated database.
- [ ] Confirm the exact Hostinger document root and deploy target before transferring any build.
- [ ] Prepare the reviewed static Vite build from the same commit; Production does not require a Node process.
- [ ] Schedule the rollout and notify Platform/Company Staff that their dashboard login will need renewal after the access-version migrations.
- [ ] Define the rollback owner, decision trigger and communication path.
- [ ] Run the rollback sequence first on Staging and verify application boot, migrations, staff access and existing Owner/Flutter journeys.

### Rollback order

1. Stop or disable Company/Platform dashboard writes during the rollback window.
2. Restore the application code to the last known compatible release.
3. Only after confirming that the old code no longer reads the new `access_version` columns, roll back the three migrations **if and only if** they are still the latest three migrations in that deployment batch:

```bash
php artisan migrate:status
php artisan migrate:rollback --step=3 --force
php artisan migrate:status
```

4. If any later migration has been added, do not use `--step=3` blindly. Recalculate the rollback batch from the actual migration table and reviewed release history.
5. The tenant-contact backfill rollback removes only rows tracked as created by the migration. On installations where the older implementation ran without the tracking table, the down migration deliberately preserves existing grants rather than risking deletion of manually assigned permissions.
6. Restore the database backup only if the migration rollback is not safe or data integrity checks fail. A full restore can discard writes made after the backup; obtain the incident owner’s approval and preserve any required post-backup records first.
7. Verify login, company isolation, Owner/Flutter journeys and logs before reopening traffic.

## 8. Production Go/No-Go

Production may proceed only when all are true:

- [ ] Latest local SQLite full suite passes after the final commit.
- [ ] Latest MySQL 8.4 full suite and migrations pass on a real Runner or isolated MySQL 8.4 test database.
- [ ] Composer validate/audit, Pint, NPM audit and Vite/TypeScript build pass on the same SHA.
- [ ] Staging migration rehearsal and rollback drill pass.
- [ ] Staging Platform/Company browser acceptance passes for every role.
- [ ] Actual Flutter contract/device test passes.
- [ ] Production backup and restore evidence is recorded.
- [ ] Product owner has approved any still-open property ownership, Primary Owner transfer, booking suspension, privacy, retention, quota/billing or other business rules required for the release.
- [ ] A written Go decision names the exact SHA, migration batch, backup reference, deployment owner and rollback owner.

**Current state:** NO-GO. No Production migration or deployment has been performed by this runbook.
