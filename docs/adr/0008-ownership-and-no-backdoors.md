# ADR-0008 — Client ownership, no backdoors

**Status:** Accepted

## Decision
- Charm Network Global owns 100% of the source code and database from Day 1, and the code is deployed on CNG's own cloud account.
- The code contains no licence checks, phone-home calls, hidden accounts or remote kill switches.
- All API keys (NMI, Shopify, Lulu, Avalara, Paymenture, Twilio, Sentry) belong to CNG accounts.
- Developer access is role-scoped and can be revoked.
- Staff access uses roles (A14). The Owner role (root member 3333) is created by `php artisan cng:install` on CNG's own server, and the Owner sets their own password from the emailed link. MCS has no built-in account.

## Recommendation
The GitHub repository should be **private** (owned by or transferred to CNG's organisation), because it contains the full business logic.
