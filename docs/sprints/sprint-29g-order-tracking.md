# Sprint 29g · Clothing order tracking (D24 My orders, A5 late shipments)

Source: William's shipping note (29 Dec 2026) and his answers: "all distributors should track and have a tool to
track all of their clothing orders"; store-only customers do not get the back office unless they become distributors.
Recommendations sent in `CNG-Shipping-and-Order-Tracking-Guide.pdf` (29 Dec) and approved by Srini the same day.

## Requirement

- Clothing is sold on billyisaac.shop and shipped by the supplier apps (Tapstitch, Trendsi), often as separate packages.
- Before this sprint the platform stored each order's amount and status only: no carrier, tracking number or delivery state.
- Seel Worry-Free Purchase (optional protection) adds its own line to the order, which would have counted as clothing volume.

## Market leaders

- **Shopify** order status page and shipping emails; **AfterShip** and **Route** tracking pages with per-package timelines.
- **MLM back offices** (Exigo, ByDesign) show an "Order history" list with a tracking link per shipment.

## Their weaknesses

- Shopify's page is per order and only for the buyer; distributors cannot see all their orders in one place.
- MLM order histories usually show one tracking link per order, which breaks with multi-supplier dropshipping.
- Tracking pages often expose the customer's address and package to the referring distributor.

## Our recommendations (approved 29 Dec)

1. Store every Shopify fulfillment as a package (`shopify_shipments`): carrier, tracking number and link (http/https only),
   supplier, item count, shipment status, shipped and delivered dates. Sources: the `fulfillments` list in order webhooks,
   the new `fulfillments/create` and `fulfillments/update` webhooks (through `InboundEventProcessor`), and the nightly
   reconciliation. Out-of-order updates never overwrite newer ones.
2. Order delivery state worked out from packages (`OrderTracking`): Being prepared, Partly shipped, Shipped,
   Out for delivery, Delivered, Delivery problem, Canceled, Refunded.
3. **D24 My orders**: all-time clothing and Books orders, package by package, with filters and search; a "Customers through
   my link" tab with status only (no address, carrier or tracking). A store customer who joins later (same verified email)
   sees earlier orders, which still do not count for their rank.
4. In-app alert (`clothing_shipped`, phone notification by default) when the buyer's package ships and is delivered;
   Shopify already emails the customer. No alerts for changes older than 3 days (first sync of old orders).
5. Shipping protection (vendors Seel and Route; titles "Worry-Free Purchase", "Shipping Protection", "Package Protection",
   in `config/cng.php`) is excluded from clothing volume, so it never pays commission.
6. **A5**: shipping column with packages, excluded protection shown under the volume, and a late-shipments list (paid, not
   fully shipped after `CNG_SHOPIFY_LATE_AFTER_DAYS`, default 5) grouped by supplier, plus delivery problems.
7. **Setup**: the Shopify app needs the `read_fulfillments` scope; CNG then selects Register webhooks again on A15.
   Without the scope, order webhooks still register and A15 explains the missing step.

## Status

- [x] Migration, domain (`ShopifyShipments`, `OrderTracking`, `OrderLines`, `MemberOrders`, `LateShipments`)
- [x] Webhooks, registration and reconciliation
- [x] D24 page, A5 changes, Shop clothing link, alerts, Spanish
- [x] Tests (`tests/Feature/Sprint29/OrderTrackingTest.php`, 7 tests)

## End-of-sprint review

- Packages are display only: shipping events never change volume, ranks or commissions.
- TO BE CONFIRMED with Seel: the exact vendor and title of its line item on billyisaac.shop (matched by "Seel" and
  "Worry-Free Purchase"); check on the first test order and adjust `shopify_not_clothing` if needed.
- Next: Shopify setup by CNG (guide `CNG-Shopify-Setup-Guide.pdf`), then test orders from both suppliers.
