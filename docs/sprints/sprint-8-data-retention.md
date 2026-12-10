# Sprint 8: Data retention

**Goal:** a modern, easy-to-use, interactive platform that helps CNG grow and members work more productively. Sprint 8 makes sure personal data is not kept longer than it should be, without ever touching the records the law requires.

## 1. Start of sprint
### 1.1 Requirement
Sprint 5 kept legal records after deletion and left a scheduled retention job "to be confirmed". Privacy law expects data to be kept only as long as needed. This was the fourth recommendation after Sprint 5.

### 1.2 Market leaders and where they fall short
| Leader | Where they fall short |
|---|---|
| Typical MLM platforms | Keep everything forever. Abandoned sign-ups, with names, emails and password hashes, and old ID images pile up and widen the damage of any breach. |

### 1.3 Recommendations (approved: "continue with your recommendations")
1. Switch on housekeeping periods that carry no legal risk.
2. Make each legal record period a setting that stays off until CNG's counsel confirms it.
3. Show the policy to compliance staff.

## 2. What was built
| Area | Delivered |
|---|---|
| Policy | `config/cng-retention.php`, with environment overrides. **On:** sessions 90 days; remembered devices 400 days; unfinished sign-ups 30 days after expiry; failed background jobs 30 days; expired data downloads deleted once their link expires. **Off until confirmed:** ID images after review, full tax numbers on replaced forms, closed-ticket wording, retail customer names. |
| Clean-up | `php artisan cng:retention` (`--dry-run` only counts) runs nightly at 03:15 New York time. It cleans in batches. ID images are deleted but the review result is kept; replaced tax forms keep their last four digits. Each run that removes something is audited. |
| Never touched | Orders, the commission ledger, payouts, current tax forms, consent proofs and the audit log. |
| A13 | A "How long personal data is kept" card with every period and the last run. |

### 2.1 Tests (3 new + 1 todo)
- Housekeeping data past its period is removed and a dry run counts only. The ledger is untouched and the run is audited.
- Legal records stay until their period is set. Once set, only the personal parts go: images and full tax numbers, never the review or form record.
- The A13 card shows the periods; the job is scheduled nightly.
- **Todo:** legal periods to be confirmed.

## 3. To be confirmed (CNG's counsel)
- The keeping period for ID images after review.
- The period for full tax numbers on replaced forms. The IRS generally expects records to be kept for at least 4 years.
- The periods for closed-ticket wording and for retail customer names.
