# Sprint 11: Installable app, phone notifications and team follow-ups

**Goal:** members carry the back office on their phone, hear about what matters straight away, and keep their team active, which is what keeps volume from dropping.

## 1. Start of sprint
### 1.1 Requirement
Items 5 and 6 of the nine distributor-ease items (approved again: "complete these as well"):
- an installable mobile app (PWA): home-screen icon, full screen, phone notifications, no app-store costs;
- a team action list: downline members whose auto-ship failed or who are about to go dormant, each with a one-tap message.

### 1.2 Market leaders and where they fall short
| Leader | Where they fall short |
|---|---|
| Exigo, Direct Scale (native apps) | Separate iOS/Android apps cost licence fees and app-store reviews, and lag the web back office. |
| ByDesign, Trivani | "Mobile friendly" web only: no home-screen app, no push. |
| Most MLM back offices | Team reports list everyone; members must work out who needs help. Messaging is done off-platform with downline phone numbers shared, a privacy and spam risk. |

### 1.3 Recommendations (approved)
1. A PWA: manifest, icons, a service worker that never caches member data (only built assets and an offline page), install prompt (iPhone steps shown).
2. Web Push through the alerts from Sprint 10, turned on per device on D13, with VAPID keys owned by CNG.
3. A follow-up list (new screen D16) across five levels, with one-tap notes delivered as alerts. No phone numbers or emails shown; daily limits; no money or income wording.

## 2. What was built
| Area | Delivered |
|---|---|
| App | `public/manifest.webmanifest` (standalone, shortcuts to Share, Follow-ups, Wallet), icons (incl. maskable and Apple touch), `public/sw.js`, `public/offline.html`, meta tags. "Add CNG to your home screen" card on the dashboard (browser prompt, or Share → Add to Home Screen on iPhone; dismissable). |
| Phone notifications | `laravel-notification-channels/webpush`; `push_subscriptions` table; `POST/DELETE /push/subscriptions` accepting only real push services (Google, Mozilla, Apple, Microsoft). D13 "Phone notifications on this device" switch plus a "Phone notification" column per alert. Every alert has `toWebPush` and opens its page when tapped. Go-live check "Phone notification keys". |
| Team follow-ups (D16) | `TeamActions`: auto-ship payment declined, about to go dormant (no Books, cycle resets within 5 days, no auto-ship), dormant but can restart, new in the last 7 days, and a count of unfinished sign-ups (no details). Dashboard card "N people in your team need a nudge". |
| One-tap notes | `TeamNotes`: four templates in `config/cng-team-notes.php`, an optional own line (280 characters), one note per person per 24 h, 30 a day, refused outside the 5-level team or when it mentions money or income. Stored in `team_notes`; arrives as the "Notes from your sponsor" alert. |

### 2.1 Tests (8 new + 1 Vitest)
App files and offline page; device saved and alerts sent by push, removed on turn-off; only real push services and only when keys are set; per-alert mute; follow-up groups without contact details; notes delivered with limits; notes outside the team and money wording refused; daily cap; VAPID key decoding.

## 3. To be confirmed (CNG)
- Note template wording and daily limits.
- VAPID keys are generated once per environment at set-up (`php artisan webpush:vapid`) and must never change.

## 4. End-of-sprint review
Both items delivered. Phone notifications need https (production) and the member's permission; iPhone needs iOS 16.4+ and the app added to the Home Screen. In the screenshots the test browser cannot grant notification permission, so the D13 switch shows its "blocked" help text.
