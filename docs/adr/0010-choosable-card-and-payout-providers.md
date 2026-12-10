# ADR 0010: Choosable card gateway and payout provider

**Status:** accepted (Sprint 4, 10 Dec 2026)

## Context
The specification names NMI ("1Merchant") for incoming card payments and Paymenture for outgoing payouts. During Sprint 4 Srini asked for Stripe as an optional gateway for testing, and PayQuicker as a second payout provider. All keys must be configured in the back office (ADR 0009).

## Decision
- `PaymentGateways` holds the card choice (`nmi` or `stripe`) as a platform setting; `PayoutProviders` holds the payout choice (`paymenture` or `payquicker`).
- Changing either needs the integrations capability, saved keys, a reason and an SMS code, and is audited.
- The choice applies to **new** cards and batches. Each saved card stores the gateway that saved it, and is always charged and refunded there; each order stores its gateway and transaction id.
- Stripe and NMI are called over HTTP with idempotency keys; no vendor SDKs.
- A payout adapter whose API is not confirmed refuses to send. Outside production, test stand-ins are used when no keys are saved; in production a missing provider is an error, never a silent stand-in.

## Consequences
- CNG can test end to end with Stripe and switch to NMI without breaking anyone's auto-ship.
- A second provider of either kind is one adapter class plus its catalog entry.
- Two gateways' webhooks must both be configured while saved cards exist on both.
