# Sprint 29e · Monthly membership fee

Source: William's front-end review (27 Dec 2026), /annual-fee: "This page should track both annual fee and monthly fee.
Some members will not select the annual single payment." Decision (28 Dec): ask William for the amount; mark TO BE CONFIRMED.

## Market leaders

- **MLM platforms** (Exigo, ByDesign) offer annual or monthly "back office" subscriptions, billed from commissions or card.
- **SaaS billing** (Stripe Billing, Chargebee): monthly vs annual plans on one billing page with next charge and history.

## Their weaknesses

- Monthly fees often charge the card even when the member has commissions waiting; missed payments are hard to see.

## Our recommendations (approved 29 Dec)

1. A third plan, **Monthly membership**, next to "pay once" and "installments". The amount is a plan rule
   (`monthly_fee_cents`, A10 Comp plan settings), versioned like every plan value. **0 = not offered** (default) until
   William confirms the amount; the join page only shows the option when it is set.
2. First month at sign-up (in the join order); each next month on the same day, taken from available commissions first,
   then the saved card, with the same retries and declined-payment alert as installments. Fees never pay commission.
3. D12 becomes **Membership fees**: plan, next monthly charge (or next installment), paid this membership year, and
   the full schedule.

## TO BE CONFIRMED (William)

- The monthly amount. Whether annual members may switch to monthly at renewal, and what happens to membership when a
  monthly fee cannot be collected (same open question as installments).

## Status

- [x] Plan rule, join option, monthly collection, D12, A10 field, Spanish
- [x] Tests (`tests/Feature/Sprint29/MonthlyMembershipTest.php`, 3 tests + 1 todo)
