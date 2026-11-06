# SMS Ark — Postman

## Import
1. Import `SMS-Ark-API.postman_collection.json`.
2. Import and select `SMS-Ark-Local.postman_environment.json`.
3. Set `admin_password` in the environment to the same value configured by `SMS_ARK_ADMIN_PASSWORD` in your local `.env`. Do not commit real credentials.
4. Start Laravel with `php artisan serve` and confirm the local Admin account was seeded.

## Recommended run order
1. **00 - Setup & Admin Login**: run `01 - Login Admin` first; it stores `admin_token`.
2. **01 - Owner Account Approval Cycle**: run requests 01 → 08 in order. The collection generates a unique owner email and national ID; registration should return `pending` and no token; login before approval should return `403 account_pending`.
3. **02 - Owner Property Approval & Cancellation**: run requests 01 → 11 in order. It creates one property that is approved and a second property that is cancelled with a reason.
4. **03 - Tenant Account Approval Cycle**: run requests 01 → 03 in order.
5. **04 - Student Registration & Document Review**: choose a local JPG/PNG/PDF in request 01 before sending; then run requests 02 → 06. Account approval and student-document approval are separate decisions.
6. **05 - Block User & Verify Access Is Revoked**: run this last for the owner flow; the block action revokes the saved owner token. Expected results are 401 for the old token and 403 `account_blocked` for a fresh login.
7. **06 - Profile & Password**: the profile requests require an approved, unblocked owner token; run them before blocking the owner. Password-change and OTP reset requests use the tenant test account.

## OTP with local mail logging
The local configuration often uses `MAIL_MAILER=log`, so OTP will not arrive in a real inbox. After running Forgot Password, read `storage/logs/laravel.log` and copy the four-digit OTP into the collection variable `otp_code`. Run Verify OTP; its response automatically stores `reset_token`; then run Reset Password.

## API behavior verified against the current source

The collection includes response assertions for Booking list/detail/cancel, owner decisions, notification read operations, logout, and the Admin Reports workflow. Run each folder in order because later requests depend on IDs and tokens saved by earlier scripts.
- Registration: `POST /auth/register` → HTTP 201, user status `pending`, no token.
- Login: `pending` → HTTP 403 with `account_pending`; `blocked` → HTTP 403 with `account_blocked`; only `approved` receives a token.
- Admin user list filters: `status=pending|approved|blocked|all`, `role=student|tenant|owner`, `search`, `login_state=entered|never_entered`.
- Property review: create → submit → admin approve or cancel. Cancellation requires `reason`.
- Property publication status and `availability_status=available|rented` are independent.
- Student account approval and student verification-document approval are independent.
- Admin APIs require an Admin Bearer token; owner APIs require an approved Owner Bearer token.

## Local URL
The environment defaults to `http://sms_ark.test/api/v1` for Laravel Herd. When using `php artisan serve`, change `base_url` to `http://127.0.0.1:8000/api/v1`.
