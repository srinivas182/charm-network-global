# Sprint 18: Recognition and leader insights

Branch `sprint/18-recognition-insights`. New member screens **D19 · Celebrations** and
**D20 · Team health**, a dashboard card, and staff screen **A21 · Recognition**.

## 1. Start of sprint

### 1.1 Requirement
Recognise the things that build a healthy business. Give leaders a quick view of who in their
team needs help and what to do next.

### 1.2 Market leaders and where they fall short
- **Exigo, ByDesign, Trinity:** rank-advancement reports and leaderboards; recognition tools such
  as Verb and Hapi.
- **Recognition is about money:** top earners, rank-and-income walls, cars. This is the FTC's main
  concern about earnings representations in MLM.
- **Leaderboards push the wrong behaviour:** they reward recruiting volume rather than customers
  and retention.
- **Insights are raw reports to export:** leaders still have to work out who needs a call.
- **Weak privacy:** leaders can often see contact details and spending of people far down the team.

### 1.3 Recommendations (approved: "yes, complete sprint 18")
1. Badges for healthy activity only: Academy certificates, first Books order, 3, 6 and 12 cycles
   in a row, first retail customer, website published, helping 3 enrollees finish "First 7 days".
2. Celebrations feed for the member's team; an opt-in company wall; no money anywhere, enforced
   in code and tested.
3. Team health: active, need-help and dormant counts, a 6-month trend, new joins, Academy completion.
4. "Who to help today" with one-tap notes through the existing team notes.
5. Privacy: 5 levels, status only; names are kept because recognising people needs them.
6. Spanish and phone layouts.

## 2. What was built
- **`app/Domain/Recognition`:**
  - `Badges` (catalog and feed filters).
  - `Recognition` (awarding, member badges, team feed, company wall).
  - `TeamHealth` (counts, trend, Academy completion, suggestions built on `TeamActions`).
  - `RecognitionSettings` (company wall; off by default, TO BE CONFIRMED by CNG).
- **When badges are awarded** (job `EvaluateBadges`, unique per member):
  - after a paid Books order;
  - after a course is finished (also checks the sponsor for "Helping hand");
  - after a website goes live;
  - after a retail sale is logged;
  - when the member opens Celebrations;
  - in the nightly run (for cycle streaks).
- **Alerts:** a new badge sends an alert (type `recognition`). The first Books badge has no alert,
  because the order confirmation already covers it.
- **Celebrations page:**
  - My team: the last 60 days, up to 5 levels, filters, and a "Congratulate" button that sends an
    approved team note.
  - My badges: every badge, earned or still to earn.
  - Company wall: only when CNG turns it on, and only members who opt in. Shows first name and
    last initial only.
- **Team health page:**
  - Counts: active, need help now, dormant, joined in 30 days, and the share of personal
    enrollees who finished "First 7 days".
  - A 6-month chart: active at each month's end, and joins in the month.
  - Who to help today: declined auto-ship, cycle ending, dormant, and enrollees who haven't
    started "First 7 days". Each has a one-tap note.
- **Dashboard:** a "Celebrations in your team" card.
- **Staff A21:** badges earned (all time and last 30 days), the company-wall switch (audited), how
  many members opted in, and what is on the wall. Permission `recognition.manage` (Compliance role).
- **No money, enforced:** an architecture rule stops `App\Domain\Recognition` from using
  commissions, payouts or money code. Tests also check the feed, the wall and team health for
  amounts, contact details and ranks.

### 2.1 Tests
`tests/Feature/Sprint18/RecognitionTest.php`: 10 tests and 1 todo, plus the new architecture rule.
They cover:
- each badge type, awarded once;
- "Helping hand";
- the 5-level feed with no money;
- the wall is off by default and shows opted-in members only;
- congratulations only within the team;
- team health and suggestions with no private details;
- staff settings, which are audited;
- the nightly run;
- feed filters.

## 3. To be confirmed (CNG)
- Whether to have a company-wide wall (built, off by default).
- CP rank stays out of celebrations (recommended); a change would need a decision from CNG.
- Badge names and thresholds.

## 4. End-of-sprint review
- Changes during the sprint:
  - the team feed was dominated by "First Books Package", so it now has filters (learning, loyal
    customers, customers and websites, new members) and shows 20 at a time;
  - the first Books badge has no alert of its own.
- The 6-month trend uses each member's cycles, so it fills in as real months pass. The demo data
  only covers the last few days.
