# ADR-0006 — Stateless app servers, Redis and queues

**Status:** Accepted

## Decision
- Sessions, cache and queues live in Redis. App servers keep no local state, so they can scale horizontally behind a load balancer.
- All external calls (Shopify, NMI queries, Lulu, Avalara commits, Paymenture, Twilio, email) run as queued jobs with retries and backoff, supervised by Horizon. Failed jobs are kept for review and retry.
- The Laravel scheduler runs the daily jobs: auto-ship billing, releases, cycle resets, forfeitures and reconciliation.
- `/health` checks the database, cache and queue for the load balancer and uptime monitoring.

## Note on the checklist
Checklist item 8.6 names "Redis/BullMQ or RabbitMQ" and "PostgreSQL or MySQL". Laravel queues on Redis with Horizon, plus MySQL 8, meet the same goals in the chosen stack. This needs written client confirmation.
