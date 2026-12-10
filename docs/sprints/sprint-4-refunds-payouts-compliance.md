# Sprint 4: Refunds, chargebacks, payouts, tax and compliance, Stripe and email (Week 4)

**Goal:** a modern, easy-to-use, interactive platform that helps CNG grow and members work more productively. Sprint 4 makes money flow back out safely: refunds and chargebacks undo everything they should, members get paid only when it is right to pay them, and CNG can prove compliance.

---

## 1. Start of sprint

### 1.1 What the requirement says
Spec sections 3.8–3.11, 6 and 7; modules M9–M11; screens D8, D10, D11, A7, A8, A9, A11.

- **Refunds:** an NMI refund or void reverses the money, adjusts the Avalara record, and reverses 100% of the order's commissions on every level. A refund inside the 3-business-day window can cancel the membership.
- **Chargebacks:** commissions reversed, a $50 chargeback fee charged to the member, and a negative balance where money was already released.
- **Negative balances:** withdrawals are frozen until later commissions recover the balance.
- **Payouts (outgoing):** Paymenture funding and payouts, with A7 Escrow & payouts. Paymenture is "1Merchant" for incoming card payments through NMI.
- **Tax and compliance:** W-9 for US persons and W-8BEN for others before any payout; ID check (KYC); the 70% retail rule with a retail log and monthly attestation.
- **Overrides (A9, Owner only):** extend a restart window, keep a position, waive an instalment.

**Added by Srini during the sprint (approved 10 Dec 2026):**
- **Stripe** as an optional card gateway for testing: CNG chooses NMI or Stripe in Connections.
- **PayQuicker** as a second payout provider alongside Paymenture: CNG chooses one in Connections.
- **Email sending** configured from Connections like the other providers.
- Every provider configured in the back office with a guide and tips, like Sprint 2.

### 1.2 What the market leaders do, and where they fall short
This is our assessment from how these products are generally reviewed and demonstrated; it isn't from hands-on testing.

| Leader | What they do | Where they fall short |
|---|---|---|
| Exigo / ByDesign | Refunds and clawbacks; payout batches through a payout partner | Clawbacks are often a separate manual step after the refund; the reason a member was not paid is buried in reports. |
| Hyperwallet / PayQuicker / Paymenture portals | Member payout wallets and KYC | Tax-form gating happens in the payout provider, so the MLM platform cannot tell a member why they are not being paid. |
| Licensed MLM scripts | One payment gateway, built in | Gateway keys in config files; chargebacks entered by hand; ID images stored in plain files. |

### 1.3 Approved recommendations (10 Dec 2026)
1. One refund action reverses the money, the Avalara record and commissions on all levels, and cancels any print job not yet shipped.
2. Chargebacks arrive automatically from NMI (and Stripe), signature-checked, with the $50 fee recorded.
3. Negative balances are shown clearly; withdrawals freeze automatically and resume once recovered.
4. A payout batch screen with preview, SMS confirmation and reconciliation; payouts blocked until the W-9 / W-8BEN and KYC are approved.
5. Overrides need a reason, an expiry and an audit record.
6. Stripe, Paymenture, PayQuicker and Email connection cards, each with a step-by-step guide and tips.

---

## 2. What was built

| Area | Delivered |
|---|---|
| Card gateways | `PaymentGateways` chooses **NMI (1Merchant)** or **Stripe** for new cards; the choice is made on A15 with a reason and an SMS code, and only after that gateway's keys are saved. A saved card keeps renewing with the gateway that saved it, and a refund always goes back to the original gateway. Stripe uses its REST API (no SDK) with idempotency keys and Stripe Elements on the card form; card numbers never reach CNG. Outside production, before keys are saved, the test stand-in is used. |
| Refunds (A8) | One action: gateway refund, a refund transaction, all commissions reversed (append-only reversing lines), Avalara void and Lulu cancellation on the queue, optional membership cancellation for a join order inside the 3-business-day window, audit. Needs the refund capability and an SMS code. |
| Chargebacks | NMI (`Webhook-Signature`) and Stripe (`Stripe-Signature`, 5-minute tolerance) webhooks, processed exactly once through `InboundEventProcessor`. Commissions reversed and a −$50.00 `chargeback_fee` ledger line charged to the buyer. Duplicate notices are recorded once. Refunds made in the NMI portal or Stripe dashboard are picked up the same way. |
| Negative balances | Shown on A8 and on the member's wallet; `Wallet::isFrozen` blocks payouts until later commissions recover the balance. |
| Payouts (A7) | `PayoutProviders` chooses **Paymenture** or **PayQuicker**. A daily draft batch (in `cng:daily`, or "Prepare today's batch") lists who will be paid and, separately, who is blocked and why. Approval needs a funding reference and an SMS code; each payout is written to the ledger as it is sent, and a failed payout returns the money to the wallet automatically. Batch history shows paid / failed counts for reconciliation. Two plan rules on A10: smallest payout and whether KYC is required. |
| Payout gates | No linked account; W-9 / W-8BEN not approved; ID check not approved (if the plan requires it); negative balance. The member sees the same checklist on D8 with links to fix each item. |
| Member payout account (D8) | Link or change the Paymenture / PayQuicker account, confirmed by SMS so nobody can redirect a member's money. The old account is kept as replaced, not deleted. |
| Tax forms and KYC (D11, A11) | W-9 (SSN/EIN, classification, certification) and W-8BEN (foreign TIN, date of birth). The tax number is encrypted at rest; only its last four digits are ever shown. ID uploads are stored encrypted, opened only by KYC reviewers on A11, never cached, and every view is audited. Reject needs a note, which the member sees. |
| Retail log (D10, A11) | Members record retail sales; a meter compares retail with their own purchases against the 70% target; a monthly attestation is signed once. A11 lists members lowest-first and the attestation count. |
| Overrides (A9) | Extend restart window, keep position (needs a future expiry; the forfeit job skips the member until then), waive an instalment. Each needs a reason, is audited, and can be revoked with a reason. |
| Email | Postmark, SendGrid, Amazon SES, Mailgun or any SMTP service, chosen on A15 with a per-provider guide. "Test connection" sends a real test email. Saving restarts the queue workers so they pick up the new settings. Until it is set up, the server's own mail settings are used, so password resets always work. |
| Connections (A15) | Nine providers now. New: two "which provider" choosers, dropdown fields, and webhook addresses for Stripe, NMI, Paymenture and PayQuicker. |

### 2.1 Honest limits
- **Paymenture and PayQuicker APIs:** the cards, guides, account linking, batches, gates and webhooks are all built. The two API calls that actually send a payout wait for each provider's API documentation and sandbox keys, which Srini is getting. Until then the adapters **refuse to send** and say so in "Test connection", so a payout is never reported as paid when it was not. In test mode a clearly labelled simulator stands in.
- **NMI webhook format:** built to NMI's documented `Webhook-Signature: t=…,s=…` scheme. To be checked against a real sandbox event.

### 2.2 Tests (226 passing, 1 todo)
- Refund in one action: status, reversing lines on every level, audit; SMS code and capability required; membership cancellation inside the window.
- Chargeback: $50 fee line, negative balance, payouts frozen, duplicates recorded once; the A8 screen.
- Stripe and NMI webhooks: bad signatures rejected, events processed once, disputes and dashboard refunds applied.
- Stripe: gateway choice needs saved keys, a reason and SMS; charge, save card and refund with idempotency keys; saved cards stay on their own gateway.
- Payouts: the gates and their messages, the KYC plan rule, draft → approve (SMS) → paid and reconciled, nobody paid twice, a failed payout returned, account linking by SMS, the wallet checklist, pending APIs never send.
- Compliance: W-9 / W-8BEN validation, encrypted TIN, replaced forms; encrypted ID upload, reviewer-only access, audited views, reject needs a note; retail meter and a single monthly attestation; members can only remove their own sales.
- Overrides: keep position stops the forfeit until revoked; extend restart; waive instalment; Owner-only.
- Email: dropdown and masked password; SMTP settings applied (SSL → smtps); a refused test reported honestly.
- **Todo:** Shopify partial refunds (TO BE CONFIRMED; full reversal today).

---

## 3. End-of-sprint review

### 3.1 Leaders vs. CNG after Sprint 4

| Topic | Leaders | CNG |
|---|---|---|
| Refunds | Refund, then a separate clawback step | One action reverses money, tax, every commission level and printing |
| Chargebacks | Entered by hand | Arrive by signed webhook, once only, with the fee |
| Why not paid? | Buried in reports or in the payout provider | One checklist, the same for the member (D8) and the admin (A7) |
| Payout safety | Varies | SMS-confirmed account changes and batch approval; failed payouts return automatically; no "paid" without a provider confirmation |
| Tax ID and KYC | Often plain files | Encrypted at rest; last four digits only; every view audited |
| Gateways | One, hard-wired | NMI or Stripe for cards; Paymenture or PayQuicker for payouts; chosen in the back office |

### 3.2 Our inputs
- **The payout checklist is the same everywhere.** Support never has to guess why someone was not paid.
- **Saved cards stay on their own gateway.** Switching to Stripe for testing never breaks a member's auto-ship.
- **We refuse rather than pretend.** Until a payout provider's API is confirmed, nothing is marked paid.

### 3.3 To be confirmed
| Item | Default today | Owner |
|---|---|---|
| Paymenture and PayQuicker API documentation and sandbox keys | Adapters refuse to send | Srini |
| Does a refunded Books order still count as the cycle's qualifying purchase? | Cycle unchanged | William |
| Shopify partial refunds: full reversal, or re-post on the lower amount? | Full reversal | William |
| Earlier items: mid-cycle method (A), restart purchases (do not pay), retail orders, clothing compression, forfeited downline, time zone | As Sprint 3 | William |

### 3.4 Best recommendations for Week 5 (Sprint 5)
1. **Year-end tax:** 1099-NEC data and export from the approved W-9s and the ledger.
2. **Privacy and consent:** data export and erasure requests, TCPA consent for SMS.
3. **Support and marketing connections:** Zendesk and Mailchimp.
4. **Security hardening:** A12 security screen, session and device list, rate-limit review, dependency audit.
5. **QA-24 load test and cut-over plan.**
