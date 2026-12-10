# Sprint 5: 1099-NEC, privacy and consent, support and marketing, security, load test and go-live (Week 5)

**Goal:** a modern, easy-to-use, interactive platform that helps CNG grow and members work more productively. Sprint 5 makes the platform safe to open to the field. CNG can meet its tax and privacy duties, members can get help and control their messages, and the team has a tested path to go live.

---

## 1. Start of sprint

### 1.1 What the requirement says
Spec sections 6–9; screens D13, D14, A12, A13 and A16 (the last five placeholders); QA-24.

- **Year-end tax:** the 1099-NEC for commissions paid, from approved W-9s and the ledger. Sales tax reporting from Avalara.
- **Privacy:** CCPA and UK GDPR requests for a copy of data and for deletion, with deadlines.
- **Messaging consent:** TCPA consent for texts, separate from sign-in codes, and opt-out honoured.
- **Support and marketing:** Zendesk tickets from D14; Mailchimp for members who opt in.
- **Security:** visible sessions, sign out other devices, the audit log on A16, and hardening.
- **QA-24:** load test. **Cut-over:** the go-live plan.

### 1.2 What the market leaders do, and where they fall short
This is our assessment from how these products are generally reviewed and demonstrated; it isn't from hands-on testing.

| Leader | What they do | Where they fall short |
|---|---|---|
| Exigo / ByDesign | 1099 exports; ticketing add-ons | The 1099 is a raw ledger dump, with no warning about missing W-9s. Privacy requests are handled by email outside the system. |
| Hyperwallet / payout portals | Tax forms inside the payout portal | The MLM platform cannot tell who is reportable or why. |
| Licensed MLM scripts | "Delete user" | A hard delete breaks the genealogy and ledger; no consent records; one shared admin session that never times out. |

### 1.3 Approved recommendations (10 Dec 2026)
1. **1099-NEC on A12:**
   - 2026 threshold **$2,000** (OBBBA; inflation-indexed from 2027), kept as a setting;
   - "paid" means payouts sent, less any returned, plus commissions used for the annual fee (CPA to confirm);
   - missing W-9s are flagged;
   - the full-TIN export needs a separate capability and an SMS code, and is audited.
2. **Privacy requests:**
   - verified by SMS code;
   - a copy is produced at once;
   - a deletion is reviewed and anonymises while keeping legal records;
   - deadlines: 45 days (CCPA) or one month (UK GDPR), with one extension.
3. **Consent:**
   - separate text and email marketing opt-ins, stored with their exact wording;
   - STOP-type replies honoured at once (the rule allows 10 business days);
   - sign-in codes unaffected.
4. **Zendesk and Mailchimp** as connection cards with guides. Mailchimp gets only opted-in members, and Mailchimp unsubscribes flow back.
5. **Security:**
   - session list and sign-out of other devices;
   - security activity;
   - staff idle timeout;
   - searchable and exportable audit log.
6. **QA-24 and go-live:**
   - k6 load test;
   - scale timings at 100,000 members;
   - a readiness check (A15 and `cng:go-live-check`);
   - the cut-over runbook with rollback.

---

## 2. What was built

| Area | Delivered |
|---|---|
| A12 Tax | <ul><li>Sales tax by state from paid Books orders, with tax records needing a retry flagged.</li><li>Tax-form counts.</li><li>The 1099-NEC list for the year in the platform time zone: payouts, fees paid from commissions, form status and the last 4 digits of the tax number. Flags "over the threshold without an approved W-9"; W-8BEN members are not reported.</li><li>The threshold can be recorded for later years, with a reason.</li><li>**Export for filing:** a CSV with full tax numbers for approved W-9s over the threshold. Needs the new `tax.export` capability (Owner and Finance) and an SMS code, and is audited.</li></ul> |
| A13 Privacy | <ul><li>Open requests are sorted by due date, with days left or days late.</li><li>Deletion shows its warnings: a hard stop while a payout is in flight; warnings for a balance still owed or a downline.</li><li>It lists what the law makes CNG keep.</li><li>Staff can delete, deny with a reason, extend once, or log a request received by email.</li></ul> |
| Deletion | Anonymises the person and keeps legal records under the anonymous member number (ADR 0011). The tree position stays. "Delete account" in Settings now opens a deletion request instead of erasing records. |
| Copy of data | A JSON file of everything held, without passwords, tax numbers, card or bank numbers, or ID images. Stored encrypted, downloadable by the member for 7 days, and each download is audited. |
| Consent | Append-only records with wording, source, IP and device. Optional text and email boxes at join (unticked). D13 on/off controls. The Twilio inbound webhook (signature-checked) honours stop, quit, end, revoke, opt out, cancel and unsubscribe at once. |
| Mailchimp | Opted-in members are added with name and tags; opted-out members are unsubscribed; deleted members are removed permanently. The unsubscribe webhook uses a private code made from the saved secret. Members who never opted in are never sent. |
| D14 Support | Quick answers (editable in `config/cng-support.php`). Tickets linked to the member's own order. Sent to Zendesk on the queue with requester, member number, order and tags. Statuses copied back hourly. Without Zendesk, tickets are kept and sent once it is set up. |
| D13 Security & privacy | <ul><li>Where you're signed in (device, address, last active), with sign-out of one or all others; works with Redis sessions.</li><li>Recent security activity.</li><li>Marketing choices.</li><li>Your data requests and downloads.</li></ul> Staff reach the same page from Settings. |
| Hardening | <ul><li>Staff are signed out of the Super Admin after 30 idle minutes (configurable) and the sign-out is audited.</li><li>Webhook values are never trimmed, so signatures hold.</li><li>A CSRF meta tag was added for plain form posts.</li><li>The account-deletion hole is closed.</li><li>A database backup runs before every migration in `deploy/deploy.sh`.</li></ul> |
| A16 Audit log | Search by text, area, user and date range; details on click; CSV export (itself audited). Read-only by design. |
| Go-live | <ul><li>The readiness card on A15 and `php artisan cng:go-live-check`: server settings, queue and scheduler heartbeats, Owner sign-in, plan in force, each provider live, payouts ready.</li><li>Runbooks: `docs/runbooks/cut-over.md` and `docs/runbooks/load-test.md`.</li></ul> |
| QA-24 | <ul><li>The k6 script `tests/load/qa24.js`: visitors, signed-in members and signed Shopify webhooks, with pass thresholds.</li><li>`cng:load-sessions` creates signed-in sessions (refuses in production).</li><li>A new scale test.</li><li>The payout draft was rewritten to work in bulk: 20,000 payees in 3.9 s, down from minutes.</li></ul> |

All 16 Super Admin screens (A1–A16) and member screens D3–D14 are now built. The placeholder screen has been removed.

### 2.1 Measured (100,000 members, SQLite, one CPU)

| Operation | Time |
|---|---|
| Worst Books commission posting | 11 ms |
| Payout draft for 20,000 payees | 3.9 s |
| 1099-NEC list for 20,000 payees | 0.6 s |
| One member's data export | 2 ms |
| Filtered audit-log page over 200,000 entries | 10 ms |

The k6 run itself needs staging and has not been run here. Running the k6 tool in this build environment was not permitted.

### 2.2 Tests (266 passing, 1 todo)
- **1099-NEC:**
  - the $2,000 threshold;
  - payouts, returns and fees;
  - the year edge in New York time;
  - W-8BEN not reported;
  - missing-W-9 flag;
  - export permissions, SMS code, full TIN and audit;
  - threshold change.
- **Privacy:**
  - copy after SMS, no secrets, owner-only download, expiry;
  - CCPA and UK deadlines, one extension;
  - deletion anonymises but keeps the ledger, the order's state and the tree position;
  - ID images deleted;
  - consent revoked;
  - in-flight payout blocks;
  - deny;
  - "Delete account" and staff-logged requests.
- **Consent and Mailchimp:**
  - wording recorded;
  - phone needed for texts;
  - append-only;
  - Twilio STOP with signature;
  - join boxes;
  - opted-in only;
  - unsubscribe webhook;
  - webhook address shown.
- **Support:** own-order check, kept until Zendesk exists, Zendesk payload and auth, status sync.
- **Security:**
  - session list and sign-out, enforced on the other browser;
  - idle timeout;
  - audit log filters, export and permissions;
  - readiness check and command;
  - heartbeats and schedule;
  - load-test sessions.

---

## 3. End-of-sprint review

### 3.1 Leaders vs. CNG after Sprint 5

| Topic | Leaders | CNG |
|---|---|---|
| 1099 | Raw export | Reportable list with reasons, current threshold, missing-W-9 flags; full-TIN export gated by SMS and audited |
| Privacy | Email inbox | Tracked requests with legal deadlines; copy at once; deletion that keeps the books balanced |
| Consent | A checkbox | Exact wording, source and time for each choice; STOP honoured at once; Mailchimp kept in step |
| Support | Separate helpdesk | Tickets from inside the back office, linked to orders, status shown to the member |
| Sessions | One long session | Device list, remote sign-out, staff idle timeout, full audit log |
| Launch | Big bang | Readiness check, provider-by-provider go-live, pilot, rollback plan |

### 3.2 Our inputs
- **The tax list explains itself.** Finance sees why each person is or isn't reportable before filing.
- **Deletion never breaks anyone else.** Uplines, commissions and tax history stay correct.
- **Launch readiness is checked, not remembered.** The same list runs on screen and in the release script.

### 3.3 To be confirmed
| Item | Default today | Owner |
|---|---|---|
| What counts as "paid" for the 1099-NEC (fees paid from commissions included) | Included | CNG's CPA |
| Retention period for kept records after deletion | Kept; deletion job not scheduled | CNG's counsel |
| Existing distributors to import at go-live | None (fresh start) | William |
| Paymenture / PayQuicker API documents and keys | Adapters refuse to send | Srini |
| Earlier open items (sprints 2–4) | As documented | William |

### 3.4 Recommendations after go-live
1. Run QA-24 on staging and attach the k6 summary.
2. Finish the payout provider adapter as soon as the API documents arrive. It is the only provider call that is still a placeholder.
3. Member import if CNG has existing distributors.
4. A scheduled retention job for records past their legal period.
5. A penetration test by a third party before the first payout batch.
