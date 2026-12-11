#!/usr/bin/env bash
# One-time (and safe to repeat) server setup for the Docker deployment on an Ubuntu 22.04/24.04 droplet
# behind Cloudflare. Run as root by the "Deploy" workflow when "provision" is ticked. Never replaces the
# app key, the database or Redis passwords once they exist.
#
# Reads /root/cng-provision.env (written by the workflow from GitHub secrets, deleted at the end):
#   DOMAIN, DEPLOY_PUBKEY, OWNER_NAME, OWNER_EMAIL, OWNER_PHONE,
#   TWILIO_ACCOUNT_SID, TWILIO_AUTH_TOKEN, TWILIO_VERIFY_SERVICE_SID,
#   MAIL_HOST, MAIL_PORT, MAIL_USERNAME, MAIL_PASSWORD, MAIL_ENCRYPTION, MAIL_FROM_ADDRESS,
#   SENTRY_DSN, ORIGIN_CERT, ORIGIN_KEY (Cloudflare Origin Certificate, optional)
#   SKIP_FIREWALL=1 only on test machines
#
# Result: Docker Engine + Compose, a "deploy" user (SSH key only) that runs the stack in /opt/cng,
# settings files, the origin certificate, Cloudflare-only web access, nightly backups, swap, fail2ban
# and automatic security updates. The containers themselves are started by release.sh.
set -euo pipefail

SETTINGS=/root/cng-provision.env
[ -f "$SETTINGS" ] || { echo "Missing $SETTINGS"; exit 1; }
set -a; # shellcheck disable=SC1090
. "$SETTINGS"; set +a

DOMAIN="${DOMAIN:-charmnetworkglobal.com}"
BASE=/opt/cng
export DEBIAN_FRONTEND=noninteractive

. /etc/os-release
case "$VERSION_ID" in 22.04|24.04) ;; *) echo "Ubuntu 22.04 or 24.04 expected, found $PRETTY_NAME"; exit 1 ;; esac
# The web container needs ports 80 and 443. On a droplet made from the CloudPanel image, stop and disable
# CloudPanel's services first (runbook, "Droplet with CloudPanel"); they stay installed and can be re-enabled.
BUSY="$(ss -Hltnp '( sport = :80 or sport = :443 )' 2>/dev/null | grep -v docker-proxy || true)"
if [ -n "$BUSY" ]; then
  echo "Ports 80/443 are in use by another web server:"; printf '%s\n' "$BUSY"
  if [ -d /home/clp ]; then echo "This droplet runs CloudPanel: stop its services first (runbook, section 1b)."; fi
  exit 1
fi
if [ -d /home/clp ]; then
  for svc in mariadb mysql redis-server varnish; do
    if systemctl is-active --quiet "$svc" 2>/dev/null; then echo "Note: CloudPanel's $svc is still running and using memory (runbook, section 1b)."; fi
  done
fi

echo "==> Packages"
apt-get update -q
apt-get install -yq ca-certificates curl gnupg ufw fail2ban unattended-upgrades openssl

echo "==> Docker"
if ! command -v docker >/dev/null 2>&1; then
  install -m 0755 -d /etc/apt/keyrings
  curl -fsSL https://download.docker.com/linux/ubuntu/gpg -o /etc/apt/keyrings/docker.asc
  chmod a+r /etc/apt/keyrings/docker.asc
  echo "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.asc] https://download.docker.com/linux/ubuntu $VERSION_CODENAME stable" \
    > /etc/apt/sources.list.d/docker.list
  apt-get update -q
  apt-get install -yq docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin
fi
systemctl enable --now docker >/dev/null 2>&1 || true
docker compose version

echo "==> Swap (keeps a small droplet stable during builds of caches and PDF rendering)"
if ! swapon --show | grep -q /swapfile; then
  fallocate -l 2G /swapfile && chmod 600 /swapfile && mkswap /swapfile >/dev/null && swapon /swapfile
  grep -q '/swapfile' /etc/fstab || echo '/swapfile none swap sw 0 0' >> /etc/fstab
fi

echo "==> Deploy user"
id deploy >/dev/null 2>&1 || adduser --disabled-password --gecos "" deploy
# docker: runs the stack. www-data (gid 33, the containers' user): may read app.env.
usermod -aG docker,www-data deploy
install -d -m 700 -o deploy -g deploy /home/deploy/.ssh
touch /home/deploy/.ssh/authorized_keys
grep -qF "$DEPLOY_PUBKEY" /home/deploy/.ssh/authorized_keys || echo "$DEPLOY_PUBKEY" >> /home/deploy/.ssh/authorized_keys
chown deploy:deploy /home/deploy/.ssh/authorized_keys && chmod 600 /home/deploy/.ssh/authorized_keys

echo "==> SSH: keys only"
sed -i -E 's/^#?PasswordAuthentication .*/PasswordAuthentication no/; s/^#?PermitRootLogin .*/PermitRootLogin prohibit-password/' /etc/ssh/sshd_config
systemctl reload ssh 2>/dev/null || systemctl reload sshd 2>/dev/null || true

echo "==> Folders"
install -d -m 750 -o deploy -g deploy "$BASE"
install -d -m 755 -o deploy -g deploy "$BASE/nginx"
install -d -m 700 -o root -g root "$BASE/certs"
install -d -m 700 -o deploy -g deploy "$BASE/backups"

echo "==> Passwords and image settings (compose.env)"
CENV="$BASE/compose.env"
cvalue() { [ -f "$CENV" ] && grep -E "^$1=" "$CENV" | tail -n1 | cut -d= -f2- || true; }
DB_PASSWORD="$(cvalue DB_PASSWORD)"; [ -n "$DB_PASSWORD" ] || DB_PASSWORD="$(openssl rand -hex 24)"
DB_ROOT_PASSWORD="$(cvalue DB_ROOT_PASSWORD)"; [ -n "$DB_ROOT_PASSWORD" ] || DB_ROOT_PASSWORD="$(openssl rand -hex 24)"
REDIS_PASSWORD="$(cvalue REDIS_PASSWORD)"; [ -n "$REDIS_PASSWORD" ] || REDIS_PASSWORD="$(openssl rand -hex 24)"
IMAGE="$(cvalue IMAGE)"; [ -n "$IMAGE" ] || IMAGE=ghcr.io/srinivas182/charm-network-global
CNG_TAG="$(cvalue CNG_TAG)"; [ -n "$CNG_TAG" ] || CNG_TAG=none
umask 077
cat > "$CENV" <<EOF
# Read by /opt/cng/dc (docker compose). Keep private.
DOMAIN=$DOMAIN
IMAGE=$IMAGE
CNG_TAG=$CNG_TAG
DB_PASSWORD=$DB_PASSWORD
DB_ROOT_PASSWORD=$DB_ROOT_PASSWORD
REDIS_PASSWORD=$REDIS_PASSWORD
EOF
chown deploy:deploy "$CENV" && chmod 600 "$CENV"

echo "==> Application settings (app.env)"
ENV="$BASE/app.env"
existing() { [ -f "$ENV" ] && grep -E "^$1=" "$ENV" | tail -n1 | cut -d= -f2- || true; }
APP_KEY="$(existing APP_KEY)"; [ -n "$APP_KEY" ] || APP_KEY="base64:$(openssl rand -base64 32)"
VAPID_PUBLIC_KEY="$(existing VAPID_PUBLIC_KEY)"; VAPID_PRIVATE_KEY="$(existing VAPID_PRIVATE_KEY)"
q() { printf '"%s"' "$(printf '%s' "$1" | sed 's/\\/\\\\/g; s/"/\\"/g')"; }
cat > "$ENV.new" <<EOF
APP_NAME="Charm Network Global"
APP_ENV=production
APP_KEY=$APP_KEY
APP_DEBUG=false
APP_TIMEZONE=UTC
APP_URL=https://$DOMAIN
APP_LOCALE=en
APP_FALLBACK_LOCALE=en
APP_MAINTENANCE_DRIVER=cache
APP_MAINTENANCE_STORE=redis
BCRYPT_ROUNDS=12
LOG_CHANNEL=stack
LOG_STACK=daily,stderr
LOG_LEVEL=warning
LOG_DEPRECATIONS_CHANNEL=null

CNG_TIMEZONE=America/New_York
CNG_CURRENCY=USD
CNG_ROOT_MEMBER_ID=3333
CNG_OWNER_NAME=$(q "${OWNER_NAME:-William Isaac Mills}")
CNG_OWNER_EMAIL=$(q "${OWNER_EMAIL:-}")
CNG_OWNER_PHONE=$(q "${OWNER_PHONE:-}")
CNG_SHOP_URL=https://billyisaac.shop

# Pre-launch test mode (every SMS code is 123456) while the Twilio secrets are missing.
CNG_TEST_SIGN_IN=$([ -n "${TWILIO_ACCOUNT_SID:-}" ] && echo false || echo true)
TWILIO_DRIVER=twilio
TWILIO_ACCOUNT_SID=$(q "${TWILIO_ACCOUNT_SID:-}")
TWILIO_AUTH_TOKEN=$(q "${TWILIO_AUTH_TOKEN:-}")
TWILIO_VERIFY_SERVICE_SID=$(q "${TWILIO_VERIFY_SERVICE_SID:-}")

DB_CONNECTION=mysql
DB_HOST=mysql
DB_PORT=3306
DB_DATABASE=cng
DB_USERNAME=cng
DB_PASSWORD=$DB_PASSWORD

SESSION_DRIVER=redis
SESSION_LIFETIME=120
SESSION_ENCRYPT=true
SESSION_PATH=/
SESSION_DOMAIN=null
SESSION_SECURE_COOKIE=true
CACHE_STORE=redis
CACHE_PREFIX=cng_
QUEUE_CONNECTION=redis
REDIS_CLIENT=phpredis
REDIS_HOST=redis
REDIS_PASSWORD=$REDIS_PASSWORD
REDIS_PORT=6379
BROADCAST_CONNECTION=log
FILESYSTEM_DISK=local

VAPID_SUBJECT=mailto:support@$DOMAIN
VAPID_PUBLIC_KEY=$VAPID_PUBLIC_KEY
VAPID_PRIVATE_KEY=$VAPID_PRIVATE_KEY

MAIL_MAILER=${MAIL_HOST:+smtp}${MAIL_HOST:-log}
MAIL_HOST=$(q "${MAIL_HOST:-}")
MAIL_PORT=${MAIL_PORT:-587}
MAIL_USERNAME=$(q "${MAIL_USERNAME:-}")
MAIL_PASSWORD=$(q "${MAIL_PASSWORD:-}")
MAIL_ENCRYPTION=${MAIL_ENCRYPTION:-tls}
MAIL_FROM_ADDRESS=$(q "${MAIL_FROM_ADDRESS:-no-reply@$DOMAIN}")
MAIL_FROM_NAME="Charm Network Global"

SENTRY_LARAVEL_DSN=$(q "${SENTRY_DSN:-}")
SENTRY_TRACES_SAMPLE_RATE=0.1
EOF
mv "$ENV.new" "$ENV"
# Owner deploy; group www-data (the containers' user) may read it.
chown deploy:33 "$ENV" && chmod 640 "$ENV"

echo "==> Origin certificate (Cloudflare to this server)"
if [ -n "${ORIGIN_CERT:-}" ] && [ -n "${ORIGIN_KEY:-}" ]; then
  printf '%s\n' "$ORIGIN_CERT" > "$BASE/certs/origin.pem"
  printf '%s\n' "$ORIGIN_KEY" > "$BASE/certs/origin.key"
  echo "Using the Cloudflare Origin Certificate: set Cloudflare SSL/TLS to Full (strict)."
elif [ ! -f "$BASE/certs/origin.pem" ]; then
  openssl req -x509 -nodes -newkey rsa:2048 -days 825 -subj "/CN=$DOMAIN" \
    -keyout "$BASE/certs/origin.key" -out "$BASE/certs/origin.pem" >/dev/null 2>&1
  echo "Using a self-signed origin certificate: set Cloudflare SSL/TLS to Full (not Flexible)."
fi
chmod 600 "$BASE/certs/origin.key"

echo "==> Cloudflare address ranges (real visitor IPs; only Cloudflare may reach the site)"
CF="$(curl -fsS https://www.cloudflare.com/ips-v4; echo; curl -fsS https://www.cloudflare.com/ips-v6)"
[ "$(printf '%s\n' "$CF" | grep -c /)" -ge 10 ] || { echo "Could not fetch Cloudflare's address ranges."; exit 1; }
{
  echo "# Written by server-setup.sh from https://www.cloudflare.com/ips (run provision again to refresh)."
  printf '%s\n' "$CF" | grep / | sed 's/^/set_real_ip_from /; s/$/;/'
  echo "real_ip_header CF-Connecting-IP;"
  echo "geo \$realip_remote_addr \$cng_allowed {"
  echo "    default 0;"
  echo "    127.0.0.0/8 1; 10.0.0.0/8 1; 172.16.0.0/12 1; 192.168.0.0/16 1; ::1/128 1;"
  printf '%s\n' "$CF" | grep / | sed 's/^/    /; s/$/ 1;/'
  echo "}"
} > "$BASE/nginx/cloudflare.conf"
chmod 644 "$BASE/nginx/cloudflare.conf"

echo "==> Nightly backup"
cat > /etc/cron.d/cng <<EOF
30 6 * * * deploy [ -x $BASE/backup.sh ] && $BASE/backup.sh nightly >> $BASE/backups/backup.log 2>&1
EOF
chmod 644 /etc/cron.d/cng

echo "==> Firewall: SSH; web ports open (nginx answers Cloudflare only)"
if [ "${SKIP_FIREWALL:-0}" = 1 ]; then echo "(skipped on this test machine)"; else
  ufw default deny incoming >/dev/null
  ufw default allow outgoing >/dev/null
  ufw allow OpenSSH >/dev/null
  ufw allow 80,443/tcp >/dev/null
  ufw --force enable >/dev/null
fi
systemctl enable --now fail2ban >/dev/null 2>&1 || true
dpkg-reconfigure -f noninteractive unattended-upgrades >/dev/null 2>&1 || true

rm -f "$SETTINGS"
echo "==> Server ready. Next: the workflow copies the stack files and runs release.sh."
