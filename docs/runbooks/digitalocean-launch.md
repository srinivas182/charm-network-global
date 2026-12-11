# Launch on DigitalOcean (charmnetworkglobal.com) — Docker

One droplet (`167.172.225.103`, plain **Ubuntu 24.04**, no control panel) behind Cloudflare.
GitHub builds the images after CI is green, pushes them to GitHub's private container registry, and the
server pulls and switches to them. The server never needs access to the repository.

| Container | What it runs |
|---|---|
| `web` | nginx: HTTPS from Cloudflare only, static files, passes PHP to `app` |
| `app` | PHP 8.4-FPM with the code and built front end inside the image |
| `horizon` | Queue workers (same image as `app`) |
| `scheduler` | `php artisan schedule:work` (same image) |
| `mysql` | MySQL 8.4, data in the `cng_mysql` volume; dump before every release and nightly |
| `redis` | Cache, sessions and queues, password protected, not reachable from outside |

Everything lives in `/opt/cng` on the server:

| File | Purpose |
|---|---|
| `compose.yml`, `dc` | The stack, and a `docker compose` shortcut that uses the right files |
| `compose.env` | Image name, current release tag, database and Redis passwords (private) |
| `app.env` | Laravel settings, mounted read-only as the app's `.env` |
| `release.sh`, `rollback.sh`, `backup.sh` | Release, go back one release, database dump |
| `backups/`, `releases.log`, `certs/`, `nginx/` | Dumps, release history, origin certificate, Cloudflare ranges |

## 1. Once: free the droplet for Docker

The `web` container needs ports 80 and 443. Use **1a** for a new droplet, or **1b** for a droplet that was
created from the CloudPanel image (no rebuild needed).

### 1a. Plain Ubuntu 24.04

Nothing to do. (To start clean: DigitalOcean → droplet → **Destroy → Rebuild Droplet** → **Ubuntu 24.04
(LTS) x64**; the IP stays, then `ssh-keygen -R 167.172.225.103` on your PC.)

### 1b. Droplet with CloudPanel (over SSH, e.g. from PowerShell: `ssh root@167.172.225.103`)

Stop and switch off CloudPanel's web server, database, Redis, PHP and panel services. They stay installed;
the list is saved so they can be switched back on.

```bash
systemctl list-unit-files --type=service --no-legend | awk '{print $1}' \
  | grep -E '^(nginx|mariadb|mysql|redis-server|varnish|proftpd|php[0-9.]+-fpm|clp[a-z0-9-]*)\.service$' \
  | tee /root/cloudpanel-services.txt | xargs -r systemctl disable --now
ss -ltnp '( sport = :80 or sport = :443 )'; free -h
```

The `ss` line must print only its header (nothing listening on 80/443). The CloudPanel admin page on
port 8443 stops working; the platform does not use it.
To switch CloudPanel back on later: `systemctl stop docker; xargs -r systemctl enable --now < /root/cloudpanel-services.txt`.

## 2. Once: let GitHub reach the droplet (5 minutes)

1. Sign in as root (`ssh root@167.172.225.103`, or DigitalOcean → droplet → **Access → Launch Droplet Console**).
2. Paste:

   ```bash
   ssh-keygen -q -t ed25519 -N '' -C github-actions-deploy -f /root/cng_deploy
   mkdir -p /root/.ssh && cat /root/cng_deploy.pub >> /root/.ssh/authorized_keys && chmod 600 /root/.ssh/authorized_keys
   cat /root/cng_deploy
   ```

3. Copy everything printed, from `-----BEGIN OPENSSH PRIVATE KEY-----` to `-----END OPENSSH PRIVATE KEY-----`.
4. GitHub → repository → **Settings → Secrets and variables → Actions → New repository secret**.
   Name `DEPLOY_SSH_KEY`, paste the key, save.
5. Delete the server's copy: `rm /root/cng_deploy`

## 3. Once: the other secrets (same GitHub screen)

| Secret | What to enter | Needed |
|---|---|---|
| `OWNER_NAME` | William Isaac Mills | yes |
| `OWNER_EMAIL` | William's email, used to sign in | yes |
| `OWNER_PHONE` | William's mobile with country code, e.g. +13055550100 (sign-in codes) | yes |
| `TWILIO_ACCOUNT_SID` | Twilio Console → Account info | before anyone signs in |
| `TWILIO_AUTH_TOKEN` | Twilio Console → Account info | before anyone signs in |
| `TWILIO_VERIFY_SERVICE_SID` | Twilio → Verify → Services → create "Charm Network Global" → Service SID (starts with VA) | before anyone signs in |
| `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD` | SMTP details of the email service | before members join |
| `SENTRY_DSN` | Error monitoring (sentry.io project DSN) | recommended |
| `ORIGIN_CERT`, `ORIGIN_KEY` | Cloudflare → SSL/TLS → Origin Server → Create certificate (15 years) | recommended |

Without email, the first release prints a one-time link to set William's password in the GitHub run
log (only people with access to the repository can see it). It expires in 60 minutes.

## 4. Cloudflare settings

- DNS: `charmnetworkglobal.com` and `www` as **A records to 167.172.225.103, proxied (orange cloud)**.
- SSL/TLS mode: **Full (strict)** with the Origin Certificate; otherwise **Full**. Never Flexible.
- Edge Certificates: **Always Use HTTPS** on, minimum TLS 1.2.
- The site answers only requests that come through Cloudflare, so the orange cloud must stay on.
- Email DNS: the SPF, DKIM and DMARC records your email service gives you.

## 5. Deploy

GitHub → **Actions → Deploy → Run workflow**:

- First time: `ref` = `main`, tick **provision** (about 10 minutes: installs Docker, sets up the server,
  builds and releases).
- Later releases happen by themselves: every merge to `main` (only possible with CI green) builds and
  deploys. Run it by hand with provision ticked only to change Twilio, email, Sentry or the certificate.

**Test mode before launch.** While the Twilio secrets are missing, every SMS code (sign-in, joining,
confirmations) is **123456** and the code screens say so, so QA can sign in with email and password.
Accounts are then protected by their password only: use strong passwords and keep providers in Sandbox.
The go-live check fails while test mode is on. To end it: add the three `TWILIO_*` secrets, then run Deploy by hand with provision
ticked (it switches test mode off when the Twilio secrets are present).

Each release backs up the database, runs only new migrations, switches the containers (a few seconds)
and checks `/health`; if the check fails it goes back to the previous images by itself.

## 6. After the first deploy

1. Open the link from the run log (or the email), set William's password, sign in at
   https://charmnetworkglobal.com/login with the SMS code.
2. Super Admin → **Integrations**: email, NMI (1Merchant), Avalara, Lulu, Shopify, PayQuicker. Sandbox
   keys first, then live one at a time (cut-over runbook, section 2).
3. Go-live check: `ssh deploy@167.172.225.103` (with the same key) or as root `su - deploy`, then
   `/opt/cng/dc exec app php artisan cng:go-live-check`.
4. Turn on DigitalOcean droplet **Backups** (weekly snapshots, the off-server copy).
5. Resize to 4 GB before real member traffic (droplet → Resize; the IP stays).

## Day-to-day for developers (as the `deploy` user)

| Task | Command |
|---|---|
| What is running | `/opt/cng/dc ps` |
| Logs | `/opt/cng/dc logs -f app` (or `web`, `horizon`, `scheduler`, `mysql`) |
| Artisan | `/opt/cng/dc exec app php artisan <command>` |
| Database shell | `/opt/cng/dc exec mysql sh -c 'mysql -u cng -p"$MYSQL_PASSWORD" cng'` |
| Backup now | `/opt/cng/backup.sh manual` |
| Restore a dump | `gunzip -c /opt/cng/backups/<file>.sql.gz \| /opt/cng/dc exec -T mysql sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" mysql -u cng cng'` |
| Go back one release | `/opt/cng/rollback.sh` (migrations are reversed deliberately: `… php artisan migrate:rollback --step=N`) |
| Restart everything | `/opt/cng/dc restart` |
| Change a setting | edit `/opt/cng/app.env`, then `/opt/cng/dc up -d --force-recreate app horizon scheduler` (or re-run Deploy with provision) |

Local development uses the same Dockerfile (`target: dev`) with `docker compose up -d` (README).
