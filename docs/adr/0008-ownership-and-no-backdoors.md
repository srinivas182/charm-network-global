# ADR-0008 — Client ownership, no backdoors

**Status:** Accepted

## Decision
- Charm Network Global owns 100% of the source code and database from Day 1, and the code is deployed on CNG's own cloud account.
- The code contains no licence checks, phone-home calls, hidden accounts or remote kill switches.
- All API keys (NMI, Shopify, Lulu, Avalara, Paymenture, Twilio, Sentry) belong to CNG accounts.
- Developer access is role-scoped and can be revoked.
- The temporary `CNG_BOOTSTRAP_ADMINS` setting is replaced by real staff roles in Week 1. It is set only by CNG in its own `.env`.

## Recommendation
The GitHub repository should be **private** (owned by or transferred to CNG's organisation), because it contains the full business logic.
