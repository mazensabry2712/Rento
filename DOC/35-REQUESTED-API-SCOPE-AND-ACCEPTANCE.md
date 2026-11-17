# RENTO — Requested API Scope & Acceptance Specification

**Date:** 2026-11-17  
**Scope:** Laravel REST API + internal Admin workflows required by the latest product brief.  
**Baseline:** Current reviewed code baseline remains `4948a152a2ccc371a1636f1976d4311c4518703e`; subsequent main commits reviewed in this task are documentation-only.  
**Status:** Working acceptance specification. See the later dated implementation sections and DOC/24 for current source status and verification gates. This document does not imply Flutter or Production verification.

> This is the authoritative implementation brief for the newly requested scope. It supplements DOC/09 (API contract), DOC/18 (screen-field mapping), DOC/24 (task tracker), DOC/26 (implementation plan), DOC/28 (business decisions), and DOC/34 (Kashier payment design). Any item marked Proposed/Blocked is not an existing API feature.

## 1. Non-negotiable implementation rules

0. **Repository workflow:** All implementation and documentation work is committed directly to the existing `main` branch, as explicitly requested. Do not create feature branches or pull requests unless the product owner explicitly changes this instruction. Before every write, re-read the current main SHA and use an expected-SHA/fast-forward update; never force-push or overwrite concurrent work. Direct commits to main do not imply Production deployment.

1. Backend/API work only. Flutter is an existing client; coordinate contract changes but do not modify its source/build here.
2. Preserve current routes, request keys, response envelopes, authorization behavior, and working workflows. Prefer additive fields, endpoints, nullable columns and compatibility aliases.
3. Do not delete or repurpose `monthly_price`, `deposit_amount`, `deposit_terms`, existing booking fields, existing photo categories, or current moderation states without a reviewed migration and a backward-compatibility plan.
4. Do not treat booking approval as a completed rental, a commission debt, or payment.
5. Never accept payable amounts, user IDs, owner IDs, moderation state, account status, role, gender, room availability or payment success as trusted client values.
6. Keep identity-card files and other verification documents in private storage. Never expose raw document paths or public URLs.
7. Every feature needs authorization, validation, ownership isolation, concurrency handling, auditability where sensitive, automated tests, API documentation and rollback review.
8. No Production migration, deploy, credentials change, or live payment is included in this scope document.
9. Features involving sensitive personal data, payments, commissions, rental contracts or legal eligibility remain blocked until the corresponding decisions in DOC/28 are approved.

## 2. Historical baseline and gaps at scope intake

The following table records the baseline observed when the requested scope was first captured. It is historical context and is superseded by the source implementation snapshots in sections 16–18 and the current endpoint/field contracts in DOC/09 and DOC/18. Do not treat the listed gaps as current without checking the later implementation sections.

| Area | Existing baseline | Required addition / gap |
|---|---|---|
| Guest discovery | `GET /api/v1/properties` is public | Public property detail currently sits inside the authenticated route group; move the same read URI to the public group with a safe public resource. |
| Authentication | Email/password Sanctum register/login/logout/me | Google identity-token sign-in and safe account-linking flow are not present in the reviewed route contract. |
| Profile | Core profile and avatar; encrypted national-ID attribute; StudentProfile relation | Add missing education/contact fields and general private identity-document workflow for Owner as well as Student. |
| Student details | Existing college lookup/profile field | Add university and academic year; preserve existing college field as the current faculty/college mapping. |
| Property price | Existing `monthly_price` | Preserve as a compatibility alias while exposing explicit rent amount in new contract. |
| Deposit | Fixed `deposit_amount` plus `deposit_terms`, snapshotted into Booking | New requested default is one month of the selected rental price, subject to approved offer rules. |
| Rooms | Property has aggregate room/capacity fields | No per-room entity is established in the reviewed Property model. |
| Property media | Categorized property media exists | Add room-linked media and multiple images per room/space without breaking existing photo routes. |
| Location | Governorate/city/district/address description, coordinates and floor fields exist | Require/validate the requested listing location fields and define public-vs-private address exposure. |
| Gender matching | User gender and property housing type exist | Enforce compatible audience on details/booking; exact listing audience enum must be mapped without changing old housing types. |
| Owner dashboard | Owner property and booking routes exist; general Admin metrics exist | Add owner-scoped combined listings/statistics payload and filters; do not call accepted bookings “current residents”. |
| Support/social | No verified public support/social settings API in reviewed route list | Add Admin-managed public contact/social settings and a support form/ticket endpoint. |
| Payment | Kashier is approved and DOC/34 describes Hosted Checkout | No payment code, migration, webhook receiver or Flutter checkout handoff is implemented. |

This is a code/documentation baseline review, not a claim that the user-facing Flutter screens or Production have been tested.

## 3. Guest browsing and progressive authentication

### 3.1 Public read access

Keep the existing URI `GET /api/v1/properties/{id}`, but move the read route out of the Sanctum-only group and expose only approved, published properties.

The public resource may expose:
- public title, description, property type and approved images;
- rent display amount and approved deposit summary/offer;
- public amenities, room summaries, capacity summary and broad location;
- governorate, city, district, and map coordinates only at the approved precision;
- moderation-safe availability state.

The public resource must not expose:
- owner national ID, identity documents, email or private phone numbers;
- exact apartment/building/unit address when the owner has not consented to public disclosure;
- internal admin notes, rejection reasons, moderation metadata or private booking records;
- private student/tenant data or other users' activity.

Authenticated users may receive additional fields only when their role and relationship authorize them. Keep the existing response envelope and field meanings. Add tests proving that public access works and private owner/contact data stays hidden.

### 3.2 Guest action gate

Browsing/search/detail is public. Any write action remains protected by the existing authentication and account-approval rules. For an unauthenticated action, return the established 401 response consistently; Flutter should preserve the pending action and send the user to sign-in, then retry only after the user confirms the action. Do not silently create a booking, favorite, report or payment on the user's behalf after login.

### 3.3 Google sign-in

Proposed additive endpoint: `POST /api/v1/auth/google`.

- Accept a Google ID token; never trust a client-supplied email as proof of identity.
- Verify signature, issuer, audience/client ID, expiry and verified-email claim against Google's current server-side verification rules.
- Use the stable Google subject identifier as the provider identity key; store it uniquely and securely.
- Do not auto-link an existing password account solely because the email strings match. Require an authenticated account-link flow or equivalent verified proof.
- Do not allow Google sign-in to select or create an Admin role.
- Apply the existing role, approval, blocked-account and rate-limit rules.
- New accounts must complete the required profile before normal product actions. If the existing pending-approval model blocks normal Sanctum access, issue a short-lived, restricted onboarding grant/token that can call only profile-completion and required document-upload endpoints. It must not authorize property, booking, favorite, report, company or payment actions.
- Completing the profile does not bypass required account moderation.

Required tests: invalid/expired token, wrong audience, unverified email, duplicate Google subject, existing account not silently linked, pending/blocked account, onboarding-token scope, token expiry and role escalation attempts.

## 4. User profile, verification and contact fields

### 4.1 Student profile additions

Add:
- university;
- faculty/college (preserve the existing `college` field/API mapping);
- academic year;
- optional student smoking status (`smoker` / `non_smoker`), nullable when not disclosed;
- optional guardian/parent phone;
- optional secondary/additional phone.

Keep common fields and existing profile response keys stable. Use lookup endpoints for controlled university/faculty values if the product chooses normalized catalogs; otherwise validate bounded text and normalize whitespace. Academic year must be a controlled value with an agreed list.

### 4.2 Identity documents

Support private identity-document submission for Student and Owner. Reuse the existing protected document pipeline where safe; do not create a second publicly accessible upload mechanism.

Document metadata should include owner, document type, storage disk/path, original filename (sanitized), MIME, size, checksum, submitted/reviewed timestamps and reviewer reference. Restrict viewing/download to the subject and specifically authorized reviewers. Apply file-type/size limits, malware scanning where available, retention/deletion policy and audit logs. Never put an identity image in a public property-photo collection.

### 4.3 Religion field — legal/privacy gate

Religion is sensitive personal data. It must not be added to ordinary profile responses, analytics or matching until Egyptian legal/privacy review confirms the permitted basis, notices, explicit consent requirements, purpose, access restrictions, retention and any required regulatory approvals. The owner’s optional housing preference (all / Muslim-only / Christian-only) has the same gate. If counsel does not approve collection/use, omit both fields and do not infer religion from names, documents or other attributes.

## 5. Property listing, rent and location

### 5.1 Location

At property submission validate:
- governorate;
- district/neighborhood;
- detailed address;
- floor number.

Keep city, coordinates, property moderation and existing fields. Preserve current optionality or aliases where old clients rely on them; new submissions can enforce the new required fields after a compatibility rollout. Keep the full address private by default and define a separate public location representation.

### 5.2 Rent and deposit

- Keep `monthly_price` as the legacy source/response field until all clients are migrated.
- New API contract may expose `rent_amount` as an alias with explicit currency and pricing period.
- The requested default deposit is one month of the applicable rent. Calculate it on the server; the client cannot submit a different computed amount.
- When a booking is created, snapshot rent, deposit rule, approved deposit offer and final deposit amount so later property edits cannot alter historical booking terms.
- Preserve `deposit_terms` and existing promotional/offer functionality. Define deposit offers as an explicit, auditable rule (who can create/approve, start/end, calculation, eligibility and resulting amount), not an unvalidated free-text amount override.
- For room/bed rentals, the applicable deposit basis must be the selected room/bed rent, not automatically the whole property rent.
- Existing properties with a manually configured fixed deposit need a reviewed backfill/transition policy; do not silently rewrite historical values.

## 6. Per-room inventory and media

Introduce a separate Room entity related to Property. Proposed room fields:
- room number/name and display order;
- pricing unit: `room` or `bed`;
- rent amount and currency/period;
- bed count/capacity;
- window, balcony, air-conditioner, fan;
- private bathroom flag;
- desk and wardrobe flags;
- active/available state;
- timestamps and soft-delete/audit behavior as appropriate.

Each room can have multiple photos. Keep property-level spaces such as living room, kitchen, bathroom, exterior and other common areas. A photo must identify either a property-level space or a room plus room number/reference; never rely only on a client-entered filename.

Booking must identify the selected room and, for bed-priced inventory, the allocated bed/quantity. Capacity checks and reservation locking must be transactional to prevent two users booking the same bed/last place. Preserve existing property-level booking behavior for properties without rooms during migration. Do not make existing bookings require a Room foreign key.

Required tests: cross-property room ID, owner authorization, duplicate room number policy, invalid prices/capacity, multiple photos, unauthorized photo retrieval, room deletion with historical bookings, concurrent last-bed booking and legacy property-only booking.

## 7. Gender/audience eligibility

The property listing needs an explicit audience rule that is independent from the legacy `housing_type` until a mapping is proven. Proposed values: `all`, `male_only`, `female_only`.

- Check the rule server-side in property detail personalization and again at booking creation.
- Do not rely on Flutter filtering as security.
- A user with missing/incomplete gender must complete the relevant profile before requesting gender-restricted housing.
- Never reveal another user's sensitive profile data in a conflict response.
- Company/Owner/Broker and admin access to manage the listing does not make them eligible as a renter.
- Keep a policy for non-student tenants explicit; do not assume their gender or bypass the check.

Required tests: male-to-female rejection, female-to-male rejection, matching allowed, all allowed, missing gender blocked on restricted listing, modified client payload ignored and old housing types continue to behave as before.

## 8. Commissions and release versions

Do not mix the release-one student charge with the proposed release-two percentage commissions.

### Release 1 — student service fee

Current brief states: a student fee of EGP 50 after a 50% discount. Treat EGP 50 as the provisional final payable amount only if the product owner confirms that interpretation and defines the pre-discount reference price, trigger, payer, tax/fee disclosure and refund rules. No payment is initiated until that confirmation is recorded in DOC/28.

### Release 2 — percentage model

Future model proposed in the brief:
- Broker: 15%–20% of one month's rent, with negotiation.
- Broker submits a proposed offer; status is `pending_review` until Admin approval; it must never be auto-accepted or chargeable while pending.
- Owner commission: 25% under a separately defined agreement.
- Student: 25% of the selected bed rent or the full room rent, according to the selected pricing unit.

These percentages have unresolved questions: whether values are inclusive/exclusive of gateway fees and taxes; who owes each fee; whether broker and owner charges can coexist; the exact base and trigger; what happens on partial periods, cancellation and refund; whether they are deducted from or added to rent; and whether “25%” applies to one month or another period. Do not encode these as simultaneously payable or collectible until approved.

Use immutable commission policy/version snapshots on the relevant payable transaction. Do not overwrite historic commission settings. A pending broker offer is a proposal, not a payable commission. Commission debt must not be created merely because a booking was submitted or approved.

## 9. Kashier payment integration

Kashier is the selected gateway. The approved design is in DOC/34:
- server-created Payment Sessions v3 and Hosted Checkout;
- backend-calculated payable amount;
- server-only merchant credentials;
- Flutter receives only a RENTO payment reference and checkout hand-off;
- webhook HMAC validation, idempotency, provider status verification and reconciliation;
- refund workflow only after policy approval.

Kashier payment APIs are additive and must not alter existing booking/commission endpoints. Wallet/Fawry availability must be verified against the actual merchant account; Fawry is not proven by Sandbox. Do not collect the rent or deposit through Kashier until RENTO's collection/custody model and legal/payment role are approved.

## 10. Owner combined listings and statistics screen

The owner screen has two tabs: **My Listings** and **Statistics**. This is a Flutter screen layout requirement; backend must provide reliable, owner-scoped data without changing the existing property-list route.

Proposed additive endpoints:
- `GET /api/v1/owner/dashboard` — summary counts and occupancy metrics;
- `GET /api/v1/owner/dashboard/properties?status=...` — filterable counts/list summary or reuse existing owner list with additive filters;
- retain existing owner property list/detail/create/update/submit endpoints.

Statistics definitions:
- total properties owned by the authenticated owner;
- student-designated properties currently approved and visible;
- hidden/unavailable/booked properties, clearly separated from rejected/under-review;
- properties pending moderation;
- rejected properties;
- pending booking requests;
- accepted booking count;
- occupied capacity and total capacity, with explicit denominator.

Do not label accepted bookings as “students currently living with owner”. Until Rental/Check-in exists, label this metric “accepted booking requests”. A true resident count requires active Rental records and check-in confirmation. Occupancy must be calculated consistently from available bed/room capacity; do not divide property counts by student counts.

Every count and list filter must use the same visibility/state rules and be tested against known fixtures. Company workspaces must remain company-scoped and must not leak into the individual owner's totals unless explicitly designed.

## 11. Support and public social links

Add Admin-managed public contact settings for:
- WhatsApp support number/link;
- TikTok;
- Facebook;
- Instagram;
- support email;
- optional general phone.

Proposed public read endpoint: `GET /api/v1/public/contact-settings`. Return only active, validated public links; never expose API keys, SMTP credentials or internal settings.

Add a support form/ticket endpoint. The product must choose whether guest tickets are allowed; if so, rate-limit, validate a contact channel, add spam protection and avoid exposing ticket data. Authenticated users can see only their own tickets; assigned support staff use a separately authorized Admin workflow. Store category, subject, message, attachments (private), priority, status and timestamps. WhatsApp is an external contact channel, not proof that a support ticket was created.

## 12. Proposed additive API contract (not implemented)

Exact routes/resources should follow current controller and response conventions after code review. Proposed route map:

| Method | Proposed endpoint | Purpose |
|---|---|---|
| GET | `/api/v1/properties/{id}` | Public safe detail of approved listing; same URI, new public access |
| POST | `/api/v1/auth/google` | Verify Google ID token and begin sign-in/onboarding |
| GET | `/api/v1/profile/completion` | Current onboarding requirements |
| PATCH | `/api/v1/profile/completion` | Complete missing profile fields |
| POST | `/api/v1/profile/documents/identity` | Submit private identity document (subject to policy) |
| PATCH | `/api/v1/profile/contacts` | Optional guardian and secondary phone |
| GET | `/api/v1/lookups/universities` | University lookup if normalized catalog is adopted |
| GET | `/api/v1/owner/dashboard` | Owner-scoped metrics |
| GET | `/api/v1/owner/dashboard/properties` | Filtered listing counts/data |
| POST | `/api/v1/properties/{property}/rooms` | Create room |
| PATCH | `/api/v1/properties/{property}/rooms/{room}` | Update room |
| DELETE | `/api/v1/properties/{property}/rooms/{room}` | Archive/delete under booking-history rules |
| POST | `/api/v1/properties/{property}/rooms/{room}/photos` | Upload multiple room photos |
| POST | `/api/v1/support/tickets` | Submit support request |
| GET | `/api/v1/support/tickets` | List own tickets |
| GET | `/api/v1/public/contact-settings` | Public social/support links |

Room CRUD should be owner/company-authorized. Company endpoints, if required, must be separate and company-scoped using existing membership permissions; never reuse an individual owner route without a policy check. All routes are proposals until implemented and added to DOC/09.

## 13. Delivery order

| Phase | Scope | Priority | Exit requirement |
|---|---|---|---|
| A | Contract/baseline audit, guest-safe details, role/owner isolation and backward compatibility | P0 | Existing tests pass; public details expose no private fields |
| B | Google sign-in/onboarding, profile fields, optional phones, identity documents | P0/P1 | Token verification, restricted onboarding, privacy and approval tests |
| C | Property location validation, rent/deposit calculation/offer snapshots, room inventory and room media | P1 | Legacy properties/bookings still work; race-safe capacity tests |
| D | Gender/audience filtering and owner two-tab statistics | P1 | Server-side eligibility and metric definitions pass |
| E | Support ticket form and Admin-managed public contact/social settings | P1 | Spam protection, authorization, public settings sanitization |
| F | Kashier payments and immutable financial ledger | P1, blocked by finance decisions | Merchant test/live gates, webhook/refund/idempotency tests, legal approval |
| G | Release-two commission negotiation and percentage commission model | P2, release 2 only | Signed business rules, review workflow and immutable commission snapshots |

Do not start Phase F charging or Phase G commission collection before the open decisions in DOC/28 have been approved.

## 14. Required security/privacy controls

- Rate-limit Google sign-in, public support, document uploads, room-photo uploads and guest reads.
- Validate image MIME by content, size, dimensions and ownership; strip unsafe metadata where appropriate.
- Encrypt sensitive identifiers and restrict document access using private storage and signed/authorized downloads.
- Apply data minimization, purpose notices, retention/deletion and audit access to identity documents.
- Never expose private owner contact details to guests by default.
- Enforce owner/company scoping on every room, photo, dashboard and booking query.
- Apply database transactions/locks to last-bed availability and duplicate payment/session creation.
- Verify payment callbacks server-side; never trust client redirects or status.
- Keep secrets in server environment/secret store only.
- Religion and housing religion preference remain disabled until legal/privacy clearance and documented explicit consent where required.

## 15. Definition of Done

A feature is Done only when:
1. Existing behavior and Flutter contract are preserved or an explicit compatible additive contract is documented.
2. Database migration is forward- and rollback-reviewed and safe for existing production data.
3. Form Requests, policies, API Resources and validation are in place.
4. Happy path, invalid input, unauthenticated, forbidden, cross-owner, cross-company, duplicate and concurrency tests pass as applicable.
5. SQLite and MySQL 8.4 CI pass on the exact commit.
6. DOC/09, DOC/18, DOC/24, DOC/26 and DOC/28 are updated where applicable.
7. Staging smoke test and Flutter contract/device handoff are recorded.
8. Production migration/deploy is separately approved and backed up.

A documentation update is not implementation. A route without tests is not Done. A Sandbox payment is not proof of Fawry Live availability.


## 16. Source implementation status on main — 2026-11-17

The additive implementation is recorded in DOC/09 and DOC/18. It includes guest-safe property details, Google onboarding, student education/contact/smoking-status data, private identity/student-verification uploads with upload-only re-submission tokens, room inventory and room/space photos, room/bed booking snapshots, matching-gender student housing, deposit defaults/owner offers, owner dashboard filters/statistics, Admin-managed public contact/social links, support tickets, broker offer review and a gated Kashier integration.

The following are still not release-complete:
- Flutter action continuation after login and UI for the new features.
- Google Cloud Client ID and actual Google sign-in device handoff.
- Kashier merchant keys, webhook registration and Live-enabled wallet/Fawry confirmation.
- Final financial payer/base/trigger/refund/custody decisions; release-two collection remains inactive.
- Actual social/WhatsApp contact values to be entered by Admin.
- Legal/privacy approval for religion and any related matching.
- Test, Pint, migration execution, MySQL/SQLite CI, Flutter contract/device and Staging verification (the owner asked to run tests separately).

## 17. Non-negotiable working rule

All RENTO implementation and documentation updates are committed directly to `main`. Do not create feature branches or Pull Requests unless the owner explicitly changes this instruction. Re-read the latest main SHA before each write and use a fast-forward/expected-SHA-safe update. Never force-push. Do not deploy to Hostinger/Production until the owner explicitly approves after completion.

 

## 18. Company room inventory and booking concurrency — 2026-11-17

Company-managed properties now have workspace-scoped room inventory endpoints and room-associated photo uploads. The server enforces workspace membership, company view/update permission, audit logging, room/property ownership, booking-history protection, minimum one room, and room-derived price/capacity invariants.

Public search and capacity filters calculate remaining spots from active rooms and approved booked beds; individual Owner and Admin availability changes lock the property to serialize with booking approvals. Changing property type is blocked while pending/approved booking requests exist, preventing a request from bypassing the original student-housing eligibility policy.

This is not marked acceptance-complete until tests, migrations, MySQL/SQLite CI, Flutter integration and staging verification are run. No Production migration or deployment has been performed.

 

Room lifecycle acceptance now distinguishes initial conversion from normal maintenance: the first room cannot be introduced after legacy booking history exists, while additional rooms may be added to an already room-based property. A room with booking history cannot be deleted; linked photos and the final room must be removed/retained appropriately. Inactive room photos are hidden from public media and blocked by the public photo endpoint.


Room/media endpoints now apply API-level rate limits: public property photo access 120/minute, owner/company photo uploads 10/minute, and owner/company room mutations 30/minute. Identity and student verification uploads remain 5/minute.


Favorites now use the same active-company and student gender-audience rules as public discovery. Google onboarding describes common and role-specific fields separately. Already-approved identity and student verification documents cannot be silently re-opened by upload; rejected files can be re-submitted with the restricted upload-only token. This remains unverified by tests or Flutter contract checks in this batch.

 

The registration and Google onboarding endpoints accept an optional FCM device token while keeping the account pending and without issuing a full application token. Admin identity/student document decisions and account approval/blocking use the existing NotificationDispatcher for in-app notifications and FCM delivery when configured. Flutter must handle the new event types; current-batch device delivery has not been tested.

 

The restricted pending-login response now contains the rejected document reason(s) keyed by upload field, alongside the upload-only token and required upload list. This lets Flutter guide re-submission without granting access to the rest of the application. FCM registration is accepted during ordinary registration and Google profile completion so moderation notifications can be delivered before normal login.


## 19. Support ticket intake and triage hardening — 2026-11-17

The API now supports the complete ticket metadata and private attachment contract additively:
- Tickets carry a category (general, account, verification, property, booking, payment, technical, other) and an Admin-managed priority (low, normal, high, urgent).
- Public and authenticated submissions may include up to three private JPG/JPEG/PNG/PDF attachments, each up to 5 MB. Files are stored on the private local disk and attachment metadata is kept in a separate table.
- Authenticated submissions bind the ticket to the authenticated user and use account contact details; guests still provide a name and at least one contact channel.
- Only approved accounts are bound as authenticated ticket owners. Restricted tokens for pending document re-submission do not acquire this optional authentication behavior; users without approved account access submit through the public guest form and provide contact details.
- Ticket owners can download only attachments belonging to their own tickets. Admins can download attachments through the protected Admin route. API payloads expose metadata and authorized download URLs, never storage paths or public file URLs.
- Admin inbox filters include category and priority. Admin updates support category, priority, status, approved-Admin assignment and replies; customers cannot set their own priority or assignee.

Implementation is additive and does not change the current ticket submission route. Registered-user replies and actual status changes send the established notification event types through NotificationDispatcher; guest tickets have no account recipient. This source change has not been run through migrations, Pest, Pint, SQLite/MySQL CI or Flutter/Admin UI verification at the owner's request.


## 20. Admin support inbox — 2026-11-17

The internal Admin dashboard now has a dedicated `تذاكر الدعم` page at `/admin/support-tickets`. It uses the existing Admin Bearer-token transport and supports status/category/priority/search filters, pagination, ticket details, contact information, private attachment downloads, triage updates, approved Admin assignment and replies. A protected `GET /api/v1/admin/support-tickets/assignees` endpoint supplies only approved legacy Admin accounts and the current Admin ID for the assignment selector.

The support inbox UI and assignee API are source-implemented. Remaining acceptance gates are browser verification, the TypeScript/Vite build, API migrations/tests and the still-undecided support owner, working hours, response SLA and escalation process. No test, build, migration execution, CI, staging or production deployment was run for this change.


## 21. Admin identity document review screen — 2026-11-17

A dedicated `/admin/identity-documents` page is now available in the internal Admin dashboard. It uses the existing protected Admin identity-document API to list Student/Owner/Broker identity cards, filter by review status and user role, search by name/email/phone, inspect owner and file metadata, download the private document, approve it or reject it with a recorded reason. Identity review remains distinct from student enrollment verification and final account activation.

The UI is source-implemented. Remaining gates are privacy/retention policy approval, real browser review, and the requested TypeScript/Vite build, API tests and migration/CI verification. No tests, builds, migrations, CI or deployment were run for this change.


## 22. Admin public contact settings screen — 2026-11-17

A dedicated `/admin/contact-settings` page now lets legacy Admin users manage WhatsApp, support email, Facebook, Instagram and TikTok through the existing Admin contact-settings API. WhatsApp accepts the existing API's phone-number or HTTPS-link formats; social links remain HTTPS-only; blank values clear saved public values. The screen displays a preview of the public links returned by the controller and preserves the existing `/api/v1/contact` client contract.

The screen is source-implemented. Remaining release gates are entering the real approved business contact details, checking the public endpoint from the actual client, and running the requested UI/API verification. No build, tests, migrations, CI or deployment was run for this change.


## 23. Admin payment monitor and broker offer review — 2026-11-17

The Admin dashboard now provides two additional workflows over existing APIs:
- `مدفوعات Kashier` at `/admin/payments` is a read-only monitor for payment status/date filters, local payment IDs, merchant/provider references, amounts, mode, user/booking context and safe webhook-event metadata. It deliberately has no collection, refund, retry or merchant-settings mutation controls and does not expose raw webhook payloads or credentials.
- `عروض السماسرة` at `/admin/broker-offers` lists pending/approved/rejected broker commission proposals and supports approval or rejection with a reason. An approval records the decision for that reviewed case only; it does not create a debt, commission ledger entry or payment.

The pages are source-implemented. They do not unblock the Kashier collection feature or the release-two commission model. Remaining gates include financial payer/base/trigger/refund/custody decisions, merchant credentials and Live-method entitlement, plus requested build/test/browser verification. No tests, builds, migrations, CI or deployment were run for these changes.


### Broker offer decision notifications — 2026-11-17

On a successful Admin review, the offer's broker receives `broker_commission_offer_approved` or `broker_commission_offer_rejected` through the existing NotificationDispatcher. The notification is stored in-app and FCM is queued only when configured. It carries the offer ID, review status, offered percentage and optional property ID; a rejection also includes the recorded reason in the message. Dispatch happens after the review transaction commits. These events inform the broker of the case decision and do not make the proposal payable or authorize collection.


## 24. Private document checksum metadata — 2026-11-17

New uploaded identity cards, student-enrollment documents and support-ticket attachments now receive a server-calculated SHA-256 (`checksum_sha256`) alongside their private storage metadata. The migration adds nullable fields to `user_documents` and `support_ticket_attachments`, preserving all existing rows. Authenticated/admin upload flows calculate the checksum before saving; only authorized Admin document and support-ticket review responses expose it. The user-facing support-ticket attachment response does not include the checksum, and no public file path or URL is exposed.

Existing legacy files are not read or rewritten by the migration; their checksum remains `null` until re-upload. This is checksum/integrity metadata, not malware scanning; malware scanning and retention/deletion policy still require an operational solution and approved policy. Source-only update: no migration run, tests, Pint, Vite build, CI or deployment was performed.

Admin identity-card, student-enrollment document and support-ticket attachment review screens now display the server-calculated checksum to authorized Admin reviewers. Historical null checksums are labeled as unavailable; ordinary user-facing ticket responses do not expose them.


## 25. Optional student smoking status — 2026-11-17

The Student profile now supports an optional `smoking_status` field with the API values:
- `smoker`: مدخن
- `non_smoker`: غير مدخن

The field is nullable and is not required during registration or Google profile completion. It is stored on `student_profiles`, may be updated through `PATCH /api/v1/profile`, and is returned only to the authenticated student who owns the profile. It is not exposed in public listings, favorites or another user's booking data. Any future roommate-matching feature must define an explicit sharing/visibility choice before using this value to recommend or disclose it to other users.

An additive migration adds the nullable column without rewriting existing student profiles. Acceptance checks cover registration persistence, profile updates, rejection of invalid values, and rejection of attempts by non-student roles. The code is on `main`; migration execution, test execution, Pint, Flutter UI integration and CI verification remain pending.


## 19. Rental lifecycle — phase 1 implemented on main

A dedicated rentals table/model and additive API now sit beside the existing Booking workflow. An approved Booking remains approved; it does not become a Rental automatically. Individual Owner/Broker or authorized Company booking staff may propose a start date and optional end date. The renter must explicitly confirm or decline. Only one pending or confirmed Rental proposal may exist per Booking at a time; declined/cancelled proposals remain as history and can be replaced.

Phase 1 includes:
- immutable copies of Booking rent and deposit snapshots;
- tenant list/detail/confirm/decline APIs;
- individual Owner/Broker list/propose/cancel-pending APIs;
- company-scoped list/propose/cancel-pending APIs guarded by existing workspace permissions and mutation locking;
- Admin read-only list/detail APIs, status summaries and an Admin navigation/page for monitoring;
- in-app/push notification dispatch for proposal and decision events;
- authorization boundaries, duplicate protection and date validation covered by new feature tests.

This phase deliberately does not implement check-in/out, actual occupancy activation, contracts/e-signatures, cancellation after renter confirmation, rent collection, deposit custody/refunds, commission accrual, owner payout or a financial ledger. Those are separate roadmap items and must retain their own legal/financial decisions. Do not treat confirmed as checked in or as evidence that funds changed hands.


## 20. Rental handover and occupancy release — phase 2 implemented on main

The Rental lifecycle now includes two-party check-in and check-out records. One rental party submits a structured handover; the opposite rental party confirms or disputes it. A disputed handover leaves Rental state unchanged; only the original submitter can revise it, retaining attached evidence and requesting confirmation again.

Check-in captures cleanliness, keys, furniture, appliances, optional electricity/water meter readings, condition notes and private photos. Opposite-party confirmation transitions Rental from confirmed to active. Check-out captures returned keys, furniture completeness, a damage-reported flag, cleanliness, optional meter readings, notes and private photos. Opposite-party confirmation transitions Rental from active to completed.

Company-managed Rentals expose the same flow inside the matching workspace. All company mutations revalidate the active workspace and booking-response permission inside the same database transaction as the handover operation. An employee on the company side cannot confirm or dispute a handover submitted by another employee on that same side; the other rental party must respond.

Private evidence images are stored on the local private disk, validated as JPEG/PNG/WebP, up to 10 MB each, at most five per upload and ten per handover. The backend stores original display name, MIME, size and SHA-256; ordinary resources do not expose storage paths. Rental parties and Admin have distinct protected download endpoints.

On confirmed check-out, the backend stamps bookings.occupancy_released_at and recalculates availability. Capacity and remaining-spots queries exclude occupancy-released bookings, while Booking status remains approved for historical records and accepted-booking statistics. This avoids permanently consuming a room/bed after a completed stay without rewriting its original Booking.

**Still outside this phase:** monetary damage assessment; refund/retention of the deposit; rent collection; late payment/default/overdue states; post-confirmation cancellation; extensions/renewals; legal contract/e-signature; owner settlement and the complete financial ledger. The added tests and migration require local execution, MySQL 8.4/CI verification, Pint, Flutter contract/device E2E and Staging rehearsal before this phase is accepted as release-ready.


### VIEWING-01 — Viewing appointments

- Property owner/company manager creates explicit future viewing time windows.
- Student/Tenant can browse public available slots and request an appointment.
- Owner/company manager can approve or reject a request; appointment conflicts are prevented under database locks.
- Requester can cancel before start and request a reschedule for a confirmed appointment; the new slot is reserved until manager approval.
- Owner/company manager can cancel or complete an appointment after its scheduled end.
- Company actions remain workspace-scoped and require the existing booking view/respond permissions.
- Admin read-only queue endpoint and internal Admin monitoring screen are available. Flutter E2E remains open.
- Automatic availability, working hours, advance notice, no-show and cancellation cutoffs require an explicit product decision.
