# Sprint 15: Income Disclosure Statement + Member 360

Branch `sprint/15-income-disclosure-member-360`. New admin screen **A18 · Income disclosure**,
a public page at `/income-disclosure`, and **Member 360** at `/admin/members/{id}` (A2 drill-down).

## 1. Start of sprint

### 1.1 Requirement
- A yearly Income Disclosure Statement (IDS) showing what members really earn, built from the
  commission records, shown wherever people are recruited.
- One support screen with everything about a member, so staff stop clicking through six pages.

### 1.2 Market leaders and where they fall short
- **Income disclosure:** large direct-selling companies publish a yearly PDF; MLM platforms
  (Exigo, Trinity, ByDesign) leave it to report exports.
  - Built by hand in spreadsheets; figures can't be traced to the ledger.
  - Often leave out members who earned nothing, which flatters the numbers.
  - A PDF hidden in the website footer, not where recruiting happens.
- **Member 360:** Salesforce and HubSpot contact records; member screens in Exigo and ByDesign.
  - MLM member screens show account details only; orders, commissions, payouts, tax, risk and
    the audit trail are separate screens.
  - Support can't see why someone wasn't paid without asking finance.

### 1.3 Recommendations (approved: "continue")
1. Statement built from the ledger for any period; every member counts, including $0 earners;
   by rank and by time as a member; median, average, lowest, highest, middle half; purchases.
2. Draft, preview, counsel's wording (`TO BE CONFIRMED`), publish as a frozen version with a
   public page and PDF; audited.
3. Linked from the join step (with the existing tick box, now recording the published version),
   the landing page footer and the Share page. Landing pages follow in Sprint 16.
4. Groups under 10 members are combined so no one's income can be worked out.
5. Member 360 with tabs: summary, Books & auto-ship, clothing, commissions (with the reason for
   every line, including skipped), wallet & payouts ("why not paid"), tax/ID/agreements, risk,
   notes, activity.
6. Staff notes with pinning, audited; each tab checks its own permission.
7. Performance: 10,000 members over 5 years under 10 seconds; tabs load one at a time.

## 2. What was built
- **`app/Domain/Disclosure`:** `DisclosureBuilder` (three grouped queries over the ledger,
  orders and cycles; small-group merging; suppression below 10 members), `EarningsStats`
  (integer cents, nearest-rank percentiles, median rounded down), `IncomeDisclosure` model,
  `IncomeDisclosures` service (create, rebuild, update text, publish, delete draft; all audited).
- **Publishing rules:** refused while the counsel placeholder is in the text, before the period
  has ended, or if the figures are more than a day old. Version names `IDS-<name>-v<n>`; the
  previous statement becomes "superseded" and stays online.
- **Join:** the "I have read the Income Disclosure Statement" tick box links to the statement
  and records the published version (`agreement_acceptances.version`).
- **Public page and PDF:** `/income-disclosure`, `/income-disclosure/{version}`, `/…/pdf`,
  English and Spanish, mobile friendly.
- **Permission:** `income_disclosure.manage`, added to the Compliance role.
- **`app/Domain/Members/Member360`** and `MemberNote`; `Member360Controller`; page
  `admin/member-360.tsx`. "Open Member 360" from A2; risk case members link to it.
- **Tab permissions:** summary/notes `members.view`; orders/clothing `orders.view`;
  commissions/wallet `ledger.view`; tax & ID `kyc.review` or `tax.view`; risk `risk.review`;
  activity `audit_log.view`. A tab you can't see falls back to the summary.

### 2.1 Definitions used in the statement
| Item | Definition |
|---|---|
| Who counts | Every member activated before the period ends, whatever their status now. The company root account (#3333) is left out. |
| Earnings | Books and clothing commissions earned in the period, less reversals (refunds, chargebacks). Fees and payouts are not earnings. |
| Purchases | Paid orders in the period (Books Package, membership, shipping, tax), after refunds. Optional. |
| Rank | Highest CP rank reached in any cycle overlapping the period. |
| Time as a member | At the end of the period: under 1 year, 1–2 years, 2 years or more. |

### 2.2 Tests and performance
- `tests/Feature/Sprint15/IncomeDisclosureTest.php` (8 + 1 todo) and `Member360Test.php` (4).
- `tests/Performance/IncomeDisclosurePerformanceTest.php`: 10,000 members, 100,000 ledger lines,
  50,000 orders over five years built in **0.28 s**.

## 3. To be confirmed (CNG)
- Counsel's legal wording (publishing is blocked until it replaces the placeholder).
- Whether to show purchases next to earnings (on by default; a tick box per statement).
- Calendar year or plan year (any period can be chosen; the default is the last calendar year).
- Whether cancelled members should count only for the part of the year they were members (today
  they count for the whole period, which is the more conservative choice).

## 4. End-of-sprint review
- All approved recommendations built.
- Member 360 groups repeated messages per day (a day of commission alerts is one line).
- Names of combined groups ("CP3 to CP4") stay in English on the Spanish page.
