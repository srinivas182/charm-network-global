# ADR-0003 — Comp plan as versioned configuration; append-only ledger and audit log

**Status:** Accepted

## Decision
- **Comp plan values** (Books level amounts, CP 1–13 matrix, deflation bracket, cycle, restart window, hold days, fees) live in `comp_plan_versions.settings` (JSON).
  - A version is validated on save (`CompPlanValidator`) and frozen once live.
  - A new version takes effect from a future date. The engine always asks for the plan **at the transaction time**, so changes are never retroactive.
  - v30 is seeded from `database/data/comp_plan_v30.php`.
- **Plan-testing harness:** every worked example in the client's checklist (Books levels, scenarios A–D, deflation tests A–C) is a test in `tests/Unit/CompPlan/PlanHarnessTest.php`, run in CI.
- **The audit log and the commission ledger are append-only.** The models refuse updates and deletes; corrections are new reversing entries.

## Why
Market leaders typically sell plan changes as paid services. CNG can change its plan itself, safely, and see the effect proved by tests before it goes live. Every amount can be explained later from its plan version and rule.
