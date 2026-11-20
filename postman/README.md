# RENTO — Postman

## Import
1. Import `RENTO-API.postman_collection.json`.
2. Import and select `RENTO-Local.postman_environment.json`.
3. Set `admin_password` in the environment to the same value configured by `RENTO_ADMIN_PASSWORD` in your local `.env`. Do not commit real credentials.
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
The environment defaults to `http://rento.test/api/v1` for Laravel Herd. When using `php artisan serve`, change `base_url` to `http://127.0.0.1:8000/api/v1`.


## Support ticket flow

1. **10 - Support Tickets / 01 - Get Public Contact Settings**: verifies the public WhatsApp/social/email payload.
2. Run **02 - Submit Guest Support Ticket** for a JSON guest request, or **03 - Submit Guest Ticket With Private Attachment** and select a JPG/PNG/PDF file up to 5 MB. The collection saves the created support ticket ID.
3. Run **06 - Block User & Verify Access Is Revoked** only when finished with the owner profile flow; it revokes that saved owner token. Otherwise use the approved Owner token for the authenticated support requests.
4. Use **04–06** for authenticated owner ticket submission/history. The owner can download only files attached to the owner's own ticket.
5. Run **07–09** with the Admin token to filter tickets, inspect attachments, assign/triage and reply. The Admin download request requires an attachment ID captured by the Admin detail request.

Support attachments are stored privately. A guest has no account-owned ticket history; guest uploads are available to authorized Admin staff only. The collection-level base_url override has been removed so the selected environment's base_url is used. The included local environment points to Laravel Herd at http://rento.test/api/v1; change it to http://127.0.0.1:8000/api/v1 only when using php artisan serve.


6. Run **12–15** with the Admin and approved Owner tokens to verify that an Admin reply triggers `support_ticket_replied`, and a later status change triggers `support_ticket_status_updated` in the Owner's unread notifications. Keep the Owner account approved and unblocked until these requests finish.


## Identity document review

1. Open **11 - Identity Document Review / 01 - Admin List Pending Identity Documents** with the Admin token. When at least one pending identity card exists, the request saves the first `identity_document_id` in the collection variables.
2. Run **02 - Admin Download Private Identity Document** to confirm the file is delivered through the protected Admin endpoint.
3. Choose **03 - Admin Approve Identity Document** OR **04 - Admin Reject Identity Document** for that document. Do not run both against the same ID; reviewed documents cannot be reviewed a second time. Use a different pending document for the alternative action.
4. Identity approval is separate from student enrollment verification and final account activation. A user account still requires the independent moderation decision and, for students, approved enrollment verification.


## Kashier payment monitoring and broker offers

- **12 - Kashier Payment Monitoring**: run request 01 with the Admin token. If payment records exist, it saves the first ID in `payment_id`; run request 02 to inspect the payment and webhook-event records. This is a read-only Admin inspection flow. It does not create sessions, collect money or issue refunds.
- **13 - Broker Commission Offer Review**: requires the approved Broker token from `01 - Owner Account Approval Cycle / 13 - Broker Login After Approval` and the Admin token. Run requests 01–03 to submit a 17.5% offer, approve it, and confirm `broker_commission_offer_approved`. Then run requests 04–06 to submit a second offer, reject it with a reason, and confirm `broker_commission_offer_rejected`. The two decisions use different offer IDs. Both notifications are in-app; FCM is queued only if configured. Approval remains case-specific and does not create a payable ledger entry or payment.


## Room seat and whole-room booking

The collection folder **14 - Room Seat & Whole-Room Booking** covers the new physical-bed API.

1. Use an approved owner token and set `property_id` to an approved, available property.
2. Run **01 - Owner List Rooms And Beds** to inspect existing room inventory. Or run **02 - Owner Create Room With Whole-Room Discount** to create a test room; copy its returned room ID and bed IDs.
3. Run **03 - Student Get Property And Bed Availability**. Copy an available `rooms[].id` to `room_id` and one available `rooms[].beds[].id` to `room_bed_id`.
4. Run **04 - Student Request Specific Bed** with the approved Student token. The request uses `booking_mode=bed` and explicit `bed_ids[]`.
5. Use a separate free room for **05 - Student Request Entire Room**. A whole-room request reserves every active bed and applies the owner-configured percentage only when the room uses `pricing_unit=bed`.
6. Run **06 - Owner List Pending Seat Bookings**, then approve the bed booking with **07** or reject the whole-room booking with **08**. A pending request already reserves its selected beds, so do not try to reuse the same bed in another active booking.

Collection variables to set/capture: `property_id`, `room_id`, `room_bed_id`, `seat_booking_id` and `whole_room_booking_id`. If a request returns HTTP 422 because a bed was reserved by another pending request, refresh the property details and choose a different available bed.

Legacy clients can still send `room_id` and `beds_count` without `booking_mode` or `bed_ids`; the backend automatically allocates beds for per-bed rooms. This folder tests the explicit new contract.
