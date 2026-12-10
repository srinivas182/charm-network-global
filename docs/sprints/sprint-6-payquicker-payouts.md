# Sprint 6: PayQuicker payout connection

**Goal:** a modern, easy-to-use, interactive platform that helps CNG grow and members work more productively. Sprint 6 replaces the last placeholder provider call for PayQuicker, so approved payout batches can pay members for real.

## 1. Start of sprint

### 1.1 Requirement
- Pay members' released commissions through PayQuicker (chosen in Sprint 4 as an option alongside Paymenture).
- This was the second recommendation after Sprint 5. The first, the staging load test, needs CNG's staging server.

### 1.2 Source
- PayQuicker announced API v2 on 14 Oct 2026. Its documentation site could not be read from the build environment.
- PayQuicker's published PHP SDK (`sdks-io/payquicker-php-sdk`, generated from the API definition) documents the parts used here:
  - base addresses: `https://api.payquicker.io/api/v2`, and `https://api.<sandbox instance>.payquicker.io/api/v2`;
  - sign-in: OAuth 2 client credentials at `/auth/connect/token`, scopes `readonly` and `modify`;
  - the `X-MyPayQuicker-Version` header (`2026.02.01`);
  - `POST /users` (creates the payee and returns a `user-…` token);
  - `POST /payments` (amount, currency, `sourceToken`, `destinationToken`, `clientPaymentId`, `autoAcceptQuote`, purpose);
  - `GET /payments/{token}`;
  - the transfer statuses.
- **Paymenture** publishes no API documentation, so it stays waiting for theirs.

### 1.3 Market leaders and where they fall short
| Leader | What they do | Where they fall short |
|---|---|---|
| Exigo / DirectScale PayQuicker connectors | Push payouts in batches | A timed-out request can be resent and pay twice, or be returned to the e-wallet while the money has left. |

### 1.4 Recommendations (approved: "continue with your recommendations")
1. Each member becomes a PayQuicker payee once, keyed to `CNG-<member number>`.
2. One payment per approved payout, deduplicated by `cng-payout-<id>`.
3. Statuses are read back every hour.
4. **Never return money to a wallet on a guess:** if a retry is refused, the payout waits for finance to check, and they resolve it with a reason and an SMS code.

## 2. What was built
| Area | Delivered |
|---|---|
| PayQuicker card (A15) | Own fields: API address (sandbox by default), client ID and secret, funding account token (`acct-…`), API version, member portal. Step-by-step guide. "Test connection" signs in and finds the funding account. |
| Payee setup | When a member links their account on D8, a queued job creates them as a PayQuicker payee using their approved W-9 name and address, mobile and email. The `user-…` token is saved on the payout account. A payout creates the payee itself if that has not happened yet. |
| Sending | Each approved payout is one `POST /payments` from the funding account to the payee for the exact amount. The amount is written from integer cents, never floats. The status maps to sent or paid; a refusal returns the money to the wallet. |
| Safety | <ul><li>A refusal from PayQuicker's side (5xx) or a dropped connection is retried, and `clientPaymentId` stops a double payment.</li><li>If a **retry** is refused, the payout is held "to check" instead of being returned.</li><li>A7 lists these with a Resolve action: it was paid, or not paid and returned to the wallet. Each needs a reason and an SMS code, and is audited.</li></ul> |
| Status sync | `cng:payouts-sync` runs every hour. COMPLETED settles as paid. FAILED, CANCELLED, EXPIRED, RETURNED or VOIDED settles as failed, and the money is returned to the wallet automatically. |
| Readiness | The go-live check's "Payouts live" turns green once PayQuicker is live and has a funding account. |

### 2.1 Tests (273 passing, 1 todo; 7 new)
- connection test, and the token request's Basic auth;
- the version header;
- payee creation with name and address;
- the exact payment body (amount `133.33`, tokens, `clientPaymentId`);
- the hourly sync settling as paid;
- a refusal returning the money;
- a refused retry held to check;
- the funding-token requirement;
- finance resolving with an SMS code.

## 3. End-of-sprint review
| Topic | Typical connector | CNG |
|---|---|---|
| Double payments | Possible on timeouts | Deduplicated by payout id; refused retries held for a human check |
| Money returned | On any error | Only when PayQuicker says the payment did not happen |
| Payee data | Re-keyed by staff | From the approved W-9, sent once |

### 3.1 To be confirmed with PayQuicker (sandbox credentials needed)
- Which payee fields CNG's program requires (for example date of birth). Today the platform sends name, email, mobile, country, address and `programUserId`.
- The webhook signature scheme. Until confirmed, statuses are polled hourly; the webhook endpoint stays switched off for PayQuicker.
- Whether `POST /users` with an email that already exists returns the existing payee or an error. Today an error is shown and the payee must be linked by PayQuicker support.
