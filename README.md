# Rento Backend

**رينتو (Rento)** is a student-housing and apartment discovery platform. This repository contains the Laravel backend API used by the separate Flutter mobile client.

## Stack
- Laravel 13
- PHP 8.3+
- Laravel Sanctum bearer authentication
- REST JSON API under `/api/v1`
- Pest feature and unit tests
- GitHub Actions CI (PHP 8.4, SQLite in-memory)

## Roles
- `student`: student registration, college details, and verification document.
- `tenant`: renter account and property discovery.
- `owner`: property listings, photos, amenities, and booking requests.
- `admin`: internal moderation role; public registration is not allowed.

New accounts start as `pending`. Only approved accounts can sign in and use protected APIs.

## Implemented capabilities
- Authentication, profile, avatar, OTP password reset, and password change.
- Student verification documents and administrator review.
- Owner property drafts, photos, amenities, submission, moderation, and availability.
- Public property discovery, filters, sorting, pagination, and favorites.
- Booking requests for students/tenants and owner decisions.
- Database notifications, FCM device-token management, and queued FCM HTTP v1 delivery.
- Property reports, administrative flags, and deduplicated property views.
- Internal Arabic RTL Admin Dashboard built with Laravel Blade, Vite, and TypeScript.
- Admin workflows for users, property moderation and availability, bookings, student documents, reports, and amenity management.
- Commission policy controls (percentage/fixed, EGP, basis, payer and frequency), promotional discounts, launch 100% waiver, and a preview calculator.
- Admin activity log and CMS management for Ads and Legal Tips, with a public content read endpoint.

## Local setup
1. Install PHP 8.3+, Composer, Node.js, and MySQL or SQLite.
2. Run `composer install`.
3. Copy `.env.example` to `.env` and configure the database and mail transport.
4. Run `php artisan key:generate`.
5. Run `php artisan migrate --seed`.
6. Run `php artisan serve`.

The default local Postman environment uses `http://sms_ark.test/api/v1` for Laravel Herd. When running `php artisan serve` instead, change `base_url` to `http://127.0.0.1:8000/api/v1`.

## Tests
Run the full suite:

```bash
php artisan test --compact
```

CI runs migrations and tests against SQLite in-memory using PHP 8.4.

## Postman
Import:
- `postman/SMS-Ark-API.postman_collection.json`
- `postman/SMS-Ark-Local.postman_environment.json`

Follow `postman/README.md` for execution order and required local values.

## Firebase Push
Database notifications work independently of FCM. Real push delivery additionally requires:
- `FIREBASE_PROJECT_ID`
- `GOOGLE_APPLICATION_CREDENTIALS` pointing to a Service Account JSON file stored outside Git
- A running Laravel queue worker

A successful backend test run does not prove delivery to a physical device; test with a configured Firebase project and a real Flutter installation.

## Scope and rollout notes
The Flutter application remains a separate deliverable. Reviews, deep-link domain association, and viewing appointments remain roadmap items pending the product decisions documented in DOC/13-DECISIONS-AND-OPEN-QUESTIONS.md.

The commission module stores policy and promotional campaigns, and can preview the amount after discount. It deliberately does not create a payable commission or charge a user merely because a booking request is approved. A verified lease-completion event and an approved payment collection method are required before activating a real commission ledger. The commission rate is not preset to a market-wide percentage; an administrator must configure the rate and terms for Rento.

The new admin tables are introduced by a normal Laravel migration. Back up the production database and review the migration before running php artisan migrate --force on Hostinger. Do not use migrate:fresh or migrate:refresh on production.

## Brand
The official Arabic app name is **رينتو** and its English/technical brand is **Rento**. See [DOC/22-BRAND-IDENTITY.md](DOC/22-BRAND-IDENTITY.md) for the technical rename and safe migration steps.

## Documentation
Start at [DOC/README.md](DOC/README.md). The API contract is in [DOC/09-API-CONTRACT.md](DOC/09-API-CONTRACT.md), field mapping in [DOC/18-SCREEN-FIELD-MAPPING.md](DOC/18-SCREEN-FIELD-MAPPING.md), and implementation status in [DOC/14-IMPLEMENTATION-PLAN.md](DOC/14-IMPLEMENTATION-PLAN.md).
