# Sprint 0: Foundation (Week 1, days 1–2)

**Goal:** a modern, easy-to-use, interactive platform that helps CNG grow and helps members work more productively. Sprint 0 lays the base that lets four developers build in parallel from Day 3 without cutting corners on security, scale or correctness.

---

## 1. Start of sprint

### 1.1 What the requirement says
From checklist v30 and Platform Specification v1.1:
- **Ownership:** 100% source code and database ownership from Day 1, deployed on CNG's own server, with no backdoors, licence checks or kill switches (8.5).
- **Scale and reliability:** 100,000+ members, stateless servers, background queues with retries, monitoring and alerts (8.6, 7.5).
- **Security:** a security baseline from the first commit (8.1, 8.2).
- **Correctness:** penny-exact commissions, deflation rounding and a single authoritative time zone (4.2, 8.3).
- **Delivery:** go-live in 5 weeks.

### 1.2 What the market leaders do

| Leader | What they do well | Where they fall short |
|---|---|---|
| Exigo | Full-stack platform for large, established direct-selling companies | Starts around $5,000/month (Capterra). Vendor-hosted, so the client rents rather than owns. Plan changes usually go through vendor services. |
| ByDesign (Freedom) | All-in-one platform built for international scale | About $3,000–$8,000+/month (2026 buyer's guide). Lock-in. Dated back-office UX. |
| DirectScale | Cloud-native, highly configurable, good self-service portals and APIs | Still a rented subscription. Custom work goes through the vendor's extension model. The client can't take the platform with them. |
| Licensed scripts (Infinite MLM, Epixel …) | Lower price, source often included | Older PHP stacks and batch commission runs. Custom forks become hard to upgrade. Little automated testing of comp-plan rules. |

### 1.3 Our recommendations (approved 9 Dec 2026)
1. **A plan-testing harness from Day 1.** Every checklist example runs in CI.
2. **Feature flags (Pennant)** so we can merge daily and switch features on per environment.
3. **Explainable-ledger foundations:** the rule and plan version are stored with every commission.
4. **Accessible, mobile-first components** (shadcn/Radix).
5. **Hosting-neutral deploy scripts** for CNG's AWS or DigitalOcean account.

---

## 2. What was built

| Area | Delivered |
|---|---|
| Application | Laravel 12 + React 19/TypeScript (Inertia 2, Vite, Tailwind v4, shadcn/ui), Horizon, Pennant, Sentry |
| Building blocks | `Money` (integer cents, round-down), `PlatformClock` (America/New_York, DST-safe), `AuditLogger` + append-only `audit_logs`, `InboundEventProcessor` + `webhook_events` (exactly-once) |
| Comp plan | `comp_plan_versions` (validated, frozen once live, effective-dated), v30 seeded, `CompPlanRepository::at()`, `DeflationCalculator`, `ClothingMatchCalculator` |
| Plan harness | Books levels and the $152.65 total, CP brackets including the $1,333.32/$1,333.33 boundary, scenarios A–D, deflation tests A–C, bracket-crossing splits |
| Screens | Member and Super Admin layouts, menus with D/A screen codes, a placeholder for every screen showing its delivery week, live read-only **A10 Comp plan settings** |
| Security | Security headers (CSP, HSTS in production, frame denial), Horizon and `/admin` behind an admin gate, encrypted sessions, email verification required, destructive DB commands blocked in production |
| Operations | `/health` (database, cache, queue), Docker setup (PHP 8.4, Nginx, MySQL 8.4, Redis, Mailpit, Horizon, scheduler), zero-downtime `deploy.sh` and `rollback.sh` |
| Quality | Pest unit, feature and architecture tests; Larastan level 8 with no baseline; Pint; ESLint; Prettier; strict TypeScript; Vitest |
| CI | Quick checks on drafts, full suite when ready, security audit and secret scan, a single "CI passed" status |
| Docs | README, CLAUDE.md engineering rules, ADR-0001 to ADR-0008, CI and design-system notes |

---

## 3. End-of-sprint review

### 3.1 Leaders vs. what CNG now has

| Topic | Leaders | CNG after Sprint 0 |
|---|---|---|
| Ownership | Rented platform; leaving means re-platforming | CNG owns the code and database; deploys to its own cloud |
| Plan changes | Vendor service tickets | Versioned settings, validated, effective-dated, proved by the plan harness |
| Trust in numbers | Totals, little explanation | Each commission will carry its rule ("CP3 vs CP6 → CP3", "deflation bracket 2 · 50%") and plan version |
| Correctness | Batch runs, manual fixes | Integer cents, round-down rule pinned by the client's own benchmarks, exactly-once event processing |
| UX | Desktop-first, dated back offices | React, mobile-first, accessible components, consistent screen codes |

### 3.2 Our inputs
- The client's checklist numbers only reproduce with **round-down** rounding, so this is now the platform rule (ADR-0002).
- The 13-day hold uses the **same local time 13 calendar days later** in the platform zone, so it stays correct across daylight-saving changes.
- **Email verification** is switched on for all accounts, ahead of the dual-verified email change in D13.

### 3.3 Best recommendations for the next sprints
1. **Make the GitHub repository private** and move it to a CNG-owned organisation (ADR-0008).
2. **Get the pending business rules decided this week:**
   - how mid-cycle clothing upgrades are paid;
   - whether commissions for unqualified uplines are skipped onward or kept by CNG;
   - what happens to the downline of a forfeited position;
   - the time zone;
   - definitions of QA-01 to QA-22.
3. **Open the third-party accounts now:** NMI sandbox, Shopify staff access, Lulu sandbox, Avalara, Paymenture sandbox and Twilio. These are on the critical path for Weeks 2–4.
4. **Week 1 rest (Sprint 1):** members, sponsor links, root 3333, the genealogy closure table with a 100,000-member seeder, staff roles to replace the bootstrap admin list, and the D0 landing and D1 join screens.
5. **Turn on branch protection on `main`** with "CI passed" as the required check.
