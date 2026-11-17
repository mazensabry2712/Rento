# RENTO — Kashier Payment Integration Design

**Decision date:** 2026-11-17  
**Provider:** Kashier (كاشير)  
**Provider decision:** Approved  
**Integration design:** Approved for implementation planning  
**Code status:** Design only — no payment code, migrations, credentials or Production settings have been changed  
**Reviewed baseline:** main @ 4948a152a2ccc371a1636f1976d4311c4518703e

## 1. Executive decision

Kashier is the approved payment gateway for RENTO.

Use Kashier Payment Sessions (API v3) with a server-created hosted checkout session. RENTO's Laravel API is the only component allowed to create sessions, calculate payable amounts, store provider references, verify payment outcomes and initiate refunds. Flutter receives a RENTO payment identifier and the checkout URL/session hand-off only; it must never contain Kashier Secret Keys, Payment API Keys or Merchant ID credentials.

The initial payment presentation should use Kashier Hosted Checkout so the available methods come from the merchant's real configuration. This is the safest common route for the requested mobile-wallet and Fawry experience. The published Kashier Flutter SDK currently documents cards, mobile wallets and Apple Pay, but its method matrix does not list Fawry. A Flutter SDK-only implementation must therefore not be assumed to satisfy the Fawry requirement.

Do not build a custom card-entry form in RENTO. Hosted checkout keeps card entry with Kashier and avoids unnecessarily expanding RENTO's PCI DSS scope.

## 2. Official documentation reviewed

- Documentation index: https://developers.kashier.io/docs
- Payment Sessions: https://developers.kashier.io/docs/accept-payments/payment-sessions
- API reference: https://developers.kashier.io/docs/api-reference
- Flutter SDK: https://developers.kashier.io/docs/accept-payments/flutter-sdk
- Webhooks: https://developers.kashier.io/docs/webhooks
- Webhook payloads: https://developers.kashier.io/docs/webhooks/payloads
- API keys: https://developers.kashier.io/docs/get-started/api-keys
- Going live: https://developers.kashier.io/docs/get-started/going-live
- Refunds: https://developers.kashier.io/docs/accept-payments/refunds

## 3. Methods and important availability limits

### Mobile wallets

Kashier documents mobile-wallet payments, including Vodafone Cash and other Egyptian request-to-pay-compatible wallets. Wallet confirmation is asynchronous. The payment may remain pending while the customer approves it in their wallet; the backend must continue to rely on the server-side Kashier result and webhook.

### Fawry

Kashier's current Going Live guide explicitly mentions Fawry as a method that cannot be exercised in the sandbox. It also states that Live payment methods are derived from the merchant's actual active payment configuration. Therefore:
- Fawry is part of RENTO's requested payment-method scope.
- Its availability on the RENTO merchant account is not yet verified.
- Do not assume that a successful Sandbox test proves Fawry availability.
- Before release, retrieve the account-specific enabled methods using Kashier's merchant payment-methods endpoint: GET /v2/merchants/{MID}/paymentMethods.
- Ask Kashier to confirm and enable the Fawry method for the RENTO Live merchant account.
- Run a low-value Live Fawry transaction and refund it before displaying Fawry as available to customers.

### Sandbox limitations

Kashier documents that hosted checkout in test mode forces card and wallet methods. Fawry, bank installments and other Live-only methods cannot be exercised in this sandbox checkout flow. Sandbox testing can verify session creation, card/wallet flows, signature validation and webhook processing, but it cannot be used as proof that Fawry works.

Do not use Kashier's generic Cash method as a substitute for Fawry. Kashier documents that method as a synthetic bookkeeping operation rather than an external real-time payment rail.

## 4. Integration architecture

### 4.1 Session creation

Laravel creates a local payment record first, calculates the payable amount from trusted server-side business data, and then calls:

- Test: POST https://test-api.kashier.io/v3/payment/sessions
- Live: POST https://api.kashier.io/v3/payment/sessions

Required credentials are sent server-to-server:
- Authorization: the Secret Key for the selected environment.
- api-key: the matching API Key for the selected environment.
- merchantId: the RENTO Merchant ID.
- Payment API Key: used separately for signature verification.

Use EGP for the current RENTO launch scope. Generate a unique merchant order reference for every payment attempt. Store the RENTO payment ID, Kashier session ID, merchant order reference, returned checkout URL, amount, currency and current status.

The session request should include:
- amount and currency derived by the backend;
- unique order reference;
- merchant ID;
- Arabic display language where supported by the hosted checkout;
- allowed methods consistent with the actual merchant entitlement;
- merchant redirect URL;
- a public HTTPS serverWebhook URL;
- minimal metadata containing internal payment references only.

Never place national IDs, identity documents, passwords, tokens or unnecessary personal data in payment metadata.

### 4.2 Flutter hand-off

The backend response should contain only the information the mobile client needs, such as:
- RENTO payment ID;
- checkout URL or session ID needed by the chosen Hosted Checkout hand-off;
- local payment status;
- expiration information where available.

Flutter opens the returned Kashier checkout URL using a controlled browser/WebView hand-off. The configured merchant redirect returns the user to the app through the existing RENTO deep-link strategy or a safe HTTPS fallback. A browser return or client callback is navigation feedback only, not evidence that funds were received.

The Kashier Flutter SDK may be considered later for a wallet/card-only path, but it must not replace the Fawry-capable Hosted Checkout path unless Kashier documents and verifies Fawry support in that SDK.

### 4.3 Suggested RENTO API contract

These are proposed additive endpoints; they do not exist yet and must not be documented as already available:

| Method | Proposed endpoint | Purpose |
|---|---|---|
| POST | /api/v1/payments/checkout-sessions | Create a payable RENTO payment and Kashier session |
| GET | /api/v1/payments/{payment} | Return the authenticated user's own payment status and safe details |
| POST | /api/v1/webhooks/kashier | Public server-to-server webhook receiver; signature protected |
| GET | /api/v1/admin/payments | Admin payment search, status filters and monitoring |
| GET | /api/v1/admin/payments/{payment} | Admin payment detail and event history |
| POST | /api/v1/admin/payments/{payment}/refund | Admin-authorized full/partial refund request after policy approval |

The create-session request must reference an allow-listed RENTO payable item or purpose. It must not accept an arbitrary amount as the source of truth. The backend loads the target record, checks ownership, authorization, state and amount, then creates the payment. Exact payable purposes and their prices remain subject to the decisions in Section 9.

Existing booking, property, authentication, company-workspace and commission endpoints remain unchanged. Payment endpoints are additive. Payment success must not implicitly approve a booking, mark a property rented or create a completed rental unless a separately approved business state transition explicitly requires it.

## 5. Payment record and state model

Create a dedicated payment record rather than overloading the existing commission-entry or booking records. Suggested stored attributes:
- internal payment ID and owning user ID;
- allow-listed purpose/reference type and reference ID;
- gross amount, currency and any separately disclosed fee;
- provider name = kashier;
- environment = test/live;
- unique merchant order reference;
- Kashier session ID and Kashier order ID when available;
- transaction ID and payment method when available;
- payment status and provider response code;
- paid, failed, expired and refunded timestamps;
- safe provider metadata required for reconciliation;
- created/updated timestamps.

Suggested internal states:
- initiated;
- pending;
- paid;
- failed;
- cancelled;
- expired;
- refund_pending;
- partially_refunded;
- refunded;
- review_required.

Map Kashier's transaction status carefully. Kashier states that the webhook event name alone is not a success signal; inspect data.status, which can be SUCCESS, FAILURE or PENDING. Keep provider transaction status distinct from RENTO booking/rental status.

## 6. Webhook security and idempotency

The Kashier webhook route must be publicly reachable over HTTPS and must not be placed behind Sanctum authentication. It must validate the x-kashier-signature header using the Payment API Key belonging to the webhook's environment.

Verification algorithm documented by Kashier:
1. Read the data.signatureKeys array from the webhook.
2. Sort the listed keys alphabetically.
3. Select each listed key and its matching value from data.
4. URL-encode each value only, then build the key=value pairs joined with ampersands.
5. Compute SHA256 HMAC using the correct environment Payment API Key.
6. Compare the calculated signature with x-kashier-signature using a timing-safe comparison.
7. Reject invalid signatures and do not update the payment.

After verification, check at minimum:
- merchant/order reference maps to exactly one RENTO payment;
- Kashier session/order/transaction references match the stored payment;
- amount and currency exactly match the expected server-side amount;
- environment matches the local payment;
- status is interpreted from data.status, not the event name.

Webhook processing must be idempotent. Persist a unique event fingerprint and provider transaction/order references under database uniqueness constraints. Repeated deliveries must not create duplicate payments, refunds, commission entries or business state changes.

Acknowledge valid deliveries quickly. Kashier documents a 30-second delivery timeout and retries unacknowledged events. Store the verified event, apply the short atomic payment-state transition, queue non-critical follow-up work, and return HTTP 200 promptly. Return the documented acknowledgement for already-processed duplicates. Do not log secrets, full payment credentials or sensitive customer data.

When the user returns to RENTO, the app asks RENTO for its payment status. The backend may also verify the session using GET /v3/payment/sessions/{sessionId}/payment. Never mark a payment paid based only on Flutter's callback, a browser redirect, a query string, or a client-supplied status.

## 7. Refunds, reconciliation and settlement

Kashier documents full and partial refund operations through PUT /v3/orders/{orderId}, using the Secret Key and the required refund permission. A partial refund cannot exceed the original transaction. Refunds are paid from available Kashier balance, not pending balance.

RENTO must:
- keep refund requests and provider refund events in an auditable history;
- require an approved RENTO refund/cancellation policy and authorized Admin action;
- verify refund webhooks and reconcile their amounts/statuses;
- make refund requests idempotent;
- distinguish refund requested, refund pending and refund completed.

Kashier provides transaction detail, transaction export, settlement windows and settled-transaction reporting endpoints. These should be used for finance reconciliation when the merchant account permissions and capabilities are confirmed.

Owner payouts, connected accounts, fund splitting or automatic distribution are not part of the initial checkout integration. Do not send transfers to owners or hold/pool customer funds until the business model, PSP/legal obligations, merchant permissions and payout workflow are separately approved.

## 8. Credentials and environments

Keep the following server-only configuration in environment variables or the approved secrets manager:
- KASHIER_MODE;
- KASHIER_MERCHANT_ID;
- KASHIER_TEST_API_KEY;
- KASHIER_TEST_SECRET_KEY;
- KASHIER_TEST_PAYMENT_API_KEY;
- KASHIER_LIVE_API_KEY;
- KASHIER_LIVE_SECRET_KEY;
- KASHIER_LIVE_PAYMENT_API_KEY;
- KASHIER_WEBHOOK_URL.

Use separate test and Live credentials; Kashier states that the key pairs and objects are mode-scoped. Never commit credentials to Git, expose them through the API, or ship them inside the Flutter application. Review Kashier IP allow-list settings against the production server's outbound IP before Live activation.

## 9. Decisions still required before charging customers

Provider selection is approved, but choosing the provider does not settle RENTO's financial and legal policies. The following remain open:
1. Which exact RENTO products/purposes are payable in release one (for example, the student service fee, if approved)?
2. The final price/amount and who pays it. The previously discussed student 50 EGP amount and discount must be confirmed as the final payable price and calculation before implementation.
3. Whether rent or security deposits are paid through RENTO, paid directly between owner and renter, or merely recorded. No custody model is approved yet.
4. Whether RENTO receives only its own service fees or collects/transfers funds belonging to owners or renters.
5. Who bears Kashier processing fees, RENTO commission, taxes and refunds.
6. Refund/cancellation rules, dispute ownership, authorization and service deadlines.
7. The live merchant account's actual enabled methods, especially Fawry and supported wallet types.
8. Confirmation that the merchant account is Live-active, webhook management is enabled, and the API key role has the required payment/refund/transaction permissions.
9. Whether any settlement, balance, payout or connected-account feature is required; confirm any per-merchant capabilities with Kashier.

No code should create a financial obligation from the existing commission estimate or from booking approval alone. No customer funds should be collected or held before the applicable legal/compliance review and approved operational model.

## 10. Acceptance and release checklist

### Backend and automated tests
- session creation uses the correct test/live host and key pair;
- amount is server-calculated and cannot be overridden by Flutter;
- unique order references and retry behavior prevent duplicate charges;
- payment ownership and reference authorization are enforced;
- valid/invalid webhook signature tests pass;
- SUCCESS, FAILURE and PENDING statuses are mapped correctly;
- duplicate webhook delivery is idempotent;
- amount/currency/order mismatch moves to review_required and never marks paid;
- client return without a webhook remains pending until server verification;
- full and partial refunds cannot exceed the settled amount;
- private credentials and sensitive metadata never appear in logs or API responses;
- existing API and company-workspace regression tests remain green.

### Merchant and production verification
- merchant Live account activated;
- test/live credentials supplied securely and stored outside Git;
- account-specific methods endpoint confirms supported methods;
- Kashier confirms Fawry enabled for the Live merchant;
- test-mode cards and wallets pass;
- Fawry receives a small Live smoke payment and is refunded before release;
- wallet Live smoke test passes for each required wallet family;
- public HTTPS Live webhook is registered in Live mode and signatures verify;
- refund permission and settlement reporting permissions are verified;
- Flutter end-to-end test covers checkout open, cancellation, delayed wallet completion, app return and final status;
- support/finance staff can inspect payment state and reconcile transactions;
- release and rollback are tested in Staging before Production.

## 11. Current implementation status

| Item | Status |
|---|---|
| Kashier provider decision | Approved 2026-11-17 |
| Official documentation review | Completed |
| Payment Sessions + Hosted Checkout architecture | Approved design |
| Wallet/Fawry method availability on RENTO merchant account | Not verified; requires merchant dashboard/API credentials |
| Backend payment tables/endpoints | Partial — payment records, server-side student fee checkout, method entitlement lookup, payment show/reconciliation and admin inspection routes added on main |
| Webhook receiver/signature verification | Partial — x-kashier-signature HMAC, environment Payment API Key, amount/currency matching and idempotent event storage added |
| Flutter checkout hand-off | Not implemented; client integration remains pending |
| Refund/reconciliation workflows | Partial — refund webhook amounts are tracked and status lookup exists; initiated refunds, full admin refund workflow, ledger and settlement reconciliation are not complete |
| Live method/Fawry confirmation | Not verified; requires merchant Live credentials/method entitlement and low-value Live verification/refund |
| Live transaction test | Not performed |
| Production deployment | Not performed; checkout remains disabled by default |

This document is a design and decision record. It does not claim a payment integration is already implemented or active.


## 12. Related requested product scope

Kashier's approved payment architecture must be implemented only against the feature and business-policy gates in [DOC/35 — Requested API Scope & Acceptance](35-REQUESTED-API-SCOPE-AND-ACCEPTANCE.md) and the open decisions in [DOC/28 — Business Decisions](28-BUSINESS-DECISIONS.md). The selection of Kashier does not approve the student fee, deposit collection, commission payer, owner settlement, payment timing or refund/custody model.


## 13. Code added on main — 2026-11-17

The backend now contains the initial additive Kashier integration:
- Payment records snapshot the server-calculated amount, discount, currency, mode and unique merchant reference.
- KashierPaymentService creates Hosted Checkout v3 sessions, fetches merchant payment-method entitlements and verifies a pending session directly against Kashier.
- PaymentController exposes checkout creation and authenticated payment status; pending statuses are reconciled server-to-server and are never finalized from a browser redirect.
- POST /api/v1/webhooks/kashier validates the HMAC signature using the environment Payment API Key and records event fingerprints for idempotency.
- Admin payment list/detail endpoints expose reconciliation records without returning provider credentials.
- Checkout is gated by RENTO_STUDENT_FEE_ENABLED=false by default and requires HTTPS redirect/webhook URLs and merchant credentials.

**Still blocked:** exact enabled Live payment methods, Fawry activation, Google/Flutter return flow, merchant webhook registration, approved finance/legal charge policy, refund/payout ledger, actual Live smoke tests and Staging sign-off. No tests were run for the current batch per owner instruction.


## 14. Current API contract verification — 2026-11-17

The current service implementation follows Kashier's v3 Hosted Checkout contract:
- `POST /v3/payment/sessions` with server-only Secret Key and API Key; `merchantRedirect` is URL-encoded as required by the current API reference.
- `GET /v3/payment/sessions/{sessionId}/payment` checks session ID, merchant ID, merchant order reference, exact amount and currency before a pending payment is reconciled.
- `GET /v2/merchants/{MID}/paymentMethods` determines account entitlement; the session's `allowedMethods` is restricted to methods enabled for the merchant.
- Webhook receiver validates the HMAC signature from `x-kashier-signature` using the Payment API Key, processes documented events (`pay`, `authorize`, `capture`, `refund`, `partial_refund`, `void`, `reject`, `reversal`) and stores idempotency fingerprints. Only captured/paid results are marked `paid`; `AUTHORIZED` is not treated as settlement.

Current official references:
- [Create payment session](https://developers.kashier.io/docs/api-reference/payment-sessions/createPaymentSession)
- [Get payment session](https://developers.kashier.io/docs/api-reference/payment-sessions/getPaymentSession)
- [Get payment session by ID](https://developers.kashier.io/docs/api-reference/payment-sessions/getPaymentSessionById)
- [Merchant enabled payment methods](https://developers.kashier.io/docs/api-reference/checkout-reference-data/getMerchantPaymentMethods)
- [Webhook signature and event handling](https://developers.kashier.io/docs/webhooks)

Checkout remains disabled by default. Live credentials, webhook registration, merchant Fawry entitlement, finance/legal approvals, Flutter redirect UX, refund operations and Live smoke tests remain open. No tests were run for this code batch per owner instruction.
