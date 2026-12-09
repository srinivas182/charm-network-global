# Sprint 1: Members, sponsor links, genealogy and staff roles (Week 1, days 3–5)

**Goal:** a modern, easy-to-use, interactive platform that helps CNG grow and members work more productively. Sprint 1 gives every member an identity, a place in the tree, a link to share and a safe way in. It also gives CNG's staff the controls to run it.

---

## 1. Start of sprint

### 1.1 What the requirement says
Checklist 1.1–1.2, 8.1, 8.1b, 8.6, and screens D0, D1, D2, D5, A0, A2, A3, A14:
- **Placement:**
  - unlimited width, but commissions are paid only 5 levels up;
  - each new member sits directly under the sponsor whose link they used;
  - anyone joining without a link goes under root **3333** (William Isaac Mills), with IDs counting up from 3333.
- **Dual position:** every member is both the top of their own tree and part of their upline's tree.
- **Security:**
  - passwords plus SMS codes for members and admins;
  - limits on attempts and repeat sends;
  - login messages that never reveal which accounts exist.
- **Admin control:** per-capability staff permissions, and an Owner-only member move with a reason and an audit entry.
- **Scale:** the 5-level upline lookup must take under 200 ms with 100,000+ members.

### 1.2 What the market leaders do, and where they fall short
This is our assessment from how these products are generally reviewed and demonstrated; it isn't from hands-on testing.

| Leader | What they do | Where they fall short |
|---|---|---|
| Exigo / ByDesign | Branded member sites, enrollment wizards, genealogy viewers | Long, desktop-first forms. Abandoned sign-ups are lost. Tree viewers slow down on big teams and are awkward on phones. Moving a member is a support ticket. |
| DirectScale | Modern self-service portals, configurable enrollment | Custom changes go through the vendor's extension model. Tree views lean on desktop. |
| Licensed scripts (Infinite MLM, Epixel) | Many plan types, tree and list views | Load the whole tree at once, so they slow down at scale. Dated, binary-plan-centric interfaces. Admin-or-nothing permissions. |
| Consumer sign-ups (Shopify, Stripe) | One question per screen, saved progress, instant checks | Not MLM-aware: no sponsor context or placement rules. |

### 1.3 Approved recommendations (9 Dec 2026)
1. Resume a half-finished sign-up from an emailed link.
2. **Friendly sponsor links** (`charmnetworkglobal.com/jane`) alongside ID links. **Approved.**
3. Phone-first team view: a list by level with a "needs help" filter on phones; the tree on desktop.
4. Scale proof in the repo: a 100,000-member performance test, run on demand and nightly on MySQL.
5. Fine-grained staff permissions from day one (Owner, Support, Compliance, Finance).

Decisions recorded:
- **18+ confirmation** is built in. Still to be confirmed by William.
- **Forfeited-downline rule** waits for William's decision (Week 2). The move tool is built now.

---

## 2. What was built

| Area | Delivered |
|---|---|
| Members and IDs | `members` with root 3333 created by `php artisan cng:install`. New IDs count up and are never reused. One account per email and per phone. |
| Genealogy | Closure table (`genealogy_closure`); `GenealogyRepository` (uplines, level counts, level lists, search, children); `GenealogyWriter` (attach, subtree move). |
| Sponsor links (D0) | `/3417` and `/jane`. First click remembered 30 days. Unknown, forfeited or cancelled links fall back to 3333. Real pages always win over link names. Landing prices come from the live comp plan. |
| Friendly link names | Lowercase letters, numbers and single hyphens, 3–30 characters, starting with a letter. A reserved list blocks page names and misleading names. Chosen once, unique for good. |
| Join (D1), steps 1–3 | Account → SMS phone check → annual plan and agreements (18+, distributor agreement, 3-day cancellation, income disclosure, optional SMS consent). Each acceptance is time-stamped with its document version. Progress is saved and resumable for 7 days from the emailed link. Step 4 (Books and payment) plugs in in Week 2. |
| Sign-in (A0 / D2) | Password, then SMS code (Twilio Verify; a log driver locally). "Trust this device for 30 days". New-device security email. 8 recovery codes. Limits: 1 code per 60 s, 5 per hour, lock after 5 wrong codes. Same message for wrong password, unknown email or disabled account. Disabled users are signed out on their next request. |
| My team (D5) | Level cards, a tree that loads one level at a time, a list per level with search and a "needs help" filter, and a member panel. Members see only their own downline, never contact details. |
| Members (A2) | Search by ID, name, email, link name or phone, with a status filter. Detail panel with masked contact details, sponsor, level counts, team size and last sign-in. |
| Genealogy (A3) | Any member's tree and upline. Owner-only move with preview, reason and SMS code confirmation. Audited. Past commissions unaffected. |
| Staff roles (A14) | Permission matrix (17 capabilities), staff invitations (password-set email, phone verified at first sign-in), role change and disable with reason. Owner-only powers can't be delegated, and at least one Owner always remains. All changes audited. |
| Access control | Every admin route checks its own capability. The menu shows only permitted screens. The temporary bootstrap admin list from Sprint 0 is removed. |
| Scale proof | `php artisan cng:seed-network --members=100000` and `composer perf`. Nightly GitHub workflow on MySQL 8.4. |

**Measured locally (SQLite, 100,000 members):** worst 5-level upline 0.4 ms, root level counts 0.3 ms, root children 4.2 ms. The target is under 200 ms.

---

## 3. End-of-sprint review

### 3.1 Leaders vs. CNG after Sprint 1

| Topic | Leaders | CNG |
|---|---|---|
| Sign-up | Long desktop forms; abandoned sign-ups lost | One question per screen, mobile-first, resumable from email on any device |
| Sponsor links | IDs or vendor-chosen URLs | ID **and** friendly name; first click remembered 30 days; safe fallback to root |
| Team view | Whole-tree viewers that slow down; desktop-first | Loads one level at a time (fast at any size), phone list with "needs help", private by design |
| Security | Password, optional 2FA | SMS code required for everyone, trusted devices, new-device alerts, recovery codes, no account enumeration |
| Admin control | Admin or not; moves by ticket | 17 per-capability permissions; Owner-only moves with preview, reason, SMS code and audit |
| Scale | Claimed | Proved nightly with 100,000 members on MySQL |

### 3.2 Our inputs
- **First click wins** for sponsor links, which matches how clothing attribution will work. A member's team isn't "stolen" by a later link.
- **Recently sent codes stay valid.** If someone signs in again within a minute, we tell them the last text is still good rather than texting again, which avoids burning their SMS limit.
- **Contact details stay private.** Uplines see a member's status and team size but never their contact details, which reduces poaching and privacy risk. This is to be confirmed by William.

### 3.3 Best recommendations for the next sprints
1. **William's decisions:** the forfeited-downline rule, the time zone, 18+ confirmation and showing downline contact details. All are needed before Week 2's dormancy engine.
2. **Accounts:** CNG's Twilio account is needed before any real member can sign in (production refuses the log driver), along with the NMI sandbox and Shopify staff access for Week 2.
3. **Week 2 (Sprint 2):** Books checkout (NMI hosted fields and vault), auto-ship scheduler, Avalara, Lulu, the cycle and status engine, Shopify custom app and attribution.
4. **Brand assets:** logo, colours, hero photo and brand statement to replace the D0 placeholders. Legal documents with versions for the agreements.
5. **D13 Security (Week 5):** change email or phone with dual verification, view and revoke sessions, regenerate recovery codes.
