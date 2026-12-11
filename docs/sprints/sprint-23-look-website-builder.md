# Sprint 23 — Professional look, website builder and blog

## Requirement (Srini, 11 Dec 2026)
1. A more professional public website with default content (it was a few boxed sections).
2. Sign-up: show sponsor details. (23c)
3. Default Privacy, Terms and policy pages.
4. Modern sign-in, sign-up, password and two-step screens.
5. Everything mobile friendly. (23c)
6. A professional Super Admin: menu scroll, no gap at the top.
7. Make it clear whether you are in the back office or Super Admin.
8. Super Admin can build pages with drag and drop, and run a blog. (23d)
9. Every action shows whether it worked. 10. An admin business assistant. (23e)

## Market leaders
- Public sites: doTERRA, Young Living, Monat, Arbonne. Sign-in: Stripe, Shopify, Linear. Builders: Webflow, Wix, Shopify Online Store 2.0.

## Their weaknesses
- Heavy, slow pages; generic stock content; legal links buried; earnings hype that breaks FTC guidance.
- Builders allow anything, including scripts and income claims; no draft/publish separation in many MLM CMSs.

## Our recommendations (approved)
- 23a: split brand sign-in screens; full-height back office with a sticky top bar, a Back office ↔ Super Admin switch and a role badge; slim scrollbars; toasts for every action.
- 23d: A26 Website & blog: pages built from 13 block types with drag and drop and a live preview, draft → publish, English/Spanish versions, SEO fields, menus; blog with categories, RSS and sitemap; picture library (re-encoded, metadata stripped); income-claim warnings; everything sanitised server-side and audited; `website.manage` permission. Default content with no income claims; legal templates marked for counsel review.

## TO BE CONFIRMED
- Legal page wording, by CNG's counsel (each legal page shows "Counsel review" until marked reviewed in A26). Test marked `todo`.
- Governing-law state in the Terms; refund windows beyond the 3-business-day cancellation.

## End-of-sprint review
| # | Requirement | Result |
|---|---|---|
| 1 | Professional website with default content | ✓ Home, About, The Books, Opportunity, Contact; editable in A26 (#33) |
| 2 | Sponsor details on sign-up | ✓ Sponsor card; "Who referred you?" lookup (first name + initial, rate-limited) (#34) |
| 3 | Privacy, Terms, policies | ✓ 7 legal templates, marked for counsel review (TO BE CONFIRMED) (#33) |
| 4 | Modern sign-in screens | ✓ Split brand layout for every sign-in screen (#32) |
| 5 | Mobile friendly | ✓ Phone tab bar; all 59 pages fit 390 px (Playwright sweep) (#34) |
| 6 | Professional Super Admin | ✓ Full-height frame, sticky top bar, slim scrollbars, grouped menu (#32, #33) |
| 7 | Which view am I in | ✓ Back office ↔ Super Admin switch and role badge (#32) |
| 8 | Drag-and-drop pages and blog | ✓ A26 builder, blog, RSS, sitemap, picture library (#33) |
| 9 | Success/failure feedback | ✓ Toast after every action (#32) |
| 10 | Admin business assistant | ✓ A27 "Ask": live figures by role, how-to answers, audited, read-only |

Found and fixed along the way: newer Chrome returns a promise from scrollIntoView, which crashed an effect; inline type overrides replaced with real types.
