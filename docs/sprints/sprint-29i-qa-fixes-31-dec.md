# Sprint 29i — QA fixes from 31 December testing

## Requirement

The MCS test team (Prasad, Muskan) ran the Shopify shipping test plan and a general pass on 31 Dec 2026. Platform issues found:

1. **Member 20% code and store account stay "being set up"** (Shop clothing). The store only granted `write_customers` and the discount scopes on 31 Dec, and the retry ran once per business day.
2. **Genealogy (D5) search has no clear button.**
3. **"Needs help" is unclear.** It lists dormant members, but testers expected it to show members who asked CNG support for help. The heading was also untranslated ("dormant"/"members").
4. **Member website preview unreadable in dark mode.** The back office's dark-mode safety net recoloured the preview's white panels and text (`.dark .cng-backoffice .bg-white` and similar), so headings went white on the light design.

Not code issues (answered in the QA reply):
- `?ref=` disappears after the store password page: Shopify's password page redirects to the home page. It is test-only and goes away when the password is removed. Testers should reopen the distributor link after entering the password.
- Lorem-ipsum event titles are test data that someone typed in. Member-written content is not translated.
- Cancel and refund happen in Shopify admin. The platform reacts to Shopify's cancel and refund updates.

## Market leaders

- **Exigo and ByDesign genealogy:** a search box with a clear control. Separate "inactive" and "at risk" filters.
- **Wix and Squarespace editors:** the site preview always renders in the site's own theme, whatever the editor's theme is.
- **Shopify customer sync apps:** retry failed syncs within minutes or hours, not days.

## Their weaknesses

- "At risk" filters rarely say what they mean.
- Daily-only retries leave new members waiting a day for their code.

## Our recommendations (approved by Srini: fix and auto-deploy when green)

1. Add an hourly `cng:shopify-members-sync`. Register webhooks also queues it at once.
2. Add a clear (×) button in the D5 search.
3. Keep "Needs help" as dormant members, but say so: the heading reads "Level n · n dormant members", and a line explains that support questions go to the CNG support team, not the upline (privacy). Translate the heading.
4. Member website previews opt out of the back-office dark-mode safety nets via `.cng-site`. The site always shows its own light design.

## End-of-sprint review

- New: `app/Console/Commands/SyncShopifyMembers.php`, hourly in `routes/console.php`. `IntegrationsController::registerWebhooks` queues members after success.
- `resources/js/pages/team.tsx`: clear button, translated headings, Needs help note. `lang/es.json`: 5 strings.
- `resources/css/app.css`: 140 dark-mode override selectors now skip `.cng-site`. `site-renderer.tsx` root has the `cng-site` class.
- Checked in a local browser: website preview headings are charcoal (#231F20) in dark mode, and the clear button and Needs help note render.
- Tests: `tests/Feature/Sprint29/MemberStoreSyncTest.php` (3).
