# RENTO — Packages & Technology Stack

**Inventory date:** 2026-11-16  
**Code inventory baseline:** `main @ 22c52215310dee1fb56cc43514ed677dd2613872` (documentation refresh commits follow; dependency inventory is unchanged by those docs-only commits)

> هذا الملف يفرق بين الاعتمادات المثبتة فعلًا والاقتراحات المستقبلية. تم فحص `composer.json` و`composer.lock` و`package.json` و`package-lock.json` على main. لا يعني اقتراح Package أنها مثبّتة أو معتمدة للتنفيذ.

## 1. Current application stack

| Layer | Current choice | Role |
|---|---|---|
| Runtime | PHP `^8.3` | Backend runtime requirement |
| Backend | Laravel `^13.17` (locked `v13.40.0`) | REST API, admin web shell, jobs, notifications, storage |
| Authentication | Laravel Sanctum `^4.0` (locked `v4.3.3`) | Flutter personal access tokens and protected API |
| Database | MySQL in the reported local environment; production connection must be verified | Relational product data |
| Admin view | Laravel Blade + TypeScript modules | Internal dashboard |
| Build | Vite `^8` (locked `8.3.5`) | Static asset compilation |
| Styling | Tailwind CSS `^4` (locked `4.3.4`) | Dashboard styles |
| Type checking | TypeScript `^6` (locked `6.0.3`) | Admin source checks |
| Test framework | Pest `^5.3` (locked `5.3.5`) | Backend feature tests |
| Code style | Laravel Pint `^1.27` (locked `1.32.1`) | PHP formatting |
| API path | `/api/v1` | Versioned Flutter API |
| Admin path | `/admin` | Internal administration |
| Deployment assets | `public/build` | Static assets; no Node server required to serve the dashboard |

The admin dashboard is not a React, Vue, Inertia or separate SPA project. The optional `@laravel/multiplex` package pulls React into the lockfile as part of its own tool dependency tree; React is not a direct dashboard dependency.

## 2. Direct Composer dependencies

### Production requirements

| Package | composer.json constraint | composer.lock version | Status |
|---|---:|---:|---|
| `laravel/framework` | `^13.17` | `v13.40.0` | Installed |
| `laravel/sanctum` | `^4.0` | `v4.3.3` | Installed |
| `laravel/tinker` | `^3.0` | `v3.0.2` | Installed |

### Development requirements

| Package | composer.json constraint | composer.lock version | Purpose |
|---|---:|---:|---|
| `fakerphp/faker` | `^1.23` | `v1.24.1` | Test data |
| `laravel/boost` | `^2.2` | `v2.10.4` | Developer tooling |
| `laravel/pail` | `^1.2.5` | `v1.2.7` | Log viewing |
| `laravel/pao` | `^1.0.6` | `v1.1.5` | Developer tooling |
| `laravel/pint` | `^1.27` | `v1.32.1` | PHP formatting |
| `mockery/mockery` | `^1.6` | `1.6.15` | Test doubles |
| `nunomaduro/collision` | `^8.6` | `v8.9.5` | Console test output |
| `pestphp/pest` | `^5.3` | `v5.3.5` | Test runner |
| `pestphp/pest-plugin-laravel` | `^5.0` | `v5.0.1` | Laravel testing integration |

The lockfile also contains transitive dependencies and development packages (including PHPUnit and Pest plugins). Those are not direct application dependencies; use Composer's lockfile as the exact resolution record.

## 3. Direct NPM dependencies

| Package | package.json constraint | package-lock version | Purpose |
|---|---:|---:|---|
| `@tailwindcss/vite` | `^4.0.0` | `4.3.4` | Tailwind Vite integration |
| `concurrently` | `^10.0.3` | `10.0.6` | Local development processes |
| `laravel-vite-plugin` | `^3.1` | `3.2.0` | Laravel/Vite integration |
| `tailwindcss` | `^4.0.0` | `4.3.4` | CSS framework |
| `typescript` | `^6.0.3` | `6.0.3` | TypeScript |
| `vite` | `^8.0.0` | `8.3.5` | Build tool |
| `@laravel/multiplex` | `^0.4.1` optional | `0.4.5` | Optional development process tool |

Do not add a frontend framework unless the product owner changes the current Blade + TypeScript architecture.

## 4. Existing Laravel capabilities — use before adding packages

The application already uses Laravel-native capabilities for:
- Sanctum token authentication.
- Authorization middleware and role checks.
- Form Requests and validation.
- API Resources.
- Database Notifications.
- Queue Jobs for FCM dispatch.
- Filesystem storage and private document access.
- Eloquent relationships and migrations.
- Admin activity logging implemented in project code.
- FCM HTTP v1 sender and device-token management implemented in project code.
- Commission settings/campaigns and deposit configuration implemented in project code.

These are important: do not install another package to duplicate working project-specific code unless a documented gap justifies it.

## 5. Recommended packages — conditional, not installed

| Package | Potential use | Recommended decision |
|---|---|---|
| `spatie/laravel-permission` | Granular platform/company roles and permissions with Teams | Added to `composer.json`/`composer.lock` on `main` by PR #26 as `^8.0` (resolved `8.5.0`); Teams enabled with `team_foreign_key=company_id`. Composer install/audit and SQLite + MySQL migrations/tests passed in CI run 43766964797. Merged to `main`; not yet installed or migrated on production. |
| `spatie/laravel-activitylog` | Rich model-level activity history | Defer. The project has its own admin write activity log. Current v5.1.5 requires PHP 8.4+ and Laravel 12/13; do not install on a server whose PHP version is below 8.4. |
| `spatie/laravel-medialibrary` | Centralized media collections/conversions | Optional later. Current 11.x supports Illuminate 12/13 and requires extensions such as exif and fileinfo; image conversions also need suitable image tooling. Current custom property/photo storage is already implemented. |
| `barryvdh/laravel-dompdf` | PDF contracts/receipts | Candidate for Phase 2/3. Prove Arabic font rendering, RTL, pagination and signature layout before production use. |
| `maatwebsite/excel` | Excel exports/imports | Candidate for admin reports. Version 4.0.6 lists PHP 8.3 and Laravel 12/13 support; inspect the current Packagist security advisory and run `composer audit` before adoption. |
| `laravel/scout` | Search abstraction and indexing | Defer until database search/indexes are insufficient. Evaluate database/collection mode first, then Meilisearch or Typesense only with an operational reason. |
| `kreait/laravel-firebase` | Firebase Admin SDK integration | Do not replace the existing FCM HTTP v1 sender without a concrete missing capability. Version 7.2.1 lists PHP 8.3–8.5 and Laravel 11–13 compatibility. |
| `laravel/reverb` | Real-time WebSockets for chat | Candidate only after checking hosting support for a persistent process, ports, TLS and process supervision. Otherwise use a managed real-time service. |
| `laravel/ai` | AI search/support/recommendations | Phase 7 only. Current v1.4.0 lists PHP 8.3+ and Laravel 12/13. Define privacy, provider, model, cost ceilings and human review first. |
| `laravel/cashier` | Stripe billing/subscriptions | Do not install for Kashier. Laravel Cashier is Stripe-oriented; implement a dedicated Kashier Payment Sessions adapter instead. |

## 6. Package verification references

- [Spatie Permission prerequisites](https://github.com/spatie/laravel-permission/blob/main/docs/prerequisites.md)
- [Spatie Teams Permissions](https://spatie.be/docs/laravel-permission/v8/basic-usage/teams-permissions)
- [RENTO Company Workspace Control Matrix](31-COMPANY-WORKSPACE-CONTROL-MATRIX.md)
- [Spatie Activitylog requirements](https://spatie.be/docs/laravel-activitylog/v5/requirements)
- [Spatie Media Library requirements](https://github.com/spatie/laravel-medialibrary/blob/main/docs/requirements.md)
- [Laravel Scout documentation](https://laravel.com/docs/13.x/scout)
- [Kreait Laravel Firebase on Packagist](https://packagist.org/packages/kreait/laravel-firebase)
- [Laravel Reverb documentation](https://laravel.com/docs/13.x/reverb)
- [Laravel AI SDK documentation](https://laravel.com/docs/13.x/ai-sdk)
- [Laravel Cashier documentation](https://laravel.com/docs/13.x/billing)
- [Laravel DomPDF releases](https://github.com/barryvdh/laravel-dompdf/releases)
- [Laravel Excel on Packagist](https://packagist.org/packages/maatwebsite/excel)

Compatibility above is a research snapshot, not a guarantee for the production server. Re-check package constraints against the actual PHP CLI/web runtime and run Composer dependency resolution and security audit before installation.

## 7. Installation governance

Before any new dependency:
1. Identify the missing requirement and why native Laravel/project code is insufficient.
2. Verify active maintenance, supported Laravel/PHP range, license and security advisories.
3. Check PHP extensions and server/runtime requirements.
4. Verify it will not duplicate an existing service or schema.
5. Add the package in a dedicated, reviewable change and commit lockfile updates.
6. Add tests covering the integration and failure paths.
7. Document config, secrets, workers, deployment and rollback.
8. Do not install a package only to make the architecture diagram look complete.

**Current package action:** no additional package installation is approved by this inventory.

## 8. CI runtime and dependency audit

The GitHub Actions pipeline uses:
- `actions/checkout@v7`
- `actions/setup-node@v7` with Node 24
- `npm ci` to install the exact dependency graph from `package-lock.json`
- `composer audit --locked` and `npm audit --audit-level=high`

Verified in [CI run #491](https://github.com/mazensabry2712/Rento/actions/runs/43644644251): Composer reported no security vulnerability advisories and NPM reported zero vulnerabilities. This is a point-in-time result; repeat after every dependency change.


## 9. RENTO Google and Egyptian phone validation

The current API does not require `google/apiclient` or `propaganistas/laravel-phone` to support the requested flows:
- `App\\Services\\Auth\\GoogleIdTokenVerifier` verifies the RS256 signature against Google's published X.509 certificates and checks issuer, audience/authorized party, expiry, issued-at, subject and verified email.
- `App\\Rules\\EgyptianMobilePhone` validates local and international Egyptian mobile formats.

The owner installed the two proposed Composer packages locally, but the package changes were not committed into the repository lockfile as of this snapshot. The source code uses its own verifier/rule, so the current GitHub `composer.json` and `composer.lock` remain the authoritative install set. Do not add unused dependencies just because they were installed in a local working tree.
