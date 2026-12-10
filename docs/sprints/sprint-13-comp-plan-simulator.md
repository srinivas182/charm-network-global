# Sprint 13: Comp plan "what-if" simulator

**Goal:** before CNG changes the comp plan, William sees what the change would have done to real money: total payout, payout as a share of sales, and exactly who gains or loses. Then he publishes exactly what he tested.

## 1. Start of sprint
### 1.1 Requirement
A10 could only change business rules; the money values (Books per level, clothing brackets, deflation, hold) needed a developer, and nobody saw the effect of a change in advance.

### 1.2 Market leaders and where they fall short
| Leader | What they offer | Weakness |
|---|---|---|
| Exigo (now with DirectScale) | Plan modelling in a separate sandbox; what-if commission runs | Enterprise pricing; the sandbox is a copy that drifts from production; corporate team plus vendor help |
| ByDesign (Freedom) | Models rate, threshold and qualification changes | Summaries only: not which members lose |
| Epixel | Impact by rank/team/market; payout-liability simulator | Free tools use hypothetical network sizes and averages, not real orders |

Common gaps: simulation logic differs from the live engine; made-up data; re-typing numbers to publish; no audit of who approved what. Industry benchmark: commissions at about 35–45% of sales.

### 1.3 Recommendations (approved: "yes")
Same engine logic in dry run; real history; editable drafts; results William can act on (totals, ratio, by level, winners and losers, member drill-down, CSV); guardrails; simulate → publish in one flow; saved scenarios; queued runs under a minute for 20,000 orders. No growth projections or member-facing calculators.

## 2. What was built
| Area | Delivered |
|---|---|
| Decision facts | The engine now stores, on every ledger line, what it knew: ranks and spends, auto-ship, the cycle, and why an upline was skipped. Levels that are used but pay $0 (rank difference already paid) are kept as $0.00 lines. This makes every walk replayable. |
| Replay | `PlanReplay`: replays every paid Books and clothing order and every reversal in the period, starting one cycle earlier so deflation and the "difference" method see the whole cycle. Baseline mode uses the plan versions that were live; proposed mode re-ranks and re-qualifies from recorded spends. Uplines the engine never needed, and orders it did not pay (restart not paid, buyer not qualified), are priced from cycle records and marked **estimated**. |
| Accuracy check | Every run first replays history as it happened and compares with the ledger line by line ("190 of 190 lines reproduced exactly"). |
| Drafts | `plan_drafts`: Books per level, clothing qualifying spend, bracket starts and amounts per level, deflation bracket and levels, hold days, and the five business rules. Saved through the plan validator; a plain-words list of what changed. |
| Results | Totals now vs draft, change in $ and %, payout ratio against product sales (amber above 40%, red above 45%), by type and level, gain/lose/no-change counts with a distribution, top 10 gains and losses, member search, line-by-line before/after with reasons, CSV. Sense checks compared with today's plan. |
| Publish | Only a draft simulated after its last change; a start date from tomorrow (midnight New York time) later than any scheduled version; reason and SMS code; audited; creates the next version (e.g. v30.2) with exactly the simulated settings. |
| Screens | A10 → "Plan editor & simulator" (drafts list), draft editor with run and publish, results page with live progress. |
| Demo data | `php artisan cng:demo-activity --under=3334 --members=40` builds a team through the real sign-up, checkout and Shopify services (never in production). |

### 2.1 Tests and performance
10 feature tests: unchanged draft reproduces the ledger to the cent and writes nothing; L1 change moves exactly the expected amounts; roll-up → company moves money; clothing brackets re-rank; invalid drafts refused and warnings shown; publish rules; screens and permissions; publishing with code and reason; uplines beyond the recorded walk are estimated; restart purchases paid when the draft says so. Performance (`composer perf`): **20,000 orders / 109,000 ledger lines simulated in about 5 seconds** (target under 60).

## 3. To be confirmed (CNG)
- Whether a published change should start for everyone on the chosen date (built) or per member at their next cycle.
- Who besides William may publish plan changes (today: staff with `comp_plan.change`).

## 4. End-of-sprint review
Delivered as approved. The ledger stays append-only; the only engine change is that it now keeps its decision facts and $0 levels on the lines it writes.
