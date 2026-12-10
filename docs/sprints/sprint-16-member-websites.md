# Sprint 16: Member websites with a website builder

Branch `sprint/16-member-websites`. New member screen **D17 · My website** and staff screen
**A19 · Member websites**. A member's published website replaces the company page on their link.

## 1. Start of sprint

### 1.1 Requirement
Each member gets a personal, modern and professional website on their existing link, which sells the
Books Package and the clothing and brings in sign-ups. Members with no technical skills must be able
to build and manage it themselves (Srini: "should have website builder"). It must stay within FTC
rules on earnings and health claims.

### 1.2 Market leaders and where they fall short
- **MLM replicated sites (Exigo, Trinity, ByDesign):** the company page with a name swapped in; no
  personal story, no builder, nothing that earns trust.
- **Creator link pages (Linktree, Beacons, Stan Store):** easy to build but allow any wording,
  which in MLM leads to income and lifestyle claims.
- **General builders (Wix, Squarespace):** professional, but far too many choices for a distributor,
  no compliance, no link to the comp plan, products or sponsor credit.
- **All of them:** lead capture missing or in a spreadsheet; no useful results.

### 1.3 Recommendations (approved: "continue to complete sprint 16 … website builder")
1. A personal page on the existing link: photo, story, Books Package (live price), clothing (credited
   link), how it works, approved FAQs, video, social links, ask-me form, join.
2. Built-in compliance: claim checker (income, lifestyle, health, guarantees; English and Spanish),
   a review queue for staff, and an Income Disclosure link the member cannot remove.
3. "Ask me a question" with consent; alert to the member; thank-you email to the visitor.
4. Results: visits, questions, joins.
5. Preview cards when the link is shared; QR (existing Share page).
6. Spanish and accessibility; fast on phones.
7. Staff can take a site offline with a reason; cancelled members fall back to the company page.

## 2. What was built

### 2.1 The builder (D17)
- **Start in two minutes:** pick one of three designs (Modern, Classic, Bold) and a language; the
  site is filled in with the member's first name and wording that passes the checker, so it can be
  published straight away.
- **Design:** three designs, six curated colours, two heading styles, English or Spanish. Choosing
  a design also applies its colour and heading style. Curated choices keep every site professional.
- **Sections:** edit, hide/show and reorder ten section types (the top section stays first);
  character counters; approved FAQ answers are chosen, never edited; Books price always current.
- **Photo:** upload JPG/PNG/WebP; turned upright, cropped square to 800 px, saved again as JPEG,
  which removes hidden data such as location. Private until reviewed.
- **Live preview** of exactly what visitors see, on a computer or a phone. It uses container
  queries, so the phone preview is a real phone layout. Autosave; full-screen preview.
- **Publish:** clean edits go live at once. Staff review comes first for the first site, a new
  photo, or flagged wording; the live version stays up meanwhile.
- **Questions inbox** (new / replied / done, with consents) and **Results** (visits, questions,
  joins, active team, visits per week).

### 2.2 Public site
- Shown on the member's link (`/jane`, `/3417`) when live; otherwise the company page as before.
  First-click sponsor credit is unchanged.
- Share previews: title, description, photo, canonical address (server-rendered).
- Footer always links the Income Disclosure Statement and says the member is an independent
  distributor. Video only from YouTube (privacy mode) or Vimeo; social links reduced to the
  network's own address; text is plain (no HTML).
- Ask-me form: rate-limited, hidden robot trap, email or phone required, consent tick boxes.

### 2.3 Staff (A19)
- Queue (oldest first) with reasons ("first website", "2 flagged phrases"), the proposed version
  rendered exactly, flagged phrases with where they are; approve, ask for changes, or take a live
  site offline. All with a reason, audited, and the member is alerted.
- Permission `sites.review` for the Compliance and Support roles.

### 2.4 Code
- `app/Domain/Sites`: `SiteLibrary`, `SiteContent` (cleaning), `ClaimChecker`, `MemberSite`,
  `SitePhoto`, `SiteEditor`, `SiteReviews`, `SiteLeads`. Notifications `SiteLeadReceived`,
  `SiteReviewed` (member alerts with preferences) and `SiteLeadAutoReply` (visitor email).
- Front end: `components/cng/site/site-renderer.tsx` (one renderer for public, preview, review),
  `pages/website.tsx`, `pages/member-site.tsx`, `pages/admin/sites.tsx`, `pages/admin/site-review.tsx`.
- New usernames can no longer take `website`, `site`, `share`, `storage` and similar paths.
- CI installs the PHP image extensions (gd, exif) used for photos.

### 2.5 Tests
`tests/Feature/Sprint16/MemberWebsiteTest.php`: 15 tests (each design and each reserved name counted) and 1 todo. They cover:
- starters for all three designs pass the checker;
- what the builder sends is cleaned;
- claims are flagged in English and Spanish;
- the review, publish and changes flow;
- staff taking a site offline, and permissions;
- the cancelled-member fallback;
- photo processing and privacy;
- questions, alerts and the auto-reply;
- results and reserved usernames.

## 3. To be confirmed (CNG)
- The FAQ answers (written as placeholders for CNG to approve).
- Whether member photos are allowed (built; staff review every new photo).
- Whether every story needs review or only the first site and flagged edits (built as the latter).
- Product images for the Books and clothing sections (icons until CNG supplies photos).

## 4. End-of-sprint review
- Changes during the sprint:
  - switching design now also applies that design's colour and heading style;
  - Bold no longer stacks two dark sections;
  - the phone header and photo were resized.
- The claim checker is a safety net, not a guarantee. Staff review remains the decision.
