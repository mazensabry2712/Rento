# RENTO — Internal Admin Interface

## Architecture

The internal administration dashboard is served by the Laravel application at /admin and is built with Vite + plain TypeScript. It does not use Vue, React, Inertia, or a separate frontend repository. The Blade view is a small document shell that loads resources/js/admin.ts; the dashboard modules are kept under resources/js/admin/.

Vite and TypeScript are build-time tools. The Hostinger production server serves PHP and the compiled static assets from public/build; it does not need a Node.js process.

The admin frontend resolves the hosting path prefix from the current `/admin` URL, so its internal routes and API requests work both at the domain root and when served through a `/public` URL prefix.

## Authentication and API access

- POST /admin/session authenticates an approved legacy Admin account or an approved Business account with an active Platform Membership through Laravel's web guard; the resulting redirect and access scope depend on the account's actual authorization.
- GET /admin/session/me returns the authenticated Admin or Platform Staff member's safe profile and capabilities.
- POST /admin/session/logout revokes any remaining tokens named `rento-admin-dashboard`, invalidates the web session, and regenerates the CSRF token. Other personal API tokens for the same administrator are preserved.
- The web-session login verifies approved status and either the legacy Admin role or an active Platform Membership; Platform Staff session state includes the membership access version. It regenerates the session ID and issues a scoped Sanctum dashboard token directly in the response; it does not make a second public API login request.
- The dashboard keeps the Bearer token in session storage for the current tab. When a new tab/session has a valid web admin session but no stored API token, a CSRF-protected POST /admin/session/token issues a replacement token. The route is available only behind the approved-admin web middleware.
- Legacy operational Admin APIs remain protected by auth:sanctum, account.approved, and role:admin. Central Platform APIs instead require auth:sanctum, account.approved, platform-dashboard token ability, active Platform Membership, current membership version and the explicit platform.permission middleware.
- admin.activity records successful admin write requests without storing request bodies, passwords, tokens, or document contents.
- Flutter API routes and existing owner/student/tenant flows remain separate from the internal web dashboard.

## Platform staff and company workspaces

The central platform console is served through the existing internal Admin surface, but Platform Staff are not ordinary `role:admin` accounts:

- A Platform Staff account is a Business identity with an active Platform Membership and a limited Platform Role. It receives access only to the central company/staff/audit surfaces explicitly allowed to that role; it does not inherit operational user/property/booking moderation pages.
- The current ready-made platform roles are Company Viewer, Company Operator and Platform Auditor. The role assignments are fixed in code; a general custom Platform Role Builder and wider Support/Finance/Property Moderator modules are not implemented.
- Platform Staff login is separate from Flutter public login. Business-only staff do not receive a public mobile token.
- The Company Dashboard uses a separate `/company` shell and Company APIs. Each request checks the active Company Membership, Company status, token membership version, Team context and endpoint permission.
- Dashboard API calls that carry scoped Bearer tokens deliberately omit browser web-session cookies. Admin login/session refresh/logout keep using the web session and CSRF protection; API authorization remains tied to the explicit token.
- Company staff, property, booking, settings and audit screens are capability-gated in the UI, while the server repeats authorization on every protected API request.
- Membership `access_version` invalidates stale Company/Platform tokens and web sessions after a status change. A reactivated account must sign in again to receive a current credential.
- Company Settings currently allow only the company name and public contact email/phone. This is not a general settings/entitlements builder.
- These central/company dashboard endpoints are internal web contracts; they are not additions to Flutter's public `/api/v1` user-facing contract. See DOC/31 for the permission matrix and release boundaries.


## Implemented dashboard modules

| Module | Current capabilities |
|---|---|
| Overview | Database-backed totals for all public account roles (student, tenant, owner, broker); user/property/booking moderation summaries; pending review count; aggregate recorded property views and favorites; recent activity lists; role/type/status breakdowns and six-month booking trend charts |
| Users | Search, role/status filters, profile details, approve, block with reason, and token revocation through the existing moderation API |
| Properties | Search across the full result set, status/type/housing/availability filters, full details including floor, elevator, deposit calculation and installment breakdown, approve/reject with reason, and availability changes for approved properties |
| Bookings | Admin-only list and details with requester, governorate, owner phone, property floor/elevator, saved deposit snapshot, duration, status, and date filters |
| Student verification | Search and review-state filters, secured file access, approval, and rejection with reason |
| Reports | Status/property filters, manual administrative flags, and resolution updates with an admin note |
| Amenities | Global active/inactive/used summaries; search by ID, Arabic/English name and icon; active-state and usage filters; pagination; create/edit/activate/deactivate; linked-property counts; safe deletion blocked while any property (including soft-deleted records) still references the amenity |
| Commissions and campaigns | EGP commission policy with percentage/fixed amount, basis/frequency/payer; validated effective campaign dates; campaign search, active filters and pagination; highest-discount-only preview; ledger search/status/date filters and pagination; separate estimated/due/paid summaries; read-only ledger until verified lease completion and an approved payment method |
| Ads and Legal Tips | Localized ads/legal tips; search by title/body/ID; type, locale, and publication-state filters; 25-row pagination; published/scheduled/expired/disabled status; summary metrics; CRUD and quick enable/disable; JPG/PNG/WEBP upload (5 MB max), HTTP(S) image URLs, target links, live preview, sort order, and validated publication windows; public read endpoint remains /api/v1/content |
| Reviews | Pending/approved/rejected moderation; search by review/booking ID, reviewer name/email, property and comment; filters by property, rating and date range; status summaries; 25-row pagination; full review, booking and reviewer details; moderator/date/rejection-reason audit; approve and reject with a required reason |
| Integrations | Central view for Google Sign-In, Firebase Cloud Messaging and Kashier. Google Web Client ID can be configured and toggled by Admin; Firebase retains encrypted Service Account management, device and broadcast operations; Kashier displays server credential readiness and can test the selected merchant mode's available payment methods without exposing secrets. |
| Activity log | Admin-only audit feed with search by log ID/admin identity/path/IP/status; filters by administrator, write operation, and date range; 50-row pagination; activity totals, distinct administrator count, and latest activity; displays administrator email, method, path, status, source IP, and timestamp |
| Platform companies | Central company list/create/status lifecycle, limited to Super Admin and Platform Operator/Viewer capabilities |
| Platform staff | Create/list/change role/status for the three fixed platform roles; staff management remains Super Admin-only |
| Platform audit | Sanitized central audit feed for permitted platform staff; internal company/user metadata is allowlisted |
| Company workspace | Separate company shell for scoped staff, property, booking, settings and audit workflows; capabilities are derived from active membership permissions |

## CMS publication behavior

- The admin list supports `type`, `locale`, `search`, and `status` filters. Search checks the title, body, and numeric content ID.
- Status filters distinguish enabled records from items currently published, scheduled for the future, or expired. The summary is scoped to the chosen type and locale, not the current search term or status filter.
- A record is publicly visible only while `is_active = true`, after `starts_at` (or immediately when null), and before `ends_at` (or indefinitely when null).
- Partial updates validate the effective start/end range by combining submitted values with values already stored; changing one date cannot invalidate the other.
- CMS writes are covered by the existing admin activity middleware. No new database migration or Flutter-facing API contract is introduced by the dashboard improvements.

## Activity log coverage and privacy

- The audit feed records successful administrative API write requests only: POST, PUT, PATCH, and DELETE responses below HTTP 400.
- It intentionally does not record read-only GET requests, failed/validation-denied writes, login/logout activity, request bodies, uploaded file contents, passwords, authorization headers, or API tokens. It is an operational change history, not a complete authentication/security event journal.
- Each record contains the administrator reference, operation, HTTP method, API path, response status, source IP, user-agent metadata, and timestamp. The user-agent is retained for internal troubleshooting but is not returned in the activity-list API.
- The admin-only list supports search by log ID, status code, operation, method, API path, source IP, administrator name, and administrator email; filters by administrator, operation, and inclusive date range; and stable newest-first pagination of 50 rows.
- Summary counts are scoped to the selected filters and show matching events, distinct administrators, and the latest matching activity. The administrator selector contains admin accounts only.
- API access is protected by Sanctum, approved-account status, and the admin role. No database schema or Flutter API contract is changed by the activity-page improvements.

## Booking administration boundary

The dashboard exposes booking search, filters, recent activity, and read-only details. It does not approve or reject owner booking requests: that remains an owner decision in the existing Booking contract. Pending bookings are therefore shown as awaiting the owner's response, not as an administrative task, and are excluded from the dashboard's pending-admin-action total. Administrative cancellation or override requires an explicit product policy and a separate audited workflow. The booking detail view displays the deposit snapshot captured when the request was created; it does not substitute the property's current deposit settings.

## Dashboard metric definitions

- The user total and role chart include every public registration role: student, tenant, owner, and broker. Administrator accounts are excluded from customer/account acquisition totals.
- Property views are the sum of the existing `properties.views_count` counters. They represent recorded deduplicated view events under the configured tracking window, not unique people or page sessions.
- Favorites are the total saved-property records currently stored in `favorites`; this is a cumulative saved-record count, not a count of unique active users.
- Pending reviews, student documents, property approvals, user approvals, and open reports are administrative queues. Pending booking requests are not, because only the listing owner can decide them.
- The overview does not display platform revenue or completed-rental counts. Booking approval and estimated commission entries are not proof of a completed lease or collected payment.

## Commission rules and financial safety

- A default launch campaign named عرض إطلاق RENTO is seeded with a 100% discount for all roles.
- Commission settings start disabled with a zero rate until RENTO explicitly chooses its policy. The system uses EGP.
- The configured rate can be a percentage or a fixed amount. The calculation basis, frequency, and payer are explicit settings rather than hidden assumptions.
- The preview endpoint calculates the amount after the active campaign discount. It is informational and does not create a financial obligation or payment.
- Approval of a booking request is not treated as proof that an actual lease has been completed.
- No commission ledger entry or payment is generated automatically until RENTO defines and records a verified lease-completion event and integrates an approved payment collection process.
- Existing commission entries are designed to retain a settings snapshot so later policy changes do not rewrite old calculations.
- Do not assume there is one mandatory commission rate for all Egyptian rental transactions. RENTO must publish its own clear terms after legal review.

## Review moderation workflow

- The default inbox opens on pending reviews; administrators can switch to approved, rejected, or all.
- Search covers numeric review and booking IDs, reviewer name and email, property title/code, and review comment. Property ID remains an explicit filter to avoid ambiguous numeric matches.
- Property ID, one-to-five rating, and inclusive submission date filters can be combined.
- Summary metrics show the matching review total, pending/approved/rejected counts, and mean rating. The selected status filter affects the list, while the summary retains all statuses matching the other filters.
- Each row exposes the property, reviewer identity, rating, comment preview, moderation state, moderator, decision timestamp, and rejection reason. The details view shows the full content and linked booking.
- Approve/reject remains available only to pending records. Rejection requires a reason; the backend rejects repeated decisions with HTTP 409.
- The admin-only resource may include the reviewer's email; the public review resource remains limited to approved-review display data.

## Reviews policy

- Only an approved student or tenant account can submit a review for a property connected to their own owner-approved booking.
- One review per user per property; rating is 1–5 and comment is optional.
- Reviews are private while pending/rejected and become public only after admin approval.
- Admin decisions are recorded with reviewer, administrator, timestamp, and a rejection reason when rejected.
- The current approved-booking condition proves owner acceptance, not completion of the rental term. A future verified lease-completion workflow can tighten eligibility.
- User edit/delete and owner/advertisement reviews are outside the current MVP. Deep links and viewing appointments remain pending in DOC/13-DECISIONS-AND-OPEN-QUESTIONS.md.

## Current known boundaries

- Existing operational Admin modules still use the legacy approved `role:admin` scope; they are not yet split into granular property/content/support/finance moderator roles.
- Platform Staff now use a separate active Platform Membership and fixed limited roles; this does not promote them to operational Admin.
- Company Staff permissions are membership/team-scoped and must be delegated explicitly. This is not a custom role builder or plan/entitlements system.
- Employee invitation links, forced password setup/recovery, and mandatory Super Admin MFA are not yet implemented.
- Primary Owner transfer, booking company snapshots, ownership-transfer workflows, and multi-company product policy remain open.
- Appointment scheduling, deep links, verified lease-completion/payment workflows remain outside the current dashboard MVP.
- Uploaded CMS images use Laravel's public disk; production must have the `public/storage` link available.

## Visual tokens

The dashboard uses one light palette only. `admin-theme.css` is retired and is not imported; the active tokens are in `admin.css`. The brand action color is #1A1A1A.

| Token | HEX |
|---|---|
| Canvas | #FFFFFF |
| Subtle | #F6F6F4 |
| Input | #F4F4F2 |
| Ink | #1A1A1A |
| Secondary text | #5E5E5E |
| Tertiary text | #6A6A6A |
| Placeholder | #8A8A8A |
| Border | #E6E6E4 |
| Divider | #ECECEA |
| Available | #157A45 |
| Available soft | #E7F6EE |
| Saved heart | #D23B3B |
| Danger | #B42318 |
| WhatsApp | #128C7E |
| Pending | #8A5A12 |
| Pending soft | #F6F1E6 |
| Map land | #E5EEE8 |
| Nav inactive | #8E8E8E |

## Deployment checklist

1. Back up the production MySQL database.
2. Pull the reviewed main commit on the Hostinger SSH project directory.
3. Install PHP dependencies if composer.lock changed.
4. Build static assets on a development/build environment using npm ci && npm run build, then deploy the resulting public/build directory. No Node.js runtime is required in production.
5. Review the new migration and run php artisan migrate --force only after confirming the backup and database target.
6. Update cached configuration with php artisan optimize:clear after any intentional environment change.
7. Verify /admin/login, the dashboard modules, admin API access, and a real mobile API flow. Do not use migrate:fresh, migrate:refresh, or production seeders for this rollout.


## Integrations administration

The Admin sidebar contains one **Integrations** page for the external services currently used by RENTO:

- **Google Sign-In:** the Web OAuth Client ID can be saved and enabled/disabled from the Admin page. The value is a public OAuth identifier, not a client secret. When no Admin-managed record exists, the API keeps the existing \`GOOGLE_CLIENT_ID\` environment fallback. An Admin-managed disabled record takes precedence and disables Google sign-in. The certificate connectivity test verifies that the server can reach Google's published signing-certificate endpoint; it does not validate the Client ID, Android package name, SHA-1 fingerprint, Firebase project or Flutter configuration.
- **Firebase Cloud Messaging:** the existing encrypted Service Account, enabled switch, connection test, device list, test push and broadcast tools remain available inside the same page. Private keys and device tokens are not returned to the browser.
- **Kashier:** the page reports the selected Test/Live mode and whether the required server-side credentials, webhook and redirect configuration are present. The test action retrieves the selected merchant's available payment methods. Kashier API keys and secret keys remain in server environment configuration and are never returned to the browser or editable client-side. The student-fee checkout feature remains governed by its separate server-side enable flag and approved financial policy.

The Payments page remains a transaction-monitoring screen; it is not replaced by the Integrations page. Existing Flutter authentication, Firebase notification, and Kashier checkout contracts remain unchanged except that Google ID-token verification now resolves its expected audience from the Admin-managed integration when one exists.


## Rental lifecycle phase 3 — cancellation and renewal audit history

The existing `/admin/rentals` detail dialog now displays read-only cancellation and renewal request histories returned by the protected Admin Rental API. Each record shows status, requester, responder, timestamps and the reason/notes or previous/proposed end dates. Admin remains an observer: no Admin action can accept or decline on behalf of either rental party. Check-in/check-out evidence and photo downloads retain their existing protected routes.

The screen update is source-only on `feature/rental-mutual-cancellation` and remains subject to the same Vite build, API tests, CI and staging gates as the backend phase 3 work.
