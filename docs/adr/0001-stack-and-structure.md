# ADR-0001 — Stack and code structure

**Status:** Accepted (Sprint 0)

## Decision
- **Laravel 12 + React 19 (TypeScript) via Inertia.js 2**, Tailwind v4 and shadcn/ui. This is MCS's standard stack for all projects. One app serves the public pages and both back offices.
- Code structure:
  - `app/Domain/<Area>`: business logic per area (CompPlan, Commissions, Members, Genealogy, Cycles, Commerce, Shopify, Wallet, Payouts, Compliance, Tax, Admin, Integrations).
  - `app/Support`: shared building blocks with no business knowledge (Money, PlatformClock, Audit, Idempotency).
  - `app/Http`: thin controllers and requests only.
- Rules enforced by Pest architecture tests (`tests/Arch`).

## Why
- One codebase and one deploy; server-side routing and auth, with a modern React UI.
- Clear boundaries let four developers work in parallel during the 5-week build.

## Alternatives considered
- A separate API with a React SPA: more moving parts (CORS, token auth, two deploys) and no benefit for a single client app. A public API can be added later for mobile apps.
- The GMLM multi-client core: rejected. CNG needs a standalone codebase it owns outright.
