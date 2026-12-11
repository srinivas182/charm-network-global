# Go-live (cut-over) runbook

**Owner:** Srini (MCS) · **Business sign-off:** William (CNG) · **Status:** draft; dates to be set.

The platform goes live with members joining fresh. Moving existing distributors from another system is **TO BE CONFIRMED** (see section 6).

## 1. Two weeks before (T-14)

1. **Production servers** on CNG's own AWS or DigitalOcean account:
   - 2 app servers behind a load balancer;
   - managed MySQL 8.4 with point-in-time recovery;
   - managed Redis;
   - a Horizon worker server.
   Backups are kept for 30 days.
2. **Domain:**
   - DNS for the platform domain, with TLS certificates.
   - `APP_URL` uses https.
   - Set `APP_ENV=production` and `APP_DEBUG=false`.
3. **Release:**
   - GitHub → Actions → **Deploy** (see `docs/runbooks/digitalocean-launch.md`). It backs up the database, migrates and switches the containers.
   - The first release runs `php artisan cng:install` by itself. It creates the Owner account, root member 3333 and comp plan v30.
4. **Scheduler and queue:**
   - the `scheduler` container (`php artisan schedule:work`);
   - the `horizon` container.
   - The readiness card on A15 turns green for both within 5 minutes.
5. **Monitoring:**
   - Sentry DSN set;
   - uptime check on `/health` every minute;
   - alerts to Srini and CNG support.
6. **Load test (QA-24)** on staging: run `docs/runbooks/load-test.md` and attach the k6 summary to the sprint review.

## 2. One week before (T-7): providers to Live, one at a time on A15

Each provider follows the same steps:
1. Save the live keys.
2. Test connection.
3. Go live, confirmed with an SMS code.
4. One real check.

| Order | Provider | Real check |
|---|---|---|
| 1 | Email | The test email arrives in a CNG inbox |
| 2 | Twilio | The Owner's sign-in code arrives |
| 3 | Avalara | Quote tax on a test order to a taxable state |
| 4 | NMI (1Merchant) | A $1 live charge on a CNG card, then refund it on A8 |
| 5 | Lulu | Order one real book to CNG's office |
| 6 | Shopify | Register the webhooks; place and refund one real order; check A5 |
| 7 | PayQuicker (or Paymenture) | PayQuicker: send one $1 payout to a staff member and see it COMPLETED on A7 after the hourly sync. Paymenture stays blocked until its API documents arrive. The first payout batch is 13 days after the first sales at the earliest. |
| 8 | Zendesk, Mailchimp | Open a test ticket; opt a test member in and out |

Then run `php artisan cng:go-live-check`. Every ✗ must be fixed. The optional "!" items are noted.

## 3. Content and legal (T-7)

CNG confirms the following:
- Policies & Procedures, Distributor Agreement and Income Disclosure versions (`config/cng.php`);
- the privacy notice text;
- the SMS marketing wording on D13 and at join;
- support quick answers (`config/cng-support.php`);
- open decisions in the sprint docs (mid-cycle method, restart purchases, retail orders, clothing compression, forfeited downline, refunded order and cycle, partial clothing refunds, minimum age).

## 4. Go-live day (T-0)

1. 09:00 ET: code freeze. Deploy the release tag. Run `cng:go-live-check`; it must pass.
2. Check that root member 3333 belongs to the Owner (William) and that William can sign in with his own mobile.
3. Pilot: 5 to 10 known members join through real sponsor links and buy real Books. Watch the ledger (A6), Avalara (A12), Lulu (A4) and Shopify attribution (A5).
4. 13:00 ET: go / no-go with William. On "go", announce the join link to the field.
5. Every hour that day, check:
   - Horizon (no failed jobs);
   - A15 events (no stuck webhooks);
   - Sentry;
   - payments approved against declined.

## 5. Rollback

- **A bad release:** run `/opt/cng/rollback.sh`. It switches the server back to the previous release's images within a minute. If that release added migrations, reverse them deliberately with `php artisan migrate:rollback --step=N`. Every migration has a tested `down()`.
- **Bad data:** restore from the dump that `/opt/cng/backup.sh` wrote before the release (in `/opt/cng/backups`), or from the droplet backups.
- **A provider problem:** switch it back to Sandbox on A15, or move card payments to the other gateway. Saved cards keep working on their own gateway. Members see a "try again shortly" message and are not charged.
- **Stop sign-ups without downtime:** set the join pages to maintenance with `php artisan down --except=…`. Members already signed in keep working.

## 6. To be confirmed

- **Existing distributors:** does CNG have members in another system to move across, with their sponsors? If yes, export them in the layout of `docs/runbooks/member-import-template.csv`. Run `php artisan cng:import-members file.csv` (a check only), fix every reported line, then run it with `--commit --invite` on go-live day before the pilot (see Sprint 7). How old statuses carry over is to be confirmed.
- **Payout provider API** (Paymenture and/or PayQuicker): documents and sandbox keys.
- **The go-live date,** and who at CNG answers support on day one.

## 7. First week (T+1 to T+7)

- Daily 15-minute check-in: support tickets, failed payments, print problems, privacy requests.
- Day 13 after the first sale: the first commissions are released. Prepare the first payout batch on A7 with finance.
