# RENTO — Definition of Done & Acceptance Gates

**Applies to:** Backend API, Admin Dashboard, integrations and operational changes.

## 1. A Feature is not Done because a screen or route exists

A Feature can be marked Done only when the relevant layers are implemented, tested and documented. If a layer is not applicable, record why.

## 2. Backend API gates

- [ ] Requirement and acceptance criteria are written.
- [ ] Existing code and API contract were inspected before changes.
- [ ] Database schema, relations, indexes and constraints are reviewed.
- [ ] Migration is backward-compatible where practical and includes rollback notes.
- [ ] Form Request validation covers required, optional and conditional fields.
- [ ] Authorization covers authenticated state, role, approval, ownership and record state.
- [ ] API Resource exposes only fields approved for the caller.
- [ ] State transitions are explicit and reject invalid/repeated transitions.
- [ ] Multi-record changes use transactions.
- [ ] Race-sensitive operations use DB constraints/locking and are tested on a representative DB engine.
- [ ] External callbacks/webhooks are authenticated and idempotent.
- [ ] Secrets and sensitive personal/financial data are not logged or returned.
- [ ] Error responses are consistent and documented.

## 3. Admin Dashboard gates

- [ ] Page is registered in the existing dashboard architecture.
- [ ] All visible data comes from protected, real APIs.
- [ ] Search, filters, sorting and pagination behave correctly.
- [ ] Detail screens show the context required for the decision.
- [ ] Actions have clear loading, success, error and empty states.
- [ ] Destructive/high-risk actions require confirmation and reason where applicable.
- [ ] Backend remains the authority for permissions and validation.
- [ ] Admin activity is recorded without logging secrets or request bodies.
- [ ] Sensitive fields/files are masked or restricted by role.
- [ ] Layout works with the established dashboard design system and path prefix.
- [ ] Keyboard and responsive behavior are usable.

## 4. Automated test gates

Required where relevant:
- [ ] Happy path.
- [ ] Unauthenticated access.
- [ ] Wrong role.
- [ ] Pending/unapproved/blocked account.
- [ ] Wrong owner/requester or cross-user data access.
- [ ] Validation failures and missing fields.
- [ ] Invalid/repeated state transitions.
- [ ] Pagination and filters.
- [ ] API response privacy and field allowlist.
- [ ] File privacy and invalid uploads.
- [ ] Transaction rollback.
- [ ] Concurrency and duplicate submissions.
- [ ] External service failure/retry.
- [ ] Webhook signature/idempotency.
- [ ] Regression tests for existing Flutter API behavior.

Run targeted tests, then the complete Pest suite on SQLite and MySQL 8.4 (or the closest production-compatible MySQL version). CI should also run Pint and the TypeScript/Vite build. Report exact test count, assertions and run link.

## 5. Integration and operational gates

| Integration | Required evidence |
|---|---|
| Database | Migration on target-compatible engine, indexes and rollback plan |
| Queue | Worker is running, retries/failed jobs are monitored |
| Mail/OTP | Actual message delivery and expiry/one-time use verified |
| Firebase/FCM | Credentials secured, valid token gets push, invalid token is handled |
| Storage | Public/private paths tested, unauthorized download denied |
| Payment | Verified webhook, duplicate event, failure, refund and reconciliation tested |
| Maps | Coverage, coordinates, distance accuracy and provider cost checked |
| Realtime | Persistent process/hosted service, TLS, reconnect and authorization tested |
| AI | Provider errors, rate/cost limits, privacy and human review tested |

A successful unit/feature suite does not prove a real device, provider account, payment, SMTP, worker or production deployment is working.

## 6. Documentation gates

- [ ] DOC/09 updated for API request/response/status/error changes.
- [ ] DOC/18 updated for field names, types, required/optional status and enums.
- [ ] DOC/21 updated for Admin navigation, fields and actions.
- [ ] DOC/28 updated for business-policy decisions.
- [ ] DOC/24 Tracker updated with status, commit/PR and evidence.
- [ ] Package changes reflected in composer/package manifests and DOC/25.
- [ ] Deployment/configuration changes documented, without secrets.

## 7. Release and deployment gates

- [ ] Changes are on reviewed `main` commit.
- [ ] CI is green.
- [ ] Production database backup exists and restore path is known.
- [ ] Production PHP extensions/runtime and DB target are verified.
- [ ] Incoming migrations and destructive effects are reviewed.
- [ ] Static assets are built and versioned.
- [ ] Environment secrets/configuration are set securely.
- [ ] Deployment and rollback steps are written.
- [ ] Staging smoke tests pass.
- [ ] Production smoke tests are performed after deployment.
- [ ] Live production commit and result are recorded.

Never use `migrate:fresh`, `db:wipe`, destructive seeding or `git clean` as a deployment shortcut on user data.

## 8. Status transition rules

- **Not started → In progress:** scope, dependencies and owner assigned.
- **In progress → Partial:** a subset is implemented but at least one acceptance gate remains.
- **Partial → Done:** all applicable gates pass and evidence is recorded.
- **Done → Reopened:** a regression, changed requirement or failed operational check is discovered.

## 9. Evidence record

Every completed Tracker row should reference:
- PR/commit.
- CI run.
- Feature test names or test output.
- Staging/production smoke test evidence as applicable.
- API/Admin documentation update.
- Operational owner for external integration.

## 10. Verified CI database matrix

As of 2026-11-14, workflow [run #479](https://github.com/mazensabry2712/Rento/actions/runs/43644001049) passed:
- SQLite: 303 tests / 1,888 assertions.
- MySQL 8.4: migrations successful; 303 tests / 1,888 assertions.
- Pint and Admin TypeScript/Vite build passed.

Do not infer Production readiness from CI alone. Confirm the actual hosting MySQL version and perform a backed-up Staging migration rehearsal and real service smoke tests before release.


## 11. Dependency audit evidence

The GitHub workflow currently checks Composer and NPM dependencies with `composer audit --locked` and `npm audit --audit-level=high`. The latest recorded success is [run #491](https://github.com/mazensabry2712/Rento/actions/runs/43644644251): no Composer security advisories and zero NPM vulnerabilities at the time of the scan. Repeat these checks on every dependency update and before commercial release.


## 12. Company Workspace and Platform Staff acceptance gates

For any Company/Platform authorization change, also require:

- [ ] Platform identity is separate from legacy operational `role:admin` and public Flutter roles.
- [ ] Platform request checks active Platform Membership, scoped token ability, current membership-version ability and exact `platform.*` permission.
- [ ] Company request checks active Company Membership, active Company, current membership-version ability, Company Team context and exact `company.*` permission.
- [ ] Company resource query and binding prove the resource belongs to the current `company_id`; client-supplied IDs/roles never establish scope.
- [ ] Staff cannot assign permissions they do not currently hold or target a protected/equal-or-higher member.
- [ ] Permission changes and their audit event are committed in the same transaction; failed audit persistence rolls back the permission change.
- [ ] Tenant contact data requires the explicit `company.bookings.view_tenant_contact` permission, separate from viewing/responding to bookings.
- [ ] Suspending/reactivating a Platform or Company Membership invalidates prior credentials; stale token and stale web-session regression tests exist.
- [ ] Platform/Company audit responses use field allowlists and omit credentials, private network metadata and unapproved personal data.
- [ ] Private company photos require the correct Bearer token, active workspace and resource permission.
- [ ] Protected dashboard API calls use scoped Bearer tokens without sending a separate browser web-session cookie; web login/refresh/logout retain web-session and CSRF protection.
- [ ] Migration up/down behavior is tested on SQLite and the production-compatible MySQL version, including existing manual permissions and rollback.

The current implemented scope and outstanding decisions are tracked in DOC/24 and DOC/31. The operational execution steps are in DOC/32. A prior SQLite pass or historical CI run does not satisfy current-head/MySQL/Staging release gates.
