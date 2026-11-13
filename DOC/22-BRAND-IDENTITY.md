# RENTO — Brand Identity and Technical Naming

## Approved product name

- Arabic app/store name: **RENTO**
- English brand and technical identifier: **RENTO**
- Arabic customer-facing copy should use **RENTO**. English technical identifiers, package names, config names, and code classes should use **RENTO** or lowercase **rento**.
- Do not use the previous product name in new UI, emails, Postman assets, or documentation.

## Renamed backend identifiers

- Laravel application name: `Rento`
- Application configuration: `config/rento.php`
- Environment keys: `RENTO_ADMIN_NAME`, `RENTO_ADMIN_EMAIL`, `RENTO_ADMIN_PASSWORD`, and `RENTO_VIEW_DEDUP_MINUTES`
- Notification class: `App\\Notifications\\RentoNotification`
- Landing assets: `rento-landing.css` and `rento-landing.js`
- Postman files: `Rento-API.postman_collection.json` and `Rento-Local.postman_environment.json`

## Existing integrations deliberately preserved

- The REST prefix `/api/v1`, route paths, JSON fields, user roles, event types, database tables, and model fields are contracts used by Flutter. They are not branding labels and must not be renamed as part of this visual/product rename.
- The current administrator login email and password are preserved so the existing admin account is not silently replaced or locked out. Change those credentials only as a separate, planned account migration.
- The existing MySQL database name may still be `sms_ark`. Keep the current `DB_DATABASE` value until the database is backed up and migrated; pointing the application at a new empty database would make existing app data appear missing.
- Historical Phase 0 audit records retain the paths and database values that were true when the audit was written.

## Remaining environment and repository steps

1. Rename the GitHub repository from `sms_ark` to `rento` in **Settings → General → Repository name**. Then update the local remote:
   ```powershell
   git remote set-url origin https://github.com/mazensabry2712/rento.git
   ```
2. Rename the local Herd project folder from `C:\\Herd\\sms_ark` to `C:\\Herd\\rento`. Herd will then use `http://rento.test`; update the local `.env` value to `APP_URL=http://rento.test`.
3. Update the deployed environment before the next deployment: use `APP_NAME=RENTO` and the `RENTO_*` keys shown in `.env.example`. Preserve the existing admin email/password values when copying them to the new keys. After changing environment values, clear Laravel's cached configuration.
4. The Flutter application is maintained in a separate repository and is not included in this backend repository. Its Android/iOS display name, launcher label, splash screen, store listing name (**RENTO**), and app icon must be updated in that Flutter project separately.

## Local Postman

After renaming the local Herd folder, import the new RENTO collection and environment. The environment uses `http://rento.test/api/v1`.
