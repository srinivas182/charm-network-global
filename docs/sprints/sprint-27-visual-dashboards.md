# Sprint 27 · Visual dashboards (distributor D3/D4 and Super Admin A1)

Source: Srini, 26 Dec 2026: "dashboard looks very plain … make it modern, visuals (graphs, bars, charts, KPIs),
professional and colorful, easy to use, best user experience", for both distributor and admin. Mockups shared the same
day (`CNG-Dashboard-Mockup-Distributor.png`, `-Distributor-Dark.png`, `-Admin.png`) and approved to build.

## Requirement

| Screen | Today | Problem |
|---|---|---|
| D3/D4 Dashboard | Wallet clock, banners, checklist, cycle plan, 4 small text stats, deflation bar, team-by-level table, link card | No trends: a member cannot see whether income or team is growing. Every card has the same weight. Little colour. |
| A1 Overview | 8 number cards (today / 7 days), a 7-day release bar list, attention list, activity | No time range, no trend charts, no comparison with the previous period, no top earners or recruiters, no sales mix. |

## Market leaders

- **MLM back offices**: Exigo, ByDesign, Direct Scale and Party Plan Hub put the member's earnings trend, rank
  progress and team growth on the first screen, usually as charts with a "next step" card.
- **Business dashboards**: Stripe, Shopify Analytics and Mixpanel open with 4–6 KPI tiles, each with a sparkline and a
  change against the previous period, then one large trend chart and a date range picker.

## Their weaknesses

- MLM back offices are dense and table-heavy; ranks and volumes use jargon (PV, GV, legs) new members do not understand.
- Many show income figures without context, which raises income-claim risk (FTC); totals rarely link to the detail.
- Business dashboards are built for analysts: many charts, few actions; dark mode is often an automatic colour flip that
  loses contrast.

## Our recommendations (approved 26 Dec)

1. **Distributor dashboard**
   - Greeting header with photo, status, member ID, sponsor and the two main actions (Share my link, Shop clothing).
   - Four KPI tiles: *Earned this month* (hero tile, 6-month sparkline, change vs last month), *Withdrawable now*
     (held and next release), *Team size* (new this month, active), *Clothing this cycle* (progress to the minimum or
     to the next CP rank).
   - Charts: *My earnings* (last 6 months, Books vs Clothing, stacked bars), *My progress* (ring for this cycle's
     clothing goal, cycle day, CP rank), *My team by level* (active / dormant / pending, stacked bars), *Team growth*
     (people joining each month).
   - Keep everything that works today (dormant banner, follow-ups, payout clock first-class, checklist, cycle plan,
     deflation, link, recent commissions, celebrations), laid out in the new grid.
   - Earnings are the member's own; no income claims; "after deflation" stated.
2. **Super Admin overview**
   - Range picker: Today, 7 days, 30 days (default), 90 days, 12 months. Every figure follows it.
   - Five KPI tiles with sparkline and change vs the previous period: Revenue, New members, Commissions (and % of
     revenue), Owed to members (withdrawable vs held), Active members.
   - Charts: *Revenue by day/month* (Books vs Clothing, stacked area), *Members by status* (donut with values),
     *New members per day*, *Payouts due next 7 days*, *Sales mix*, *Top earners*, *Top recruiters*.
   - *Needs attention* as coloured, clickable rows (adds support tickets waiting), then recent activity.
3. **Charts**: Recharts 3 (MIT, React 19 support, SVG, accessible tooltips). One shared chart kit
   (`components/cng/charts/*`) so every chart uses the same palette, axes and tooltip.
4. **Colour**: the validated categorical palette (blue Books, orange Clothing, aqua Active, yellow Restart due, violet
   New/team, green good) with separate dark-mode steps; CNG crimson is reserved for brand and actions, not data.
   Values and labels stay in text colours; every chart has a legend or direct labels and a text summary.
5. **Data**: two read-only services, `MemberDashboardTrends` and `AdminDashboardStats` in `app/Domain/Dashboard`, grouping
   by business date in the platform zone (`PlatformClock`). Money stays integer cents.

## Status

- [x] Plan and mockups
- [x] Data services and tests (`tests/Feature/Sprint27`, 7 tests)
- [x] Distributor dashboard
- [x] Super Admin overview
- [x] Spanish, dark mode, mobile check
- [x] Added during the sprint (Srini, 26 Dec): richer sidebar (wine-to-charcoal gradient, crimson current page) in both
      themes; menu item "My team" renamed **Genealogy tree**; `/team?view=list` opens the downline list; *Open tree* and
      *Downline list* buttons on the dashboard

## End-of-sprint review

| Item | Status |
|---|---|
| Distributor KPI tiles (earned this month with sparkline and change, active in team, team size, clothing this cycle) | Done. "Withdrawable now" moved into the payment clock, which stays first as William asked in Sprint 25. |
| My earnings (6 months, Books vs Clothing) | Done, stacked bars, current month highlighted, tooltip with total. |
| My progress (ring, cycle day, next steps, deflation) | Done. The ring follows the next clothing goal: the minimum, then each CP rank. |
| My team by level, Team growth | Done, with tree and downline-list buttons. |
| Admin range picker and 5 KPI tiles with change | Done (today, 7d, 30d, 90d, 12m). |
| Revenue chart, members donut, new members, payouts releasing, needs attention, top earners, top recruiters, sales mix | Done. Needs attention now includes support tickets waiting. |
| Accessibility | Legends, values in text, screen-reader tables per chart, palette validated for colour blindness in both modes. |

**Leaders and gaps (0–10, before → after):** at-a-glance trends 2 → 9 (Exigo/ByDesign 7); next-step guidance 6 → 9
(leaders 5, rarely tied to the cycle); admin period comparison 0 → 8 (Stripe/Shopify 9: we have no custom date range
yet); dark mode quality 6 → 9.

**Next recommendations:** custom date range and CSV export on A1; a goal planner ("what do I need this month to
reach $X") for distributors; weekly email digest built from the same figures.

---

# Sprint 28 · Paymenture test mode (28a) and genealogy tree redesign (28b)

Source: Srini, 26 Dec 2026: "connect sandbox … show test mode, so when we get the live account it's live" and "make the
genealogy tree more professional, like an MLM genealogy" (rated 5/10 before), approved to build.

## Market leaders and their weaknesses

- **Genealogy:** Exigo, ByDesign, Direct Scale, Party Plan Hub show photo cards with rank, volume and status, a binary or
  unilevel chart, zoom and search. Weaknesses: heavy, slow on big teams, cramped on phones, jargon (PV/GV/legs), search
  jumps to a member without showing the sponsor line.
- **Payout providers:** Hyperwallet, PayQuicker and Paymenture give a sandbox, but most MLM back offices only show the
  real wallet once live, so owners cannot rehearse the flow with their team.

## What we built

- **28a:** `PayoutMode` (test / sandbox / live) set automatically from A15. In test mode payouts land in a simulated
  Paymenture wallet the member opens from Wallet & payouts, with balance, transactions and a simulated "withdraw to
  bank" (audited). Sandbox keys switch to the real Paymenture sandbox; live keys and Go live remove the badges.
- **28b:** level-coloured cards and connectors; photo or coloured initials with a status ring; CP rank, team size and new
  this month on every card; "Restart by" for dormant members; chart or outline layout (outline on phones);
  fit-to-screen and centre; search opens the sponsor line and highlights it; richer details panel (team, direct, new,
  sponsor line, Show in tree, Send a note); the admin Genealogy screen uses the same tree.

## End-of-sprint review

Genealogy 5 → 8.5/10 (leaders 7–8). Still to add if wanted: an overview mini-map for very large teams, PNG/PDF export of
the tree, and a left-to-right layout on desktop. Paymenture: waiting for CNG's sandbox key and secret; tax (W-9/1099)
API documents requested.
