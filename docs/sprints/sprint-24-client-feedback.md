# Sprint 24 — Client feedback after the demo (21 Dec 2026)

## Requirement (William, via Srini, 21 Dec 2026)
1. **Website templates:** ready-made templates that members edit and publish directly, with no Super Admin review. An easy drag-and-drop builder.
2. **Automatic payouts after the 13-day hold:** payouts run by themselves, with a visible countdown on every transaction.
3. **Shopify auto-login:** *on hold.* Needs Shopify Plus; Multipass is no longer offered to new stores. Srini will come back on it.
4. **Books and auto-ship messaging:** clear, structured wording that explains how Books orders and auto-ship work.

Plus the gap list already agreed for Sprint 24 (24d).

## Market leaders
- **Member websites:** Exigo and ByDesign replicated sites; Wix, Squarespace and Shopify Online Store 2.0 builders; Linktree-style profile pages.
- **Payouts:** Stripe Connect (daily, weekly or monthly automatic payouts after a set delay, with a minimum balance); PayQuicker and Hyperwallet scheduled disbursements; Uber and DoorDash earnings screens ("available on …").
- **Subscription wording:** Amazon Subscribe & Save, HelloFresh, Dollar Shave Club; the California Automatic Renewal Law (Bus. & Prof. Code §17600 ff.) and ROSCA.

## Their weaknesses
- **MLM replicated sites** are either locked (one fixed page, the member only changes a photo) or wide open (any text, including income and health claims, which regulators watch closely in direct selling).
- **General builders** have no compliance guard and no company-approved content.
- **MLM payouts** are often a monthly "commission run" a person presses; members cannot see when each amount becomes theirs, which drives support tickets.
- **Subscription pages** hide the renewal terms below the button; cancellation is hard to find. California requires the terms to be clear and conspicuous, next to the consent, before purchase, and an acknowledgment the customer can keep, including how to cancel.

## Our recommendations (for approval)

### 24a · Member websites: publish instantly, checked automatically
- **Builder:** members use the same drag-and-drop block builder as A26 (Website & blog), limited to CNG-approved blocks: hero, about me, the Books, clothing, video, testimonials (members' own words, no earnings), events, FAQ, contact. Live preview on desktop and phone; English and Spanish versions.
- **Ready templates:** four designs (Modern, Classic, Bold, Minimal), pre-filled with compliant default copy, so a member can publish in minutes and then edit.
- **Publish is instant.** The content checker runs at publish time. Income, lifestyle, health or guarantee claims are **blocked with an explanation** ("Remove 'quit your job' — income promises are not allowed") instead of going to a review queue. Legal footer, income disclosure link and company disclaimers are locked on every site.
- **Pictures:** re-encoded and stripped of metadata as today; no review.
- **Staff look afterwards:** A19 becomes a monitor: "Recently published" (last 7 days), "Near misses" (wording the checker warned about but allowed), and "Take offline" with a reason, as today.
- **Setting:** A19 "Review a member's first website before it goes live", default **off** (William can switch it back on).

### 24b · Automatic payouts with a countdown
- **Countdown on every commission:** "Releases in 8 days · 29 Dec" with a small progress bar, in Commission history, the wallet and Member 360; released lines say "Available since …".
- **Wallet:** "Next payout: Fri 1 Jan · estimated $412.50", with the reason if something blocks it (tax form, ID check, under the minimum, on hold).
- **Payout schedule (A7 setting):** monthly on a chosen day (default: the 1st) or weekly on a chosen day. The run starts by itself in the platform time zone.
- **Automatic approval within limits:**
  - Members pass the existing gates: approved W-9/W-8BEN, ID check when required, minimum balance, no risk hold.
  - Per-member limit for automatic approval (A7 setting, default $2,500): above it, that payout waits for Finance.
  - Funding: Finance enters the amount funded at the payout provider in A7; the run pays oldest balances first up to that amount and leaves the rest for Finance, with an alert.
  - "Pause automatic payouts" switch; every run audited as "Automatic payout run".
- **Members are told:** alert, email and push "Payout of $412.50 sent".
- **Provider:** PayQuicker and Paymenture (Paymenture API connected in 24e, from its documentation received 22 Dec).

### 24c · How Books and auto-ship work
- One **"How Books & auto-ship work"** panel and a 30-day timeline, used on: join step 3 (Books & payment), Books & auto-ship, the confirmation email, and the help centre (English and Spanish).
- Four parts: **What you get** (one book a cycle, printed and shipped by Lulu; price, shipping, tax); **When you are charged** (today, then every 30 days from your start date, next date shown); **What it unlocks** (Books keeps you active and earning on Books; auto-ship is also needed to earn on clothing); **How to change it** (skip, change card or address, turn off auto-ship online at any time, and what happens to your status).
- **Auto-ship consent:** the renewal terms sit next to the tick box and the pay button (price, every 30 days, continues until cancelled, how to cancel), plus a **confirmation email the member can keep** with the same terms and the cancel link.
- **Reminder:** an alert and email 3 days before each auto-ship charge ("$219.99 on 4 Jan to Visa ending 4242 · Skip or change").

### 24d · Agreed gap list (checklist v30)
Dual-verified email change, phone number change, ID check without payment, 14-day liabilities report, checkout attestation, member self-cancellation (3 business days), buyback report, QA-24 thresholds. (Recovery codes were done in round 3.)

**Order:** 24c (small, high value), 24b, 24a, then 24d. One PR each, CI green before merge, deployed after each.

## TO BE CONFIRMED
- Payout day and frequency (default monthly on the 1st), per-member automatic limit (default $2,500): William.
- ~~Paymenture API documents (24b with Paymenture).~~ Received 22 Dec; built in 24e.
- Final wording of the Books and auto-ship panel and emails: William; renewal terms reviewed by CNG's counsel.
- Whether the first website needs review after all (setting, default off): William.
- Shopify single sign-on (item 3): on hold.

## End-of-sprint review

### 24c · How Books and auto-ship work — done
- `HowBooksWork` panel (four parts + timeline) on join step 4 and Books & auto-ship; every figure comes from the live comp plan through `AutoshipTerms` (price, cycle days, reminder days, retry days), so the words never drift from what is charged.
- `AutoshipConsent` box with the renewal terms beside it; required (`accepted_if:autoship,true`) on join and when turning auto-ship on. Each subscription records `terms_accepted_at` and `terms_version` (raise `AutoshipTerms::VERSION` when the wording changes).
- `AutoshipConfirmed`: a required email the member keeps (what you get, what you pay, next charge, reminder, how to change or cancel, terms version), sent after the database commit.
- The 3-day reminder already existed (`autoship_reminder_days`); its email now also says how to stop before the charge.
- Help centre article "How Books and auto-ship work" (EN/ES), installed by migration without touching edited articles.
- Tests: `tests/Feature/Sprint24/AutoshipMessagingTest.php` (+1 todo: wording approval by CNG and counsel).

### 24b · Automatic payouts with a countdown — done
- Every commission line (dashboard, wallet, commission history, A8 ledger) shows "Releases in N days · date" with a progress bar while held, and "Available since …" after (`resources/js/lib/release.ts`, tested in Vitest).
- Wallet & payouts opens with "Next payout: date · estimated $X" (`NextPayout`): released money plus money that releases before that day, with every reason it would not be paid (checklist gates, minimum, over the automatic limit, paused).
- `AutoPayoutSettings` (A7 card, SMS code + reason, audited): monthly on a day 1–28 (default the 1st) or weekly; per-member automatic limit (default $2,500); pause; "Record funding" adds what Finance sent to the provider.
- `AutoPayoutRun` runs inside `cng:daily` on the payout day only, once: drafts with the usual gates, approves payouts within the limit and the funding, longest-waiting members first, in a batch marked *automatic*; the rest stays in the draft for Finance. If the provider refuses, the payouts go back to the draft and nothing leaves the wallets. Audited as `payouts.auto_run`.
- Members get "Payout of $X sent" when any batch is approved, then "paid" or "could not be completed" as before.
- Tests: `tests/Feature/Sprint24/AutoPayoutsTest.php` (+2 todos: Paymenture API; schedule and limit confirmed by CNG).

### 24a · Member websites: publish instantly, checked automatically — done
- Builder: sections now reorder by drag and drop (dnd-kit, keyboard-accessible, arrows kept); the top section stays first. Fourth design **Minimal** (white space, products first) alongside Modern, Classic and Bold; English and Spanish starters as before.
- `SiteEditor::publish` publishes straight away, photo included. Wording the claim checker flags **blocks** the publish; the member sees one line per phrase, e.g. "Remove “quit my job”: income promises are not allowed." (`ClaimChecker::explain`, EN/ES), and the live site is untouched. The attempt is kept (`blocked_at`, `blocked_flags`).
- Legal footer and Income Disclosure link stay locked in the renderer on every design.
- A19 is now a monitor: **Recently published** (7 days, the default tab), **Blocked at publish** (30 days, with the phrases), review queue, live, offline, all. Taking a site offline marks it `held_by_staff`, so its next publish is reviewed.
- `MemberSiteSettings`: "Review a member's first website before it goes live", default **off**, switched on A19 with a reason (audited).
- Sprint 16/17 tests updated to the new rules; new tests in `tests/Feature/Sprint24/MemberSitesPublishTest.php` (+1 todo: William's decision on first-site review).

### 24d · Agreed gap list — done
| Item | What was built |
|---|---|
| Dual-verified email change | Profile settings: SMS code (or password if no phone) **and** the link sent to the new address (24 h). The old address is told when it is asked for and when it is done. The profile form no longer changes the email. `ContactChanges`, audited. |
| Phone number change | Password **and** the code texted to the new number (15 min). Email notice. Audited. |
| ID check without payment | Already met: the ID check is a free upload reviewed by staff, open to any member whatever their payment state. Now covered by a test (a dormant member submits one). |
| 14-day liabilities report | A7 card: owed now + what releases on each of the next 14 platform days, running total, CSV (`Liabilities`). |
| Checkout attestation | "This book is for my own use…" required at join and on Books & auto-ship; stamped on the order (`attested_at`). Wording TO BE CONFIRMED by counsel. |
| Member self-cancellation | Security & privacy: within 3 business days of joining (Mon–Fri, platform zone), SMS code + confirmation → full refund of the join order, account closed, auto-ship stopped, signed out (`MembershipCancellation`). Holidays and longer state periods TO BE CONFIRMED. |
| Buyback report | A11 card: Books sold vs bought back per month for 12 months, rate, CSV, and members with more than one refund (`BuybackReport`). |
| QA-24 thresholds | `tests/load/qa24.js`: abort-on-fail error rate, 0.1% webhook failures, 99% checks, p95/p99 for pages, member pages and webhooks; runbook section 3 updated. |

Tests: `tests/Feature/Sprint24/GapListTest.php` (+2 todos: counsel wording and cancellation holidays).

### Sprint review
- Shipped as four PRs: 24c (#43), 24b (#44), 24a (#45), 24d. Each passed `composer check`, the npm checks and CI before merge, and deployed through deploy.yml.
- Suite at the end: 521 passed, 17 todo; Vitest 19 passed. Spanish: every new string translated (the 17 strings still missing are the admin CMS block labels from Sprint 23).
- Still with William / counsel: payout day and limit, first-site review setting, auto-ship and attestation wording, cancellation holidays. Shopify single sign-on (item 3) remains on hold.

### 24e · Paymenture payouts connected — done
Built from Paymenture's API documentation (paymenture-docs.web.app, received 22 Dec 2026).
- `PaymentureClient`: one client for Paymenture's services (`{host}/api-<service>`; sandbox `sandbox-api.tygapay.com`, live `api.tygabank.com`). Every call is signed as documented: `x-api-key` + `x-api-hash` = HMAC-SHA256(api-secret, path without `/api-<service>` + query + body as an unencoded, dot-notation query string), with a millisecond timestamp. Amounts are sent as strings built from integer cents.
- Members: when a member links their payout account (or at their first payout) the platform finds their Paymenture user by our id (`CNG-<member id>`), links an existing Paymenture account with the same email, or creates one with their W-9 name and address. The Paymenture id is kept on the payout account.
- Payouts: each approved payout is one `POST /payout` into the member's Paymenture e-wallet from CNG's Tenant Distribution Wallet, deduplicated by `cng-payout-<id>`, processed immediately (Finance already approved the batch with an SMS code); a payout left `pending` is confirmed. A 409 or a refused retry never returns money on a guess: it stays "sent" with a "Check in Paymenture" note. A first refusal returns the money to the wallet.
- Completion: Paymenture's webhook carries no signature, so it is only a prompt. `CheckPaymenturePayout` (queued) reads the payout back with our signed call, checks it is the same CNG payout, then settles it. The hourly `cng:payouts-sync` does the same for any webhook missed.
- Connections (A15): API address (limited to Paymenture's own domains), API key, API secret, wallet sign-in switch, portal address; step-by-step guide; Test connection calls `/verify` and shows CNG's tenant name.
- Wallet: "Open my Paymenture wallet" signs the member in through Paymenture SSO (`/client-token`) once Paymenture switches SSO on for CNG.
- Automatic payouts (24b) now work with Paymenture too; funding is still recorded by Finance, because the distribution wallet balance is not exposed by the API.
- Not used yet: Corpay automatic bank withdrawal (minimum $50 and a fee per transfer); members withdraw from their Paymenture wallet themselves.
- Tests: `tests/Feature/Sprint24/PaymentureTest.php` (13 + 1 todo: production webhook IP and processing mode confirmed with Paymenture).

