# Sprint 29f · Zendesk Help Center import for the help assistant

Source: William's front-end review (27 Dec 2026), /help: "ZENDESK integration? Questions should be imported and asked and
answered with the AI Agent."

## Requirement

The answers CNG already keeps in Zendesk should be what the help assistant (and its AI agent) uses to answer members,
without staff copying them across by hand.

## Market leaders

- **Zendesk AI agents and Intercom Fin** answer from the company's Help Center articles and keep them in sync.
- **Freshdesk Freddy** imports knowledge-base articles from other tools.

## Their weaknesses

- Imported articles go live straight away, including old or internal text; answers cannot use the member's own records.
- Some import past tickets, which brings customers' personal data into the AI.

## Our recommendations (approved 29 Dec)

1. Import **Help Center articles** (English en-us and Spanish es versions as one article) through the Zendesk connection
   already on A15 (OAuth "read"). Customers' tickets and messages are never imported.
2. New articles arrive **hidden** on A23 ("From Zendesk" badge, link to the original) for CNG to read and publish; once
   published, the assistant answers from them alongside the member's own records.
3. **Nightly import** (04:20 New York) plus an "Import from Zendesk" button on A23 (queued, audited). Articles Zendesk
   changed are updated, unless staff edited them here: then they are flagged "Changed in Zendesk since your edit".
   The claim checker runs on every import and hides a published article whose new wording it flags.
4. Articles keep Zendesk labels as search keywords; the topic is guessed and can be changed.

## Status

- [x] Zendesk articles API, importer, nightly command, A23 button and badges
- [x] Tests (`tests/Feature/Sprint29/ZendeskHelpImportTest.php`, 4 tests)

## End-of-sprint review

- Needs CNG's Zendesk connected on A15 (the same OAuth client used for tickets). Until then the button stays disabled.
