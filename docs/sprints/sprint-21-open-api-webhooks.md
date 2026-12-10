# Sprint 21: Open API and webhooks

Branch `sprint/21-open-api`. New staff screen **A24 · API & webhooks**, public page **/developers**,
API v1 at `/api/v1` and its OpenAPI 3.1 file at `/api/v1/openapi.json`.

## 1. Start of sprint

### 1.1 Requirement
Let CNG connect its own tools (accounting, CRM, reporting, Zapier) to the platform.

### 1.2 Market leaders and where they fall short
- **Exigo, ByDesign and Trinity** sell API access as an add-on, with thin documentation and
  all-or-nothing access.
- **Keys see everything:** every key can read every member's data.
- **No webhooks:** integrations keep polling.
- **No audit trail** of who pulled what.
- **Breaking changes** arrive without warning.

### 1.3 Recommendations (approved: "Yes complete it")
1. Staff create API keys with chosen permissions and an expiry; revocable; stored only as a hash.
2. v1 read-only: members (no tax numbers or ID images), orders, commissions, cycles, payouts,
   events; paged; rate-limited.
3. Signed webhooks with retries, a delivery log and "send again".
4. Every API call logged per key; usage per key.
5. Published API docs, an OpenAPI file, and a promise that v1 will not break.
6. Zapier ready: webhooks as triggers, the API for look-ups.

## 2. What was built
- **API keys (`app/Domain/Api`)**
  - Keys look like `cng_<8 hex>_<40 hex>`. Only a SHA-256 hash is stored, and the full key is shown
    once. Keys are checked in constant time.
  - Seven read permissions. `members.contact` (email and mobile) is separate from `members.read`.
  - Optional expiry, revocation with a reason, and every change audited.
- **API v1 (`routes/api.php`)**
  - Endpoints: `/me`, `/members`, `/members/{id}`, `/orders`, `/commissions`, `/cycles`,
    `/payouts`, `/events`.
  - Paging by id (`after` / `next_after`, 1–200 per page), plus filters for member, status and
    date.
  - Money in integer cents, times in UTC, JSON errors with codes.
  - 120 requests a minute per key, with `X-RateLimit-*` and `Retry-After` headers.
  - Every call is logged (key, request, status, number of records, IP).
  - Never exposed: card details, tax numbers, ID images, passwords, shipping addresses, meeting
    links.
- **Webhooks (`app/Domain/Webhooks`)**
  - Events: `member.activated`, `member.dormant`, `member.restarted`, `order.paid`,
    `order.refunded` (refunds and chargebacks), `commission.released` (one per member, checked
    every 15 minutes), `payout.paid`, `payout.failed`.
  - Sent from where each action happens. Each event is stored per endpoint and delivered by a
    queued job, with 6 tries over about 9 hours.
  - Headers `CNG-Event`, `CNG-Delivery` (the event id, the same on every retry) and
    `CNG-Signature: t=…,v1=HMAC-SHA256`. Signing secrets are encrypted at rest and shown once.
  - Only public `https` addresses are accepted (no localhost, private or internal hosts), checked
    again after DNS before each send, and redirects are not followed.
  - Contact details are only sent to endpoints set to include them.
  - Staff can send a test event, get a new signing secret, pause or remove an endpoint, and send a
    failed delivery again. All of these are audited.
- **Staff A24** (permission `api.manage`, Owner role by default): keys with usage and errors over
  7 days, webhook endpoints with health, the latest deliveries, and the latest API calls.
- **Developer page and OpenAPI:** built from one description (`ApiSpec`), covering
  authentication, permissions, paging, every endpoint and its fields, webhook events, signature
  checks (Node and PHP), and Zapier/Make steps.
- **Housekeeping:** `cng:api-tick` runs every 15 minutes and removes API logs and finished
  deliveries older than 90 days. `developers`, `help` and `api` are now reserved usernames.

### 2.1 Tests
`tests/Feature/Sprint21/OpenApiTest.php`: 17 tests and 1 todo. They cover:
- keys are owner-only, shown once and stored only as a hash;
- missing, wrong, revoked or expired keys, and missing permissions, are refused;
- contact details only with `members.contact`;
- paging and filters, with no private fields;
- the rate limit;
- seven kinds of unsafe webhook address are refused;
- signed events for activation, payment, refund and commission release, with the signature
  checked;
- `member.dormant`;
- retries, failure and "send again";
- test, new secret and removal, all audited;
- the OpenAPI file and developer page;
- no write endpoints.

## 3. To be confirmed (CNG)
- Whether any write actions (for example logging a retail sale) belong in the API (v1 is read-only).
- The "no breaking changes; v2 announced at least 90 days ahead" promise on the developer page.
- A listed Zapier app (published in Zapier's directory) can follow. Today Zapier connects through
  "Webhooks by Zapier" triggers and API look-ups, as the developer page explains.
- Test keys: create them on the staging site, which has its own data.

## 4. End-of-sprint review
- Changes during the sprint:
  - API call times on A24 now show in the platform's time like the rest of the screen;
  - the Node signature example now checks lengths before comparing, so a malformed header cannot
    crash the receiver;
  - the `member.dormant` test now follows the real rule: a member goes dormant when a cycle
    without Books ends, which for a new member is the second cycle.
