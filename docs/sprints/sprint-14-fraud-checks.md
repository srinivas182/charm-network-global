# Sprint 14: Fraud and abuse checks

Branch `sprint/14-fraud-checks`. New admin screen **A17 · Risk review**.

## 1. Start of sprint

### 1.1 Requirement
Stop the abuse that costs MLM companies the most: one person running several accounts to
earn on their own purchases (self-referral), shared cards and tax numbers, and chargebacks
after commissions are paid. Any action against members must be decided by a person.

### 1.2 Market leaders and where they fall short
- **Exigo, Trinity Software, ByDesign:** duplicate-account reports exist, but they are reports
  to export. Nothing links them to payouts, so money goes out before anyone reads them.
- **Stripe Radar, Sift, Kount:** strong at payment fraud, but they know nothing about the
  genealogy, so they cannot see that the "new customer" is five levels below the same person.
- **Common weakness:** automatic suspensions with no explanation, and families who share a
  computer or an address are flagged again and again.

### 1.3 Recommendations (approved: "continue with ur recommendations")
1. Signals: same card (brand, last 4, expiry), same shipping address, same browser, same tax
   number, accounts linked within five levels of the same upline (self-referral), repeated
   chargebacks, and several joins from one browser in a short time.
2. Each signal opens a **case with its evidence**. Nothing happens to a member automatically
   except an optional payout hold.
3. A hold keeps the money in the wallet. Staff clear (genuine) or confirm (abuse) with a
   reason; every decision is audited. Commission rules and the ledger are never changed.
4. Checks run after joining (tax form), after each Books purchase, after a chargeback, and
   nightly before the payout draft.
5. Thresholds and which rules hold payouts are settings. A cleared case stays closed unless a
   new account joins the same pattern.
6. Tax numbers are compared through a keyed hash, never in clear. Only staff with the new
   `risk.review` permission (compliance and finance by default) see cases.

## 2. What was built
- **Domain (`app/Domain/Risk`):** `RiskScanner` (the seven rules plus self-referral via the
  genealogy closure, depth 1–5), `RiskCase`, `RiskDecisions` (clear, confirm, hold, release),
  `RiskHolds`, `RiskSettings` (stored in platform settings, audited `risk.settings_changed`).
- **Data:** `risk_cases` (one per rule and fingerprint, evidence JSON, money earned by the
  accounts), `risk_case_members`, `tax_forms.tin_hash` (HMAC-SHA256 with the app key; kept in
  step by the model on every save; existing forms backfilled).
- **Triggers:** `ScanMemberRisk` job (unique per member) after tax form, Books purchase and
  chargeback; `cng:run-daily` runs the full scan before drafting payouts.
- **Payouts:** `PayoutService::blockersFor` adds "Held for review (risk case #…)" so held
  members are skipped by the payout draft and shown why on A12.
- **Screens:** A17 list (counts, filters, cases, settings, "Scan now"), case detail (evidence,
  accounts, earned, payout status, other cases, decision with reason, history). The overview
  "Needs attention" list shows open cases.
- **Permission:** `risk.review`, added to the compliance and finance roles.

| Rule | Opens when | Holds payouts by default |
|---|---|---|
| Same tax number | 2+ accounts | Yes |
| Self-referral | linked accounts within 5 upline levels | Yes |
| Chargebacks | 2 in 180 days | Yes |
| Same card | more than 1 account | No |
| Same browser | more than 2 accounts | No |
| Same shipping address | more than 3 accounts (nightly) | No |
| Join burst | 3 joins from one browser in 24 hours (nightly) | No |

### 2.1 Tests
`tests/Feature/Sprint14/RiskChecksTest.php`, 9 tests: shared card down a sponsor line →
self-referral hold → clear releases it and the ledger is unchanged; tax number stored only as a
hash; browser threshold; address and join bursts nightly only; chargebacks; scan after a
purchase; cleared case reopens only for a new account; permissions and audited decisions;
settings with reason.

## 3. To be confirmed (CNG)
- Default thresholds and which rules hold payouts (all are settings, so no code change).
- Whether a confirmed case should also suspend the member's account (today staff do that on
  A2 with their own reason).

## 4. End-of-sprint review
- All approved recommendations built. No automated action beyond a configurable payout hold.
- Raw card numbers and tax numbers are never stored or shown; evidence shows last 4 only.
- Phone-number matching was left out: phones are already verified unique per account at sign-up.
