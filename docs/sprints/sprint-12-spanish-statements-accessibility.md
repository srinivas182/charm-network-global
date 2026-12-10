# Sprint 12: Spanish, monthly statements and accessibility

**Goal:** members can use the platform in Spanish, keep a monthly record of their commissions, and use every screen with a keyboard, a screen reader or a phone.

## 1. Start of sprint
### 1.1 Requirement
Items 7–9 of the nine distributor-ease items (approved: "complete these as well"):
- Spanish, common in US direct selling;
- a downloadable monthly commission statement (PDF) for records and tax preparation;
- an accessibility pass (WCAG 2.1 AA) across member screens: larger tap targets, contrast and screen-reader labels.

### 1.2 Market leaders and where they fall short
| Leader | Where they fall short |
|---|---|
| Exigo, Direct Scale | Translation through separate "language packs" per screen, often half-translated; emails stay English. |
| Most MLM back offices | Commission statements are a CSV export or a printout of the screen; no balances, no year-to-date. |
| Most MLM back offices | Not tested with screen readers; low-contrast grey text and tiny tap targets on phones. |

### 1.3 Recommendations (approved)
1. One English-keyed dictionary (`lang/es.json`) shared by the server (emails, alerts, PDF, validation) and the screens, so nothing drifts. The language follows the member's account choice, or a cookie for guests; members joining in Spanish keep Spanish.
2. A PDF statement built from the append-only ledger, with opening/closing balances, released vs held, a summary by type, every line and year-to-date totals.
3. An automated axe-core WCAG 2.1 AA scan of every member screen (desktop and phone) plus fixes, with a skip link, visible focus, reduced motion and 44 px touch targets.

## 2. What was built
| Area | Delivered |
|---|---|
| Spanish | `users.locale`; `SetLocale` middleware; `POST /locale`; "English / Español" switch in the header, sign-in, join flow and Profile settings; `lang/es.json` (about 900 strings) plus `lang/es/{auth,passwords,validation,pagination}.php`. Screens use `__()` from `resources/js/lib/i18n.ts`; the dictionary is set before each page renders. Alerts, emails, phone notifications and the PDF follow the member's language (`HasLocalePreference`). Dates follow the language. |
| Statement | `CommissionStatement` + `StatementController` (`GET /commissions/statement/{YYYY-MM}`), letter-size PDF via dompdf (remote loading and PHP off). Month picker and Download on Commission history. |
| Accessibility | `tests/a11y/axe_scan.py` (20 screens incl. sign-in and join; exits 1 on serious/critical issues). Fixed: grey text contrast (muted colour darkened), destructive red, badge greens, unnamed progress bars, unlabeled KYC fields and selects, retail-log month, tree toggle names. Added skip link, `:focus-visible` outline, reduced motion, 44 px minimum targets on touch screens, page `lang` attribute. Result: 0 violations on desktop and phone, English and Spanish. |

### 2.1 Tests (9 new)
Every string on member and join screens has Spanish; language switch for guests and members (invalid language refused); alerts in the member's language; Spanish validation errors; statement figures, PDF download and months list; own statement only and bad months; Spanish PDF; page language, skip link and accessibility CSS present.

## 3. To be confirmed (CNG)
- **Spanish review:** translations were written by MCS and should be reviewed by a native speaker from William's field, especially the share messages, team-note templates and texts-consent wording.
- **Legal documents** (distributor agreement, income disclosure, policies, privacy) stay in English until CNG supplies certified Spanish versions; the agreement checkboxes are translated.
- Ledger rule descriptions (e.g. "Books · Level 1 · $133.33") and staff screens stay in English: they are the audit record.

## 4. End-of-sprint review
All three items delivered and verified (tests, axe scans, screenshots, sample PDF).
