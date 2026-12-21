# QA-24 load test

Run on **staging**, which must match production: same server sizes, MySQL 8.4, Redis, Horizon workers, nginx and PHP-FPM settings. Never run it against production.

## 1. Prepare staging (once)

```bash
php artisan migrate:fresh --seed
php artisan cng:seed-network --members=100000     # refuses to run in production
php artisan cng:load-sessions --count=500         # signed-in member sessions for k6 (refuses in production)
```

- Set the Shopify keys on A15 (Sandbox) so the webhook secret is known, and export it as `SHOPIFY_SECRET`.
- Leave the payment, tax and print providers in **Sandbox**: the test only creates orders through Shopify webhooks.

## 2. Run

```bash
BASE_URL=https://staging.example.com SHOPIFY_SECRET=… PEAK_MEMBERS=1000 ORDERS_PER_SECOND=20 \
  k6 run tests/load/qa24.js
```

The three scenarios run together for about 13 minutes:

| Scenario | What it does | Load |
|---|---|---|
| visitors | Landing, join and health pages | up to a quarter of `PEAK_MEMBERS` |
| members | Dashboard, wallet, commissions, Books, team, support (signed in) | ramps to `PEAK_MEMBERS` simultaneous members |
| shopify | Signed `orders/paid` webhooks; each posts commissions on the queue | `ORDERS_PER_SECOND` |

## 3. Pass criteria (k6 thresholds)

- Fewer than 1% failed requests overall; the run stops early (after the first minute) if this is broken.
- Fewer than 0.1% failed Shopify webhooks.
- More than 99% of checks pass (pages answer 200, webhooks are accepted).
- Pages: 95% under 800 ms and 99% under 2 s; signed-in member pages on their own: 95% under 800 ms.
- Webhooks: 95% under 300 ms and 99% under 1 s. They are queued, not processed inline.

These are the QA-24 thresholds agreed for Sprint 24d. Any threshold that fails fails the run (k6 exits non-zero).

After the run also check:
- Horizon: the queue drains within 2 minutes of the end, with no failed jobs.
- A6 ledger: each test order has its commission lines, posted once.
- Sentry: no new errors.

## 4. Clean up

Delete `storage/app/load-sessions.txt` and run `php artisan migrate:fresh --seed` on staging.

## Measured in-process (composer perf, 100,000 members, SQLite, one CPU)

| Operation | Time | Target |
|---|---|---|
| Worst 5-level upline | 0.4 ms | < 200 ms |
| Worst Books commission posting (walk, compression, deflation) | 11 ms | < 200 ms |
| Payout draft for 20,000 payees | 3.9 s | < 30 s |
| 1099-NEC list for 20,000 payees | 0.6 s | < 5 s |
| One member's data export | 2 ms | < 1 s |
| Filtered audit-log page over 200,000 entries | 10 ms | < 300 ms |

The nightly CI job runs the same tests on MySQL 8.4.
