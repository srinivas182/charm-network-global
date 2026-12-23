# Sprint 25 · Client change request (12/21/2026)

Source: William's change request PDF "12_21_2026" (5 pages: auto-ship check boxes, clawback, month-end 10% bonus,
returns address, Honesty Receipt, website templates, dashboard, genealogy, and the 15 Dec notes on Shopify sign-in,
attribution, non-member orders, Spanish).

## Requirement

| # | Ask | Where we are today |
|---|---|---|
| 1 | Auto-ship **box 1**: retail-customer certification before an auto-ship or "inventory" order; commission eligibility contingent on a verified retail customer recorded first | Not built. Conflicts with the "own use" attestation (24d) and with joining (a new member has no customer yet). **Decision needed.** |
| 2 | Auto-ship **box 2**: optional, unticked, separate, full terms beside it, one-click cancel, confirmation email with billing descriptor and cancel link | Mostly built in 24c. Gaps: support contact and descriptor in the text and email; cancellation asks for an SMS code. The sentence "auto-ship is not required to earn commissions" is **not true under CNG's current plan** (auto-ship unlocks clothing earnings). **Decision needed.** |
| 3 | Clawback on cancel, return, refund, chargeback, across the whole tree; cancel before release, deduct or negative balance after | **Built** (Sprint 4 + Shopify listener): Books refunds and chargebacks, Shopify cancellations and refunds, negative balances recovered from future earnings, Refunds & clawbacks screen. Will apply to the new retail commission too. |
| 4 | 10% on clothing sold through a member's link or website, paid as one lump sum on the **last day of the month**; first-month cutoff on the 10th; **20% discount** on every order through a member link | Not built. Retail orders are `retail_tbc` today (no commission). This answers that open rule. Page 2 and page 5 describe it differently. **Two details to confirm.** |
| 5 | Returns address for clothing and Books: 305 Trilith Pkwy, Ste 300 #1888, Fayetteville, GA 30214 | Not shown anywhere. |
| 6 | Honesty Receipt (retail log): customer name and email, product (Book/Clothing), quantity, payment method (cash, check, money order, credit/debit), certification box, receipt email to the customer; once a month with urgent reminders | Retail sales log exists (date, customer, items, amount, paid by, receipt no.). Needs the new fields, certification, customer email and reminders. |
| 7 | Website templates: library of pre-approved designs; change colours, edit and move prompts, different layouts, banners and messages | 4 designs, 8 colours, 2 fonts, drag-and-drop sections, checker (24a). Gaps: more designs and section layouts, a CNG-approved banner/message library. |
| 8 | Dashboard (mobile and desktop): **payment clock and wallet first** | Wallet and countdown are on Wallet & payouts; the dashboard opens with other cards. |
| 9 | Team page: a more visual, less technical genealogy tree (examples: photo cards, levels, connectors, summary tiles) | Functional tree. Needs a redesign. |
| 10 | Shopify member sign-in on Grow (15 Dec): create each member as a Shopify customer tagged Member; members verify their email once with Shopify's code and stay signed in | Not built. Fits Grow; no Plus needed. |
| 11 | Attribution: **last click wins** within 30 days; member ID saved to the cart | Cart attribute: built. Rule is **first click wins** today, both on the Shopify script and our own sponsor links. Client confirmed last click on 15 Dec. |
| 12 | Spanish on Shopify (done by the support team in Shopify); Super Admin stays English | Done / agreed. No platform work. |

## Market leaders

- **Retail commission / customer discount**: Young Living, doTERRA, Arbonne and Rodan + Fields give retail customers a
  discount or "preferred customer" price through the member's link and pay the member the margin or a retail bonus,
  usually monthly. Monat and Arbonne use per-member links or codes that carry both the discount and the attribution.
- **Retail-sale verification**: Herbalife records each retail sale with a receipt to the customer; Amway-style rules
  (the "10 retail customers" and "70% rule") tie bonus eligibility to verified customer sales in the period, not to each
  purchase.
- **Auto-ship consent**: subscription leaders (Amazon Subscribe & Save, Shopify Subscriptions) use one unticked box per
  subscription, terms beside it, an emailed acknowledgment and online cancellation without extra hurdles.
- **Genealogy**: Exigo, Icentris and Trinity show card nodes with photo or initials, rank and status, zoom and
  pan, a search box, and summary tiles; money amounts of other members are usually hidden.

## Their weaknesses

- Verification that is self-declared only (a tick box) is easy to game; customer confirmation by email is rare.
- Shared discount codes leak to coupon sites and lose attribution.
- Genealogy trees that show other members' earnings or "investments" create income-claim and privacy risk.
- Many show retail payouts once a month without a refund window, then claw back after payment, creating negative balances.

## Recommendations (for approval)

**25a · Attribution: last click wins (small, confirmed).** Shopify script and our own sponsor links both switch to
"the latest link clicked wins for 30 days". The cart keeps the member ID (already). The Connections guide gets the new
script; CNG pastes it once in the theme.

**25b · Auto-ship check boxes.** Keep the two boxes separate and unticked, terms beside them (built). Add CNG's support
email and phone, the card statement descriptor and a direct cancel link to the box text and the confirmation email.
Cancellation becomes one click plus a confirmation (no SMS code), as the client asks. **Box 1** and the sentence about
commissions wait for William's answers (below); we build whichever he picks as a comp-plan setting, not hard-coded.

**25c · Honesty Receipt.** Upgrade the retail sales log to the client's form: date, customer full name, customer email
(required), product Book/Clothing, quantity, amount, payment method (cash, check, money order, credit/debit), and the
certification box (unticked, required). Remove the receipt number field. The customer gets a receipt email with
**"Did you make this purchase? Yes / No"**: Yes marks the sale *verified*, No sends it to Compliance (A17). Reminders: on
the 1st if no receipt was recorded last month, then urgent reminders 7, 3 and 1 day before month end until one is
recorded. A11 shows verified / unconfirmed / disputed receipts.

**25d · Retail 10% commission, 20% link discount, month-end lump sum.**
- 10% of the post-discount subtotal (no shipping or tax) of each **non-member** clothing order attributed to a member's
  link or website, paid **only to that member** (no upline), as a "Retail commission" line in the ledger with its plan version.
- Accrues during the month; paid as one lump sum on the **last day of the month**. To protect against refunds, an order
  counts in a month once its 13-day hold has passed by that day; later orders roll into the next month.
- First-month rule: joined on or before the 10th → first payout on the last day of that month; after the 10th → the last
  day of the next month (earned amounts are kept, not lost).
- 20% discount: one **personal Shopify discount code per member**, created through the Shopify Admin API and applied
  automatically by the link script. The code also identifies the member, so attribution survives even if the cookie is lost.
- Payout schedule gets a "last day of the month" option; automatic payouts (24b) run that day.
- Clawback, cancellation and refund rules stay as they are and cover these lines.

**25e · Dashboard: wallet and payment clock first.** On mobile and desktop the dashboard opens with available balance,
next payout date and amount, and the release countdown of held commissions.

**25f · Visual genealogy.** Redesign the Team page: card nodes (photo or initials, name, member ID, rank, active
status), level labels and connectors, zoom, pan, expand and collapse, search, level filter, and summary tiles (team size,
new this month, active, team volume). No earnings of other members on the cards (income-claim and privacy risk; the
examples show amounts). Members can add an optional profile photo in Profile settings, checked like website photos.

**25g · Website template library.** Grow from 4 to 8 designs; 2–3 layouts per section (e.g. photo left/right/top);
a **CNG-approved banner and message library** (seasonal, promotions, events) that members can add and place but not
reword; CNG manages it on A26. Colours, fonts, drag-and-drop and the checker stay.

**25h · Members as Shopify customers (Grow).** When a member joins (and for existing members, once), create or update
their Shopify customer through the Admin API, tagged `CNG Member` with their member ID. They sign in to the store
with Shopify's email code; Shopify keeps them signed in for its own session length. The "Shop clothing" button opens the
store with their email filled in. Shopify Plus single sign-on stays an option for later.

**25i · Returns address.** One company setting, shown in the help centre ("Returns"), on order confirmation emails for
Books and on the Books page. CNG adds the same address in Shopify and in its Lulu account.

**Clawback (3) and Spanish (12):** no new build; we add tests that the new retail commission is clawed back.

**Order:** 25a → 25b → 25c → 25d → 25e → 25f → 25g → 25h → 25i. One PR each, CI green, merged and deployed.

## TO BE CONFIRMED (William, and counsel where noted)

1. **Box 1.** Should commissions depend on recorded retail customers? We suggest: a member earns commissions for a month
   only if they recorded at least one *verified* Honesty Receipt that month (new members exempt in their first month),
   as a setting. Or keep box 1 as a certification only, with no effect on pay. (Counsel.)
2. **Box 1 vs "own use".** Box 1 says the order is for a waiting retail customer; the 24d attestation says the book is for
   the member's own use. Which one stays? (Counsel.)
3. **Box 2 wording.** It says auto-ship is "not required to earn commissions". Today auto-ship unlocks clothing earnings.
   Change the plan (any Books purchase unlocks clothing) or change the sentence? (Counsel.)
4. **Page 2 vs page 5.** Are "Final day of the month 10%" (page 2) and the "10% commission rule" (page 5) the same bonus?
   We assume yes: non-member orders only, on the post-discount subtotal without shipping and tax.
5. **20% discount.** Does it also apply when a member buys through their own link? We suggest no (it would also lower
   commission volume).
6. **Box 2 details.** Support email and phone, and the card statement descriptor (from NMI).
7. **"Possible AVOID" (15 Dec, item 1).** We read it as "avoid Shopify Plus; use the Grow approach". Please confirm.

## Status (23 Dec 2026)

Approved by Srini on 23 Dec 2026. Built, merged and deployed: 25a, 25c, 25e, 25f, 25g, 25i; 25h in its PR.
Waiting for William's answers (questions 1–7 above): **25b** (auto-ship wording, box 1) and **25d** (retail 10% and 20% link discount).

| Item | PR | What shipped |
|---|---|---|
| 25a Last click wins | #50 | Sponsor links and the Shopify theme script remember the latest member link for 30 days. CNG re-pastes the script from A15 → Shopify. |
| 25e Wallet first | #51 | Dashboard opens with withdrawable money, next payout date and estimate, and a live countdown to the next release. |
| 25i Returns address | #52 | Company setting on A23 (also support email, phone and card statement name for 25b). Shown in the help centre, on Books and in Books emails. |
| 25c Honesty Receipt | #53 | The client's form and certification on D10; receipt email to the customer (Yes → verified, No → A17 case); account emails refused; shared customer email flagged; unanswered after 30 days → unconfirmed; monthly and urgent reminders; A11 counts. |
| 25f Visual team tree | #54 | Org-chart cards (photo from the published website or initials, ID, level, CP rank, status), connectors, show levels 1–5, zoom, drag, search, summary tiles. No earnings on cards. |
| 25g Templates | #55 | 8 designs, 12 colours, layouts per section, CNG banner library on A19 (checked wording, audited, dates). |
| 25b Box 1, box 2, optional auto-ship | #57 | Customer Verification certification replaces "own use" at every Books checkout (version on the order); box 2 in William's wording with support contact and notice period; one-click cancel; plan v30.x: auto-ship no longer needed for clothing. |
| 25d Retail bonus and member codes | #58 | 10% month-end bonus on customer clothing orders (after discount, before tax/shipping; 13-day hold; 10th cutoff; clawed back); personal 20% code CNG-<id> applied by the share link and for the member's own buys; credit by code; upline-on-customer-orders switch (off). |
| 25h Shopify customers | #56 | Members created or matched in Shopify, tagged "CNG Member" and "CNG-<id>"; email changes follow; tags removed when membership ends; daily backfill; "Sign in to the store" card. |

## CNG actions
- Shopify: add **write_customers** to the CNG Platform app scopes, release, approve in the store (25h). Re-paste the theme script (25a).
- A23: enter support email, phone and the card statement name (needed for 25b's wording).
- A19: review the four starter banners and add Spanish where wanted.

## William's answers (23 Dec 2026) and decisions
- Box 1 is a certification only; pay stays real-time with the 13-day hold. "For my own use" left out for now.
- Auto-ship optional; one Books purchase per 30-day cycle opens clothing (milestone approach).
- 10% bonus is extra to the plan, month-end, on clothing through the member's link or site.
- 20% discount applies to members' own purchases too (wholesale); no public discount.
- Shopify Plus not needed. Automatic sign-in from outside Shopify is Plus-only; discount and credit do not depend on sign-in.
- MCS recommendations agreed by Srini: bonus on the subtotal after discount; no bonus on own purchases; upline on customer orders built but off until William confirms margin.

## End-of-sprint review
- All nine items built, merged with CI green and deployed (PRs #50–#58). 578 tests pass; stray HTTP is now blocked in every test.
- Found and fixed while building: a customer order under the "difference" method would have paid the tree nothing; customer orders are now priced on their own and kept out of the seller's own-purchase accounting. Old wording that said auto-ship unlocks clothing, or that customers "pay the same price", was updated everywhere, including existing member sites (starter text only).
- Journey document with screenshots and tests: CNG-Sprint-25-Journey-and-Tests.pdf.
- CNG actions before launch: Shopify scopes write_customers, read_discounts, write_discounts; re-paste the link script (also into the new theme); A23 support details; review banners; William's margin check for the upline switch.
