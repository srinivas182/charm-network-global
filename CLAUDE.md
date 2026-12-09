# Engineering rules — Charm Network Global

These rules are binding for every change in this repository.

## Product
- Standalone platform for Charm Network Global (CNG). Not built on the GMLM multi-client core.
- Specs: CNG Platform Specification v1.1, Super Admin and Distributor User Journey v1.0 (screen codes A0–A16, D0–D14).
- Clothing is sold on the client's Shopify store (billyisaac.shop, Grow plan). The platform has no store; it syncs orders.
- Books Package (one book, $199.99) is sold only to members, only on this platform (NMI payments, Lulu printing).

## Non-negotiable rules
1. **Money is integer cents** (`App\Support\Money\Money`). Never floats. Splits and deflation round **down** to the cent.
2. **Comp plan values live in `comp_plan_versions`**, never in code. Engines read them through `CompPlanRepository::at($transactionTime)`.
3. **The commission ledger is append-only.** Corrections are new reversing entries. Every entry stores its rule and plan version.
4. **Every inbound provider event goes through `InboundEventProcessor`**, so each event is processed exactly once.
5. **One platform clock** (`PlatformClock`, America/New_York). Store UTC; evaluate business dates in the platform zone.
6. **Every admin action is audited** via `AuditLogger` with a reason.
7. **Thin controllers.** Business logic lives in `app/Domain/<Area>`, shared building blocks in `app/Support`. Domain code never depends on HTTP.
8. **External calls run on queues** with retries; checkout never waits for Lulu, Avalara commits, Paymenture or email.
9. **No backdoors**, hidden accounts, licence checks or remote kill switches. All keys belong to CNG accounts.
10. Pending client decisions are marked `TO BE CONFIRMED` in docs. Do not guess them in code: leave a clear seam and a test marked `todo`.

## Workflow
- One sprint per branch (`sprint/<n>-<name>`) and PR. CI must be green before merge; squash-merge to `main`.
- Each sprint doc (`docs/sprints/`) has: the requirement, market leaders, their weaknesses, our recommendations (approved before building), and an end-of-sprint review.
- Run `composer check` and the npm checks locally before pushing. Draft PRs run quick checks only; mark ready for the full suite.
- Larastan level 8 with no baseline and no `@phpstan-ignore`. Fix the cause.
