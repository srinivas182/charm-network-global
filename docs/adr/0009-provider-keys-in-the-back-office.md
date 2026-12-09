# ADR-0009: Provider keys are entered by CNG in the back office

**Status:** accepted (Sprint 2, 10 Dec 2026)

## Context
NMI, Avalara, Lulu, Shopify and Twilio all need keys. Asking the client to email keys to the developer is insecure and makes CNG depend on MCS for every change. CNG's owner must be able to set up, test and switch every connection without help (ADR-0008).

## Decision
- A15 Integrations stores keys per provider and per mode (sandbox, live) in `integration_accounts`, encrypted with the application key.
- Saved secrets are write-only. The screen shows only the last four characters. An empty secret box on save keeps the saved value.
- Every provider has a step-by-step guide and a per-field tip, with links to the provider's portal.
- **Test connection** calls the provider's real API without changing anything there.
- **Go live** needs live keys that passed a test since they were last saved, a reason and an SMS code. Changing live keys in use also needs an SMS code.
- Every change is audited with field names, never values.
- Outside production, a clearly labelled stand-in (test cards, $0 tax, no printing) is used until keys are saved. Production refuses to fake.
- Twilio keys saved on A15 take precedence. The server settings remain the bootstrap, so the Owner can always sign in.
- Shopify uses a Dev Dashboard app created by CNG, with the client credentials grant. Legacy admin-created custom apps can no longer be created since 1 Jan 2026.

## Consequences
- The application key must be backed up with the database. Losing it means re-entering the provider keys.
- MCS never needs a Shopify staff login or any CNG secret.
