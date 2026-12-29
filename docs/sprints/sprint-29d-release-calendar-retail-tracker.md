# Sprint 29d · 14-day release calendar and monthly retail bonus tracker

Source: William's front-end review (27 Dec 2026): "There should be a calculator tracking 14 days as some members will
receive payments every day" and "Members will receive a once per month payment based on all transactions performed
regarding clothing relative to their own direct link/replicated web page. There should be tracking for that."

## Market leaders

- **Exigo / ByDesign** back offices: "pending commissions" lists by pay date. **Stripe / PayPal** dashboards: an upcoming
  payouts calendar with the balance expected on each date.

## Their weaknesses

- Lists of dates without amounts per day, or totals without the purchases behind them; no "how much can I withdraw by
  Friday" answer.

## Our recommendations (approved 29 Dec)

1. **D8 · Next 14 days of releases**: a day-by-day calendar (platform time zone). Each day shows what releases and, when
   selected, the purchases behind it and the running "withdrawable by the end of this day" (today's balance plus
   releases up to that day). With the 13-day hold, the 14 days cover everything on hold. Replaces the short list.
2. **D7 · Retail bonus tracker**: customer sales through the member's link or website and the month-end bonus, for the
   last 12 months (orders, sales, bonus, paid date or "added to your wallet"), plus this month's orders with the bonus
   each one earns. Read-only: amounts come from the append-only ledger.

## Status

- [x] `ReleaseCalendar`, `RetailBonusTracker`, D8 and D7 cards, Spanish
- [x] Tests (`tests/Feature/Sprint29/ReleaseCalendarRetailTrackerTest.php`, 2 tests)

## End-of-sprint review

- Figures are read straight from the ledger, so the calendar and tracker always agree with the wallet and statements.
