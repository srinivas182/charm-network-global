# Sprint 29h — Shopify permission check

## Requirement

During the live Shopify setup (31 Dec 2026), Register webhooks registered the order updates but reported that package tracking was not on. The message only guessed the cause (the `read_fulfillments` scope) and did not say what Shopify actually replied. The app version in dev.shopify.com listed the scope, so the admin had no way to tell whether the store had really granted it.

The platform must show:

- in **Test connection**, the access scopes the store has *not* granted, and what each one is for;
- in **Register webhooks**, Shopify's own reason when it refuses the package-tracking topics.

## Market leaders

- **Shopify admin**: Settings → Apps → app → shows the permissions the app holds.
- **Stripe and HubSpot connectors**: list the granted permissions next to the connection status.
- **Zapier**: shows the provider's raw error message on a failed step.

## Their weaknesses

- Shopify only shows permissions in its own admin, so the admin has to switch screens and compare them by hand.
- Generic connectors rarely say which feature a missing permission breaks.

## Our recommendations (approved by Srini, 31 Dec 2026)

1. Test connection asks Shopify for `currentAppInstallation.accessScopes` in the same request as the shop name. It lists each required scope that is missing, with the feature it serves.
2. A write scope counts as covering its read scope.
3. If Shopify does not report scopes, the connection is never blocked.
4. A missing scope does not fail the test, because order sync can still work. It is stated in the message.
5. Register webhooks returns `reasons` per refused tracking topic. The status message quotes Shopify and points to Test connection. The reasons are also stored in the audit entry.

## End-of-sprint review

- `ShopifyClient::REQUIRED_SCOPES`, `missingScopes()`, and `reasons` added to `registerWebhooks()`.
- `IntegrationsController::registerWebhooks` shows Shopify's words.
- Tests: `tests/Feature/Sprint29/ShopifyScopeCheckTest.php` (5 tests). The 29g webhook test now also checks the reason.
- No database changes. No new settings.
