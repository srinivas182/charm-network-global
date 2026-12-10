# Design system: Charm Network Global brand

The brand comes from CNG's own logos (charmnetworkglobal.com): the "Charm Network Global"
wordmark with the crimson Billy Isaac "B", and the round tiger-eye seal.

## Colours
| Token | Value | Used for |
|---|---|---|
| Crimson (`--primary`, `--brand-crimson`) | `#990000` | Buttons, links, focus outline, progress bars, charts, active menu item, member-site default |
| Charcoal (`--sidebar-background`, `--brand-charcoal`) | `#231F20` | Sidebar, dark page bands, phone status bar (`theme-color`) |
| Black and white | `#000` / `#fff` | Wordmark, cards |
| Silver (`--brand-silver`) | `#C8C8C8` | Quiet accents |
| Success green, warning amber, destructive red | unchanged | Status only (paid, active, done; warnings; delete) |

Dark mode lifts crimson to `hsl(0 70% 52%)` so it stays readable.
Crimson on white has a contrast of 8.9 : 1 (WCAG AAA).

## Logos (`public/brand`)
- `wordmark-dark.png`: black wordmark for light backgrounds (login, certificates, emails, PDFs).
- `wordmark-light.png`: white wordmark for dark backgrounds (home page, join flow, sign-in side panel).
- `seal-96/192/512.png`: the seal, used in the sidebar, app header, member-site header and PDFs.
- `og-default.jpg`: share preview when a page has no photo of its own.
- App icons, favicon and the notification badge (`public/icons`, `public/favicon.ico`) use the seal.

In code: `AppLogoIcon` (seal) and `BrandWordmark` (`tone="dark" | "light"`) in
`resources/js/components/app-logo-icon.tsx`.

## Where the brand is applied
- Back office, Super Admin, sign-in, join flow, home page, certificate check page.
- Member websites: new sites default to Crimson (Modern, Bold) or Noir (Classic). Existing sites keep
  the colour their owner chose. Every site header shows the seal.
- Emails: wordmark header, crimson buttons and links (`resources/views/vendor/mail`).
- PDFs: commission statement, income disclosure (seal), Academy certificate (wordmark).
- Installed app (PWA): icons, splash and status bar colour.

## Rules
- Use the tokens (`bg-primary`, `text-primary`, `bg-sidebar`), never new hex values in pages.
- Green is only for success states, never for brand.
- Do not recolour or redraw the logos; use the files above.
