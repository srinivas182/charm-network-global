# Sprint 29c · Identity checks and tax forms through Paymenture

Source: CNG decisions (Sprint 29): "KYC data: hide now, delete once Paymenture KYC is live". Paymenture's answers
(29 Dec 2026) on tax forms, 1099-NEC, KYC, sandbox and going live. Recommendations approved by Srini on 29 Dec.

## Requirement

- Paymenture collects the W-9 (US) or W-8BEN (non-US) in the member's e-wallet, Tax tab. There is no API, hosted link or
  webhook for the form or its status. US members cannot withdraw or transfer in the e-wallet without it, but **API payouts,
  including automatic bank withdrawal, go through** even when the form is missing.
- Completed payouts to US members are recorded as 1099-NEC income with Paymenture's tax provider. Totals:
  `GET /transactions/tenant` (Reporting), type=payout, at most 30 days per request.
- Identity: `POST /user/{userId}/kyc/session` (Users) returns a hosted verification url; `GET /user/{userId}` returns
  `kycStatus` (not_started, pending, verified, rejected, cancelled, expired, blacklisted). No webhook for this flow.
- Sandbox cannot test identity checks or tax forms.

## Market leaders

- **Hyperwallet, Tipalti, Trolley**: payees complete tax forms and identity checks in the payout provider's own portal; the
  sender keeps only a status, and the provider files the 1099s.

## Their weaknesses

- Status often reaches the sender late or not at all, so payouts are sent before forms are done.
- Two places to go (back office and payout portal) confuse members unless the back office guides them step by step.

## Our recommendations (approved 29 Dec)

1. When Paymenture is the chosen **and connected** payout provider, D11 shows two Paymenture steps and the platform stops
   collecting ID images and tax numbers (the old forms are refused server-side). Until then the platform forms still work.
2. **Identity**: "Verify my identity" opens Paymenture's hosted page. The status is read back when the member returns,
   when D11 is opened (at most every 2 minutes, on the queue) and hourly for checks pending in the last 30 days
   (`cng:paymenture-kyc-sync`). Verified → in-app/email alert, and any ID images the member uploaded to the platform
   before are deleted (audited). Rejected, expired or canceled → alert with a link to start again.
3. **Tax form safeguard**: US members confirm on D11 (checkbox + typed name, IP and time kept) that their W-9 is done in
   the e-wallet before payouts are sent. Members outside the US are not held (as Paymenture does not hold them).
4. **Payout rules** (A8/D8): with Paymenture, a US member needs the W-9 confirmation and every member needs Paymenture
   identity "verified" (when the plan requires KYC). Approvals made on the platform before stay valid.
5. **A12**: counts of verified, checking and W-9 confirmations, and a monthly check of platform payouts against
   Paymenture's records (missing, different amount, or not sent by the platform), so 1099 totals match before year end.
6. **Webhook IPs**: Paymenture webhooks from production 34.68.188.206 and sandbox 34.121.162.156 must reach the server.
   The platform never trusts a webhook body: each payout is checked back with Paymenture, so no IP filter is needed in code.

## TO BE CONFIRMED (Paymenture)

- TIN matching; who prepares, files and delivers the 1099-NEC, dates, and any data they need from CNG.
- Whether payouts and automatic bank withdrawals can be held for US members without a W-9, or the form status exposed.
- Whether the enhanced verification webhook (`POST /account/{userId}/kyc-start`, Cards service) applies to CNG.
- Whether the hosted verification can return the member to the back office (a return address).
- The server's outgoing IP address to allow on Paymenture's side (from the hosting team) and live keys by a new one-time link.

## Status

- [x] Client calls, `paymenture_compliance` table, `PaymentureKyc`, hourly sync, reconciliation
- [x] D11, D8 checklist, A12, plan rules text, Spanish
- [x] Tests (`tests/Feature/Sprint29/PaymentureKycTaxTest.php`, 6 tests + 1 todo)

## End-of-sprint review

- No ID images or tax numbers are collected while Paymenture is in use; old ID images are deleted per member once verified.
- Identity and tax forms must be tried in production with 3–5 real members before full launch (sandbox cannot test them).
