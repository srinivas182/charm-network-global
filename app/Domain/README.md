# app/Domain — business areas

Each folder holds the business logic for one area. Controllers call into these; domain code never depends on HTTP (enforced by `tests/Arch`).

| Area | Responsibility | Arrives |
|---|---|---|
| `CompPlan` | Versioned plan settings, validation, plan-at-time lookup | Sprint 0 ✓ |
| `Commissions` | Calculators (deflation, lesser-of-two ✓), engine, ledger | Week 3 |
| `Members`, `Genealogy` | Accounts, sponsor placement, closure table, moves (✓); forfeits | Sprint 1 ✓ / Week 2 |
| `Enrollment`, `Security` | Join flow, agreements, SMS codes, devices | Sprint 1 ✓ |
| `Cycles` | 30-day cycles, active / dormant / restart window | Week 2 |
| `Commerce` | Books checkout, auto-ship, NMI, Avalara, Lulu | Week 2 |
| `Shopify` | Custom app, webhooks, attribution, reconciliation | Week 2 |
| `Wallet`, `Payouts` | Hold, releases, Paymenture, negative balances | Weeks 3–4 |
| `Compliance`, `Tax` | KYC, retail log, attestations, W-9/1099, privacy | Weeks 4–5 |
| `Admin` | Capabilities, staff roles (✓), platform install (✓), overrides | Sprint 1 ✓ / Week 4 |
| `Integrations` | Integration health | Week 5 |
