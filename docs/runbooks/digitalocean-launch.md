# Launch on DigitalOcean (charmnetworkglobal.com)

One droplet (`167.172.225.103`) behind Cloudflare. GitHub builds each release and deploys it;
the server never needs access to the private repository.

| Part | On the droplet |
|---|---|
| Web | nginx + PHP 8.4-FPM, HTTPS from Cloudflare only (firewall) |
| Data | MySQL 8 (local), nightly dump to `/var/www/cng/backups` plus a dump before every release |
| Queue, cache, sessions | Redis (local, password, not reachable from outside) |
| Background work | Horizon under Supervisor; the Laravel scheduler from cron |
| Safety | SSH keys only, fail2ban, unattended security updates, 2 GB swap |

## 1. Once: let GitHub reach the droplet (5 minutes)

1. DigitalOcean → your droplet → **Access → Launch Droplet Console** (logs you in as root).
2. Paste these lines and press Enter:

   ```bash
   ssh-keygen -q -t ed25519 -N '' -C github-actions-deploy -f /root/cng_deploy
   mkdir -p /root/.ssh && cat /root/cng_deploy.pub >> /root/.ssh/authorized_keys && chmod 600 /root/.ssh/authorized_keys
   cat /root/cng_deploy
   ```

3. Copy everything printed, from `-----BEGIN OPENSSH PRIVATE KEY-----` to `-----END OPENSSH PRIVATE KEY-----`.
4. In GitHub, open the repository → **Settings → Secrets and variables → Actions → New repository
   secret**. Name: `DEPLOY_SSH_KEY`. Paste the key and save.
5. Back in the console, delete the copy on the server: `rm /root/cng_deploy`

## 2. Once: the other secrets (same GitHub screen)

| Secret | What to enter | Needed |
|---|---|---|
| `OWNER_NAME` | William Isaac Mills | yes |
| `OWNER_EMAIL` | William's email, used to sign in | yes |
| `OWNER_PHONE` | William's mobile with country code, e.g. +13055550100 (sign-in codes) | yes |
| `TWILIO_ACCOUNT_SID` | Twilio Console → Account info | yes |
| `TWILIO_AUTH_TOKEN` | Twilio Console → Account info | yes |
| `TWILIO_VERIFY_SERVICE_SID` | Twilio → Verify → Services → create "Charm Network Global" → Service SID (starts with VA) | yes |
| `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD` | SMTP details of the email service (Postmark, SendGrid, Brevo, Amazon SES…) | before members join |
| `SENTRY_DSN` | Error monitoring (sentry.io project DSN) | recommended |
| `ORIGIN_CERT`, `ORIGIN_KEY` | Cloudflare → SSL/TLS → Origin Server → Create certificate (15 years) | recommended |

Without email, the first deploy prints a one-time link to set William's password in the
GitHub run log (only people with access to the repository can see it). It expires in 60 minutes.

## 3. Cloudflare settings

- DNS: `charmnetworkglobal.com` and `www` as **A records to 167.172.225.103, proxied (orange cloud)**.
- SSL/TLS mode: **Full (strict)** if you added the Origin Certificate; otherwise **Full**. Never Flexible.
- SSL/TLS → Edge Certificates: **Always Use HTTPS** on, minimum TLS 1.2.
- The server only accepts web traffic from Cloudflare, so the orange cloud must stay on.
- Email DNS: add the SPF, DKIM and DMARC records your email service gives you, so sign-in and
  order emails don't go to spam.

## 4. Deploy

GitHub → **Actions → Deploy → Run workflow**:

- First time: `ref` = `main`, tick **provision**. This takes about 8 minutes: it sets up the
  server, then releases.
- Later releases: leave provision unticked (about 3 minutes). Tick it again only to change Twilio,
  email, Sentry or the certificate.

Each release backs up the database and runs only new migrations. It checks `/health` and goes back
to the previous release by itself if the check fails.

To go back one release by hand: in the droplet console, `sudo -u deploy /var/www/cng/current/deploy/rollback.sh`.

## 5. After the first deploy

1. Open the link from the run log (or the email) and set William's password, then sign in at
   https://charmnetworkglobal.com/login with the SMS code.
2. Super Admin → **Integrations**: email, NMI (1Merchant), Avalara, Lulu, Shopify, PayQuicker. Use
   sandbox keys first, then go live one at a time (cut-over runbook, section 2).
3. Run the go-live check from the droplet console:
   `sudo -u deploy php /var/www/cng/current/artisan cng:go-live-check`.
4. Decide what happens to the old WordPress site, which the domain no longer shows.
