# Sprint 7: Member import for go-live

**Goal:** a modern, easy-to-use, interactive platform that helps CNG grow and members work more productively. Sprint 7 lets CNG bring existing distributors across on go-live day without breaking anyone's line of sponsorship.

## 1. Start of sprint
### 1.1 Requirement
The cut-over runbook (section 6) asks whether CNG has members in another system. If it does, they must arrive with their sponsors, and nothing may be half-imported. This was the third recommendation after Sprint 5.

### 1.2 Market leaders and where they fall short
| Leader | What they do | Where they fall short |
|---|---|---|
| Exigo / ByDesign data migration services | Staff-run imports | Run once by the vendor. Errors are found after go-live, when sponsors are missing or someone ends up in their own upline. |
| Licensed scripts | Raw SQL inserts | The genealogy is not checked; tree queries break. |

### 1.3 Recommendations (approved: "continue with your recommendations")
1. Check the whole file first and report every problem with its line number.
2. Import all or nothing, sponsors first.
3. Keep the old number for lookups; start everyone as a new join until William confirms otherwise.

## 2. What was built
| Area | Delivered |
|---|---|
| Command | `php artisan cng:import-members file.csv` checks only. `--commit` imports if the file is clean. `--invite` emails each member a link to set their password. `--map=` sets where the file of old to new member numbers is written. |
| File | Columns: `legacy_id, sponsor_legacy_id, name, email, mobile, username, joined_on, status`. A blank sponsor means root 3333. A template is in `docs/runbooks/member-import-template.csv`. |
| Checks | <ul><li>Required fields; duplicate legacy ids, emails, mobiles and usernames (within the file and against the platform).</li><li>Mobile numbers need a country code.</li><li>Usernames follow the platform's rules, and reserved names are refused.</li><li>Dates must be past and written YYYY-MM-DD; statuses must be known.</li><li>Every sponsor must exist, and sponsor loops are found.</li></ul> |
| Import | <ul><li>One database transaction, ordered so sponsors are placed before the people they sponsored.</li><li>Each member goes through the normal registration, so the genealogy table is complete.</li><li>Members keep their join date; the old number is kept in `legacy_ref` and the old status in `legacy_status`.</li><li>Members cancelled in the old system are placed, then closed, so their downline keeps its line.</li><li>A second file can sponsor under members already imported.</li><li>Audited with the file's SHA-256.</li></ul> |
| A2 | Search by the old number. |

Imported members start **pending**: they become active with their first Books purchase, like a new join. Passwords are never imported; members set their own from the invite email, and verify their mobile at first sign-in.

### 2.1 Tests (4 new)
- A clean file is checked without writing anything, then imported sponsors-first. Verified: tree, statuses, join dates, usernames, map file, audit, invites (none for cancelled members).
- Every kind of problem is reported with its line, and nothing is written.
- Missing columns are refused; a second file links to members already imported.
- A2 finds a member by their old number.

## 3. End-of-sprint review
### 3.1 To be confirmed (William)
- Whether existing distributors exist at all. If not, this stays unused.
- How old statuses carry over: are "active" members active on day one, with which cycle start and auto-ship? Today everyone starts pending.
- Whether the old personal sponsor links must keep working. Old numbers can clash with the platform's numbers, so usernames are the safe way to keep them.
