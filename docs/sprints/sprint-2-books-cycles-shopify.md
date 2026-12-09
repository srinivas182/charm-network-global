# Sprint 2: Books checkout, auto-ship, cycles, integrations and Shopify sync (Week 2)

**Goal:** a modern, easy-to-use, interactive platform that helps CNG grow and members work more productively. Sprint 2 lets members pay, stay active automatically and see exactly where they stand. CNG can connect every provider itself, with a guide at every step.

---

## 1. Start of sprint

### 1.1 What the requirement says
Spec v1.1, modules M5, M6, M7 and M11; screens D1 (step 4), D3, D4, D6, D7, D12, A4, A5, A10 and A15:
- **Books Package:** $199.99 for one book, members only, with flat shipping of $20 US or $25 international, plus Avalara sales tax.
- **Purchase options:** monthly auto-ship (Option 1) or a one-time purchase (Option 2). Only auto-ship unlocks clothing earnings.
- **Card payments:** NMI with hosted card fields and the Customer Vault. Nothing is created until a payment is approved, and a payment is never charged twice.
- **Cycles:** one 30-day cycle per member, anchored to their start. No Books purchase in a cycle means Dormant, with a 30-day restart window; a missed window means Forfeited.
- **Clothing:** clothing purchases move the CP 1–13 rank up mid-cycle without resetting the cycle.
- **Annual fee:** $179.98 lump sum, or $33.33 plus 3 × $55.55 instalments (taken from commissions first, then the card).
- **Shopify:** order sync through the app and webhooks, attribution to members, and nightly reconciliation.
- **Lulu:** print jobs, status updates and tracking.

### 1.2 What the market leaders do, and where they fall short
This is our assessment from how these products are generally reviewed and demonstrated; it isn't from hands-on testing.

| Leader | What they do | Where they fall short |
|---|---|---|
| Exigo / ByDesign | Mature auto-ship engines | Rigid retries. Members hear about a failure only after it happens. Changing the date or card often needs support. |
| Recharge / Skio (Shopify) | Good subscriber self-service | Not MLM-aware: no sponsor, cycle or rank. A fee is charged on every order. |
| Licensed MLM scripts | Basic recurring orders | Cards stored locally (PCI risk). Fixed timers can double-charge. Keys are configured by the vendor in files. |
| Most MLM platforms | Integrations set up by the vendor | The client emails keys to developers, with no testing or go-live control. |

### 1.3 Approved recommendations (9 Dec 2026)
1. Card numbers never touch CNG (NMI hosted fields and vault, SAQ A scope).
2. A reminder before each renewal. Declines retried on days 2 and 5, with a one-tap card change that charges straight away.
3. Member self-service: skip a month, move the date within the cycle, cancel with an SMS code.
4. One clear status, cycle and rank view for every member.
5. Shopify sync through webhooks plus a nightly check, with every crediting decision recorded.
6. Outside services never hold up checkout; tax commits and print jobs run on the queue.
7. *(Added by Srini)* Every key is set in the back office, with a guide and tips explaining how to get each key, ID or secret.
8. *(Agreed)* The forfeited-downline rule, unqualified-upline rules and the time zone are admin settings with defaults. William confirms or changes them before launch.

---

## 2. What was built

| Area | Delivered |
|---|---|
| A15 Integrations | NMI, Avalara, Lulu, Shopify and Twilio, each with sandbox and live keys stored encrypted. Saved secrets are write-only (last four shown). Each provider has a 4–6 step guide with portal links and a tip under every field. **Test connection** checks the real API. **Go live** needs a passed test, a reason and an SMS code. Webhook URLs have copy buttons and **Register webhooks**. The Shopify theme link script has a copy button. Recent provider updates are listed, with **Retry failed**. |
| A10 Rules and time zone | Forfeited share: roll up / CNG / root. Books and clothing unqualified-upline rules. Retry days, reminder days and the Shopify assignment limit. Each change becomes a new plan version with a start date (past versions are never edited) and needs a reason and an SMS code. **Time zone:** immediate before the first order; after that, only from a future day. |
| D1 step 4 | Auto-ship or one-time choice, address, NMI card fields, and a live order summary with Avalara tax. One charge covers the membership and the first book. The account, member ID, placement, saved card, fees, auto-ship and cycle 1 are created only after approval. A repeated submit never charges twice. |
| D3 / D4 Dashboard | Status, cycle day and reset date, auto-ship, CP rank and the amount needed for the next rank, team by level. When dormant: a restart banner with days left and **Buy Books & restart**. |
| D6 Books & auto-ship | Buy one-time or restart. Turn on auto-ship (charged now only if this cycle isn't covered). Change card (charged straight away after a decline), change address, change date (within the cycle), skip a month, cancel with an SMS code. Orders show printing status and tracking. |
| D7 Shop clothing | Rank bar CP1–13, qualification checklist, shop link with copy, own orders and retail orders. |
| D12 Annual fee | Plan, amount paid, renewal date, schedule with how each payment was made. |
| A4 Books orders & Lulu | Headline numbers, filters, search, payment, tax and print status. Fix address and **Resend to Lulu** (audited). Book setup: Lulu spec code plus interior and cover PDFs, served to Lulu only through expiring signed links. |
| A5 Shopify orders | Headline numbers, attribution shown for each order, unlinked filter, assignment within 14 days with a reason (audited), last nightly check. |
| Engines | **Cycles:** cycle engine (roll forward, dormant, restart, forfeit, reminders 14/7/3/1). **Auto-ship:** renewals and retries. **Fees:** instalment collection (wallet first once it exists in Week 3, then card). **Shopify:** sync (signed webhooks, exactly-once processing, reconciliation). **Lulu:** signed status webhooks. **Scheduling:** `cng:daily` runs hourly, does the work once per business day, and is safe to re-run. |
| Hooks for Week 3 | `BooksOrderPaid` and `ClothingOrderSynced` events. The `FeeWallet` hook for paying instalments from commissions. |

**Tests:** about 190 Pest tests, including 26 new ones covering join payment, auto-ship retries, dormancy and restart, forfeit, Shopify attribution and rank, webhooks, rules, time zone, integrations and provider responses. Larastan level 8 is clean. Vitest has 11 tests.

---

## 3. End-of-sprint review

### 3.1 Leaders vs. CNG after Sprint 2

| Topic | Leaders | CNG |
|---|---|---|
| Card security | Often local card storage | Hosted fields and vault; card numbers never reach CNG |
| Failed renewals | Fail, then email | Reminder before the charge, 3 attempts over 5 days, one-tap card change charged at once |
| Self-service | Ticket to support | Skip, move date, change card or address, cancel with SMS code |
| Integration setup | Vendor edits config files | Owner sets keys with guides, tests them and goes live with an SMS code; full audit |
| Rule changes | Code change by the vendor | Versioned plan rules with a start date; history kept |
| Clothing credit | Opaque | Every order shows who was credited and why; unlinked orders can be assigned with a reason |

### 3.2 Our inputs
- **Own purchases first.** A member's own clothing order always counts for their rank, even if they arrived through someone else's link. The link only credits retail customers.
- **Dormancy follows the spec exactly.** A Books purchase in a cycle keeps the member active for the whole next cycle, so they have 30 days to buy before going dormant.
- **Recorded orders stay put.** The tree is never rearranged by forfeiture. The rule in force at the time decides who receives the share, so changing the rule never rewrites history.

### 3.3 Best recommendations for the next sprints
1. **William confirms the defaults on A10:**
   - forfeited share: roll up;
   - clothing unqualified upline: roll up (Scenario D suggests CNG keeps it);
   - time zone: America/New_York;
   - also 18+ confirmation, and whether uplines see downline contact details.
2. **Accounts:**
   - NMI test account with Customer Vault;
   - Avalara sandbox;
   - Lulu sandbox, with the final book PDFs and spec code;
   - Shopify Dev Dashboard app (10-minute guide on A15);
   - Twilio Verify.
3. **Week 3 (Sprint 3):**
   - commission engine (Books and clothing, rank matching, compression rules, deflation);
   - append-only ledger with the rule shown on every entry;
   - wallet, 13-day hold and release;
   - instalments taken from the wallet;
   - D8 and D9; A1 and A6.
4. **To be confirmed:** what happens when an annual fee cannot be collected (a hook is left in place); whether the restart purchase pays uplines.
