# Design system (Sprint 0 foundation)

- **Brand tokens** (`resources/css/app.css`):
  - teal primary `#0E6B5C` (hsl 170 77% 24%);
  - ink sidebar `#15171C`;
  - light grey canvas `#F4F5F7`;
  - semantic `success` and `warning` colours;
  - Inter type (placeholder until CNG brand assets arrive).
- **Components:** shadcn/ui on Radix primitives, for accessible keyboard and screen-reader behaviour.
- **Layouts:** one sidebar layout for both back offices; the menu switches by area (`resources/js/lib/navigation.ts`). Screen codes (D3, A10 …) match the user-journey documents.
- **Rules:**
  - Mobile first; touch targets of at least 44 px.
  - Text contrast at least 4.5:1.
  - Money always arrives as integer cents and is shown with `formatCents()`.
  - No emoji icons; use Lucide icons.
