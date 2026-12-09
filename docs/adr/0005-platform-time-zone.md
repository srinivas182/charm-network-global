# ADR-0005 — One platform time zone

**Status:** Accepted. The time zone choice (America/New_York) is **to be confirmed by CNG**.

## Decision
- Timestamps are stored in UTC.
- Business dates are evaluated in `CNG_TIMEZONE` (default America/New_York) through `App\Support\Clock\PlatformClock`. This covers 30-day cycles, the 13-day hold, restart windows, daily releases and reports.
- Dates are immutable (`CarbonImmutable`) everywhere.

## Why
The checklist requires a "single authoritative time-zone" so every member, report and payout agrees on what "today" is. This includes members outside the US.
