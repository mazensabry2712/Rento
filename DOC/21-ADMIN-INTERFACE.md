# SMS Ark — Internal Admin Interface

## Decision

The administration interface is part of the Laravel application and uses **Vite + plain TypeScript** only. It does not use Vue, React, Inertia, a JavaScript UI framework, or a separate frontend repository.

The browser UI is built with native TypeScript and DOM APIs. Laravel Web Routes serve the page and handle session authentication, authorization, validation, and database access. The interface uses same-origin, session-protected routes under /admin. These routes are internal dashboard endpoints and are not part of the Flutter API contract at /api/v1.

## Authentication

- POST /admin/session authenticates only accounts with role=admin and status=approved.
- Laravel regenerates the session ID after login.
- GET /admin/session/me returns the authenticated administrator's safe profile.
- POST /admin/session/logout invalidates the session and regenerates the CSRF token.
- The admin.web middleware protects dashboard pages and dashboard data routes.
- Sanctum authentication and existing /api/v1 routes remain unchanged.

## Initial dashboard

The first delivery includes the administrator login, responsive Arabic RTL layout, navigation shell, database-backed dashboard overview, and recent property and booking lists.

Navigation between dashboard sections uses regular same-origin Laravel web links. The Users, Properties, Bookings, Student Verification, Reports, and Amenities destinations are scaffolded. Their search, pagination, moderation, and CRUD workflows are not yet implemented.

## Visual tokens

The dashboard uses one light palette only. The brand action color is #1A1A1A.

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

## Hosting

Run npm install and npm run build on the development machine, then deploy the Laravel application and compiled public/build assets. Production serving requires PHP and static assets only; no Node.js process is needed on Hostinger Premium. The TypeScript compiler and Vite are build-time tools only.
