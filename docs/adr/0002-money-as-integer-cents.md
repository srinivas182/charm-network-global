# ADR-0002 — Money as integer cents, rounded down

**Status:** Accepted

## Decision
- All amounts are stored in `*_cents` integer columns and handled through `App\Support\Money\Money`. Floats are never used.
- Fractions (deflation, splits) are calculated with integer maths and **rounded down to the cent**.
- The front end receives cents and formats them with `formatCents()`.

## Why
The client's deflation benchmarks only reproduce with round-down: Test A pays $833.33 on $1,666.67 at 50% (half-up would give $833.34). Integer maths keeps the ledger exactly reproducible, with $0.00 variance, which QA-24 requires.
