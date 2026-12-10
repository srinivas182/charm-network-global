# Sprint 10: Distributor success (getting started, sharing, cycle plan, alerts)

**Goal:** make the platform easy for distributors: they always know what to do next, can share their link in two taps, see what this cycle needs, and hear about what matters to them.

## 1. Start of sprint
### 1.1 Requirement
After the client requirements were complete, nine distributor-ease items were approved ("yes, complete all 9"). Sprint 10 covers the first four:
1. a "what to do next" getting-started list;
2. sharing tools: QR code, WhatsApp, text, email and native share, with visit and join counts;
3. cycle coaching: days left, Books done or not, clothing qualification, next clothing rank, dormant warning;
4. alerts the member chooses: the in-app bell, email and text (phone notifications follow in Sprint 11).

### 1.2 Market leaders and where they fall short
| Leader | Where they fall short |
|---|---|
| Exigo, Direct Scale, Trivani | Feature-rich but dashboards of numbers; new members are not told what to do first. Alerts are email blasts with few member choices. |
| ByDesign, Jenkon | Share tools are a copy-link box; no QR or WhatsApp, and no view of whether sharing worked. |
| Generic MLM scripts | Share templates often carry income claims ("earn $5,000 a month"), which the FTC treats as earnings claims. |

### 1.3 Recommendations (approved)
1. A short checklist on the dashboard that disappears when done.
2. A Share page with QR, ready messages (no income claims; editable in `config/cng-share.php`) and simple visit/join counts that keep no visitor data.
3. A cycle plan card computed from the comp plan already on the dashboard.
4. One alert type list; every alert lands under the bell, and the member chooses email/text per alert. Charges and failed payments are always emailed. Texts only with the account-texts agreement; STOP stops all texts.

## 2. What was built
| Area | Delivered |
|---|---|
| Getting started | `OnboardingChecklist`: verify mobile, first Books, auto-ship, share your link, tax form, ID check (when the plan requires it), payout account. Shows the next step highlighted and "waiting for review" states. |
| Sharing | `/share` (new screen D15, added to the user journey): join link or clothing shop link, QR code (download as PNG), WhatsApp, text, email and native share, three ready messages, 30-day visits and joins, active first-level count, an 8-week table. Link visits are counted in `link_visits` (member, day, count only) when a new visitor opens a personal link. "Share your link" added to the member menu and dashboard. |
| Cycle plan | Dashboard card: days left with progress, Books status (or the auto-ship date that covers it), clothing toward the $100 qualifier, and progress to the next CP rank. Hidden while dormant (the restart banner shows instead). |
| Alerts | `AlertNotification` base; `AlertType` list with defaults; `AlertPreferences` per member. New: commission earned (one per earner per order), team member joined (to the sponsor), payout paid / came back, cycle ending without Books (3 days before, daily job), team note (used in Sprint 11). Existing auto-ship reminder, payment declined, book shipped and restart reminder are now alerts too. |
| Bell | Header bell with unread count; `/notifications` lists the last 50 and marks them read. |
| D13 | "Alerts" card: account texts on/off (consent recorded with wording, audited) and an email/text choice per alert. |
| Texts | `SmsChannel` through a Twilio Messaging Service. New optional A15 field "Messaging service SID (alerts)" with a guide step (A2P 10DLC). Without it, texts are skipped and the bell and email still go out. |

### 2.1 Tests (12 new, plus checks added to the join and PayQuicker tests)
Earnings alerts per order; channel choices and required email; texts only with consent, STOP stops them; D13 on/off with consent and audit; Twilio request shape and skip when not set up; cycle-ending warning sent once and not when auto-ship covers it; bell count and read-on-open; every member notice is an alert; checklist states; link visit counting with no visitor data; share page and messages without income words; staff cannot open member pages. Sponsor notified on join; member notified on payout paid and failed.

## 3. To be confirmed (CNG)
- Wording of the three share messages and of the account-texts agreement.
- Twilio Messaging Service and A2P 10DLC registration (needed for US texts).

## 4. End-of-sprint review
All four items delivered and checked against the requirement; see the PR for screenshots. Phone notifications (web push) and the installable app come in Sprint 11 with the team action list.
