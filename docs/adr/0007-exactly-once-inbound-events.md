# ADR-0007 — Exactly-once processing of inbound events

**Status:** Accepted

## Decision
Every webhook or provider event is first recorded in `webhook_events` with a unique (provider, event_id). `InboundEventProcessor`:
- ignores duplicates already processed;
- runs the handler in a transaction together with the status change;
- keeps failed events for retry, with the error recorded.

## Why
Providers retry and sometimes deliver twice. A duplicate Shopify "order paid" or NMI notification must never pay commissions twice.
