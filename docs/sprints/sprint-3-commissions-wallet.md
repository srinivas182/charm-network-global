# Sprint 3: Commission engine, append-only ledger, wallet and 13-day hold (Week 3)

**Goal:** a modern, easy-to-use, interactive platform that helps CNG grow and members work more productively. Sprint 3 pays every member the right amount the moment a sale happens, and shows them exactly why.

---

## 1. Start of sprint

### 1.1 What the requirement says
Spec sections 3.3–3.8; module M8; screens D3, D8, D9, A1, A6.

- **Books commissions:** $133.33 / $13.33 / $3.33 / $1.33 / $1.33 on Levels 1–5, with no cap.
- **Clothing qualification:** the earner needs an active Books auto-ship *and* their own clothing purchases over $99.99 in the current cycle.
- **Clothing commissions:** paid at the lesser of the upline's and the buyer's CP rank. Scenarios A–D must pay exactly as the checklist shows.
- **Dynamic compression:** dormant or unqualified members are skipped so that five qualifying levels are paid where they exist.
- **Deflation:** Levels 2–5 only, in $8,333.33 brackets (100%, 50%, 25%, …) per cycle, applied in real time and rounded down. Deflation tests A–C must pass.
- **Hold and release:**
  - every credit is held for exactly 13 days from the purchase;
  - a refund or cancellation reverses 100% of the order's commissions;
  - if the money was already released, the balance goes negative.
- **Annual fee:** instalments are taken from commissions first, then from the card.
- **QA-23:** $0.00 to and from a dormant member; compression rolls up.

### 1.2 What the market leaders do, and where they fall short
This is our assessment from how these products are generally reviewed and demonstrated; it isn't from hands-on testing.

| Leader | What they do | Where they fall short |
|---|---|---|
| Exigo / ByDesign | Mature commission engines | Batch runs: members wait for the period to close. Statements show totals, not the reason for each line. |
| Icentris / Jenkon | Commission statements | Corrections overwrite earlier figures, so audits and disputes are hard. |
| Licensed MLM scripts | Low cost | Floating-point money; direct database edits; compression and rank rules hard-coded. |

### 1.3 Approved recommendations (10 Dec 2026)
1. Post commissions in real time, within seconds of payment.
2. Every ledger line explains itself, including the levels that were not paid.
3. Append-only ledger; corrections are reversing lines.
4. Wallet with available, in-hold and negative balances; each credit has its own release date.
5. "Why this amount?" on every line (D9 and A6).
6. The checklist's numbers are locked in by automated tests.

---

## 2. What was built

| Area | Delivered |
|---|---|
| Ledger | **`commission_entries`** is append-only: the model refuses updates and deletes. Each line records the earner, buyer, order, level and tree depth, the L1 or L2–5 bucket, rule code and text, amounts before and after deflation, the earner's cycle, the buyer's cycle, the plan version, and the earned and release times. **`commission_runs`** records each order once, so nothing is ever posted twice. |
| Books commissions | Posted from `BooksOrderPaid` on the queue, after the payment's transaction commits. Five levels at flat amounts. Root 3333 stops the walk (CNG keeps any remaining levels). |
| Compression | Dormant, unqualified, forfeited or cancelled members follow the A10 rules: **roll up**, **CNG keeps it** (the level is used up), or **root** (the walk stops). Each decision is written as a $0.00 "Not paid" line, for example "3519 dormant → rolled up to the next qualifying upline". |
| Clothing commissions | Lesser-of-two at the ranks at the moment of purchase. The buyer must also qualify. Mid-cycle method set on A10: **A** pays the difference (recommended), **B** pays the full new-bracket rate, **C** prices each purchase on its own. A cancelled Shopify order reverses all its commissions. Retail orders: TO BE CONFIRMED (no commissions yet; recorded as `retail_tbc`). |
| Deflation | Per earner per cycle, Levels 2–5, split to the cent at bracket edges. Each beneficiary is locked while posting, so two orders cannot share the same room in a bracket. The line text shows, for example, "deflation bracket 1 · 100% + bracket 2 · 50%". |
| Restart purchases | A10 rule `restart_purchase_pays`: default **no**, per QA-23. TO BE CONFIRMED. |
| Wallet | Balances are summed live from the ledger (nothing stored that could drift). Next release, upcoming releases by business day, and a deflation meter. Annual-fee instalments are taken from available commissions first (`LedgerFeeWallet`). |
| Screens | **Member:** D3 money cards and recent commissions; D8 Wallet & payouts (withdrawals switch on with Paymenture in Week 4); D9 Commission history with filters, "This cycle only", the count of missed commissions, and the "Why this amount?" panel. **Admin:** A1 Overview (members, sales, commissions, amounts owed, next releases, needs-attention items, activity); A6 Commission ledger (filters, totals, streamed CSV). A10 gains two rules: the mid-cycle method and whether restart purchases pay. |

### 2.1 Measured
On 100,000 active members (SQLite, local), the worst case for posting a Books order's commissions — the walk, compression and deflation together — is **7 ms**. The target is under 200 ms.

### 2.2 Tests
- Books five levels and the total of $152.65; the stop at root.
- Roll-up, CNG-keeps and root compression rules.
- QA-23 in both directions.
- Each order posted exactly once; the ledger can't be edited or deleted.
- Deflation split at the bracket boundary; Level 1 never deflated.
- Scenarios A, B, C and D; an unqualified buyer.
- Mid-cycle methods A, B and C ($70 + $263.33, $70 + $333.33, $70 + $60).
- Reversal on cancellation; negative balance after a reversal of released money.
- The 13-day hold and release.
- Fee instalments taken from commissions.
- The screens and their permissions.
- The earlier deflation tests A, B and C ($9,166.66, $15,208.32 and $19,166.66) still pass.

---

## 3. End-of-sprint review

### 3.1 Leaders vs. CNG after Sprint 3

| Topic | Leaders | CNG |
|---|---|---|
| Timing | Batch at period close | Posted within seconds of payment |
| Explanation | Totals only | Every line has its rule, plan version, deflation split and release date; missed levels shown |
| Corrections | Overwrite | Reversing lines only; full history |
| Rules | Code changes | A10 settings, versioned with start dates |
| Money | Floats in some | Integer cents, rounded down, tested to the checklist's cents |
| Scale | Claimed | 7 ms per order at 100,000 members |

### 3.2 Our inputs
- **Missed commissions are shown, not hidden.** Members see what being dormant or unqualified cost them, which is a strong reason to keep auto-ship on.
- **Commission posting runs on the queue, after the payment is committed.** A problem in the engine can never undo a member's payment, and retries are safe.

### 3.3 Best recommendations for Week 4 (Sprint 4)
1. **Refunds, chargebacks and clawbacks:**
   - NMI refunds and voids, with Avalara adjustment;
   - Shopify partial refunds;
   - the $50 chargeback fee;
   - withdrawals frozen while a balance is negative.
2. **Paymenture:** funding, SSO, payouts and A7 Escrow & payouts.
3. **Tax and compliance:** W-9 / W-8BEN gating, KYC, the retail log, A9 overrides.
4. **William to confirm:**
   - the mid-cycle method (A recommended);
   - whether restart purchases pay uplines;
   - how retail Shopify orders pay;
   - clothing compression (Scenario D);
   - the forfeited-downline rule.
