#!/usr/bin/env bash
# One-server production setup for Charm Network Global on a DigitalOcean droplet (Ubuntu 22.04/24.04),
# behind Cloudflare. Run as root by the "Deploy" GitHub workflow (provision = true). Safe to run again:
# it never replaces the app key or the database and Redis passwords once they exist.
#
# Reads settings from /root/cng-provision.env (written by the workflow from GitHub secrets, deleted at the end):
#   DOMAIN, DEPLOY_PUBKEY, OWNER_NAME, OWNER_EMAIL, OWNER_PHONE,
#   TWILIO_ACCOUNT_SID, TWILIO_AUTH_TOKEN, TWILIO_VERIFY_SERVICE_SID,
#   MAIL_HOST, MAIL_PORT, MAIL_USERNAME, MAIL_PASSWORD, MAIL_ENCRYPTION, MAIL_FROM_ADDRESS,
#   SENTRY_DSN, ORIGIN_CERT, ORIGIN_KEY (Cloudflare Origin Certificate, optional)
#
# What it sets up: PHP 8.4-FPM, nginx (Cloudflare real visitor IPs, HTTPS origin), MySQL 8, Redis
# (password, local only), Supervisor running Horizon, the scheduler cron, a firewall that only lets
# Cloudflare reach the web ports, fail2ban, unattended security updates, swap and nightly backups.
set -euo pipefail

SETTINGS=/root/cng-provision.env
[ -f "$SETTINGS" ] || { echo "Missing $SETTINGS"; exit 1; }
set -a; # shellcheck disable=SC1090
. "$SETTINGS"; set +a

DOMAIN="${DOMAIN:-charmnetworkglobal.com}"
BASE=/var/www/cng
PHP=8.4
export DEBIAN_FRONTEND=noninteractive

. /etc/os-release
case "$VERSION_ID" in 22.04|24.04) ;; *) echo "Ubuntu 22.04 or 24.04 expected, found $PRETTY_NAME"; exit 1 ;; esac

echo "==> Packages"
apt-get update -q
apt-get install -yq software-properties-common curl gnupg ca-certificates unzip ufw fail2ban unattended-upgrades acl
if ! grep -rq "ondrej/php" /etc/apt/sources.list.d/ 2>/dev/null; then add-apt-repository -y ppa:ondrej/php; apt-get update -q; fi
apt-get install -yq nginx mysql-server redis-server supervisor \
  php$PHP-fpm php$PHP-cli php$PHP-mysql php$PHP-redis php$PHP-mbstring php$PHP-xml php$PHP-curl php$PHP-zip \
  php$PHP-bcmath php$PHP-intl php$PHP-gd php$PHP-opcache php$PHP-readline
# exif is built into the Ubuntu PHP packages (php$PHP-common).

echo "==> Swap (keeps small droplets stable during migrations and PDF rendering)"
if ! swapon --show | grep -q /swapfile; then
  fallocate -l 2G /swapfile && chmod 600 /swapfile && mkswap /swapfile && swapon /swapfile
  grep -q '/swapfile' /etc/fstab || echo '/swapfile none swap sw 0 0' >> /etc/fstab
fi

echo "==> Deploy user"
id deploy >/dev/null 2>&1 || adduser --disabled-password --gecos "" deploy
install -d -m 700 -o deploy -g deploy /home/deploy/.ssh
touch /home/deploy/.ssh/authorized_keys
grep -qF "$DEPLOY_PUBKEY" /home/deploy/.ssh/authorized_keys || echo "$DEPLOY_PUBKEY" >> /home/deploy/.ssh/authorized_keys
chown deploy:deploy /home/deploy/.ssh/authorized_keys && chmod 600 /home/deploy/.ssh/authorized_keys
cat > /etc/sudoers.d/cng-deploy <<EOF
deploy ALL=(root) NOPASSWD: /usr/bin/systemctl reload php$PHP-fpm, /usr/bin/supervisorctl restart cng-horizon\:*, /usr/bin/supervisorctl status
EOF
chmod 440 /etc/sudoers.d/cng-deploy

echo "==> SSH: keys only"
sed -i -E 's/^#?PasswordAuthentication .*/PasswordAuthentication no/; s/^#?PermitRootLogin .*/PermitRootLogin prohibit-password/' /etc/ssh/sshd_config
systemctl reload ssh 2>/dev/null || systemctl reload sshd 2>/dev/null || true

echo "==> Folders"
install -d -o deploy -g deploy "$BASE" "$BASE/releases" "$BASE/shared" "$BASE/backups" "$BASE/uploads"
for d in app/public app/private framework/cache/data framework/sessions framework/views logs; do
  install -d -o deploy -g deploy "$BASE/shared/storage/$d"
done
chmod 700 "$BASE/backups"

echo "==> MySQL and Redis"
systemctl enable --now mysql redis-server >/dev/null 2>&1 || true
SECRETS=/root/.cng-secrets
if [ ! -f "$SECRETS" ]; then
  umask 077
  printf 'DB_PASSWORD=%s\nREDIS_PASSWORD=%s\n' "$(openssl rand -hex 24)" "$(openssl rand -hex 24)" > "$SECRETS"
fi
# shellcheck disable=SC1090
. "$SECRETS"
# A fresh droplet signs MySQL's root in through the system account; a test machine may set a password.
MYSQL=(mysql -uroot); [ -n "${MYSQL_ROOT_PASSWORD:-}" ] && MYSQL=(mysql -uroot "-p${MYSQL_ROOT_PASSWORD}")
"${MYSQL[@]}" <<SQL
CREATE DATABASE IF NOT EXISTS cng CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'cng'@'localhost' IDENTIFIED BY '${DB_PASSWORD}';
ALTER USER 'cng'@'localhost' IDENTIFIED BY '${DB_PASSWORD}';
GRANT ALL PRIVILEGES ON cng.* TO 'cng'@'localhost';
FLUSH PRIVILEGES;
SQL
sed -i -E "s/^#? ?requirepass .*/requirepass ${REDIS_PASSWORD}/; s/^bind .*/bind 127.0.0.1 -::1/" /etc/redis/redis.conf
grep -q "^requirepass" /etc/redis/redis.conf || echo "requirepass ${REDIS_PASSWORD}" >> /etc/redis/redis.conf
systemctl restart redis-server

echo "==> Production settings (.env)"
ENV="$BASE/shared/.env"
existing() { [ -f "$ENV" ] && grep -E "^$1=" "$ENV" | tail -n1 | cut -d= -f2- || true; }
APP_KEY="$(existing APP_KEY)"; [ -n "$APP_KEY" ] || APP_KEY="base64:$(openssl rand -base64 32)"
VAPID_PUBLIC_KEY="$(existing VAPID_PUBLIC_KEY)"; VAPID_PRIVATE_KEY="$(existing VAPID_PRIVATE_KEY)"
q() { printf '"%s"' "$(printf '%s' "$1" | sed 's/\\/\\\\/g; s/"/\\"/g')"; }
umask 077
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
LOG_STACK=daily
LOG_LEVEL=warning
LOG_DEPRECATIONS_CHANNEL=null

CNG_TIMEZONE=America/New_York
CNG_CURRENCY=USD
CNG_ROOT_MEMBER_ID=3333
CNG_OWNER_NAME=$(q "${OWNER_NAME:-William Isaac Mills}")
CNG_OWNER_EMAIL=$(q "${OWNER_EMAIL:-}")
CNG_OWNER_PHONE=$(q "${OWNER_PHONE:-}")
CNG_SHOP_URL=https://billyisaac.shop

TWILIO_DRIVER=twilio
TWILIO_ACCOUNT_SID=$(q "${TWILIO_ACCOUNT_SID:-}")
TWILIO_AUTH_TOKEN=$(q "${TWILIO_AUTH_TOKEN:-}")
TWILIO_VERIFY_SERVICE_SID=$(q "${TWILIO_VERIFY_SERVICE_SID:-}")

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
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
REDIS_HOST=127.0.0.1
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
chown deploy:deploy "$ENV" && chmod 600 "$ENV"

echo "==> PHP-FPM (runs as deploy)"
POOL=/etc/php/$PHP/fpm/pool.d/www.conf
sed -i -E 's/^user = .*/user = deploy/; s/^group = .*/group = deploy/; s/^listen.owner = .*/listen.owner = www-data/; s/^listen.group = .*/listen.group = www-data/' "$POOL"
sed -i -E 's/^pm.max_children = .*/pm.max_children = 12/' "$POOL"
cat > /etc/php/$PHP/fpm/conf.d/99-cng.ini <<'EOF'
expose_php = Off
memory_limit = 256M
upload_max_filesize = 12M
post_max_size = 14M
max_execution_time = 60
opcache.enable = 1
opcache.memory_consumption = 192
opcache.max_accelerated_files = 20000
opcache.validate_timestamps = 0
EOF
systemctl restart php$PHP-fpm

echo "==> Origin certificate (Cloudflare to this server)"
install -d -m 755 /etc/ssl/cng
if [ -n "${ORIGIN_CERT:-}" ] && [ -n "${ORIGIN_KEY:-}" ]; then
  printf '%s\n' "$ORIGIN_CERT" > /etc/ssl/cng/origin.pem
  printf '%s\n' "$ORIGIN_KEY" > /etc/ssl/cng/origin.key
  echo "Using the Cloudflare Origin Certificate: set Cloudflare SSL/TLS to Full (strict)."
elif [ ! -f /etc/ssl/cng/origin.pem ]; then
  openssl req -x509 -nodes -newkey rsa:2048 -days 825 -subj "/CN=$DOMAIN" \
    -keyout /etc/ssl/cng/origin.key -out /etc/ssl/cng/origin.pem >/dev/null 2>&1
  echo "Using a self-signed origin certificate: set Cloudflare SSL/TLS to Full (not Flexible)."
fi
chmod 600 /etc/ssl/cng/origin.key

echo "==> nginx"
REAL_IP=""
for ip in $(curl -fsS https://www.cloudflare.com/ips-v4) $(curl -fsS https://www.cloudflare.com/ips-v6); do REAL_IP+="    set_real_ip_from $ip;"$'\n'; done
cat > /etc/nginx/sites-available/cng <<EOF
# Visitors reach this server only through Cloudflare; log and rate-limit by their real IP.
$REAL_IP    real_ip_header CF-Connecting-IP;

server {
    listen 80 default_server;
    listen [::]:80 default_server;
    server_name $DOMAIN www.$DOMAIN;
    return 301 https://$DOMAIN\$request_uri;
}

server {
    listen 443 ssl http2 default_server;
    listen [::]:443 ssl http2 default_server;
    server_name www.$DOMAIN;
    ssl_certificate /etc/ssl/cng/origin.pem;
    ssl_certificate_key /etc/ssl/cng/origin.key;
    return 301 https://$DOMAIN\$request_uri;
}

server {
    listen 443 ssl http2;
    listen [::]:443 ssl http2;
    server_name $DOMAIN;
    ssl_certificate /etc/ssl/cng/origin.pem;
    ssl_certificate_key /etc/ssl/cng/origin.key;
    ssl_protocols TLSv1.2 TLSv1.3;

    root $BASE/current/public;
    index index.php;
    charset utf-8;
    client_max_body_size 14m;
    server_tokens off;

    add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;
    add_header X-Content-Type-Options nosniff always;
    add_header Referrer-Policy strict-origin-when-cross-origin always;

    gzip on;
    gzip_types text/css application/javascript application/json image/svg+xml text/plain;

    location /build/ { expires 1y; add_header Cache-Control "public, immutable"; try_files \$uri =404; }
    location / { try_files \$uri \$uri/ /index.php?\$query_string; }
    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    location ~ \.php\$ {
        fastcgi_pass unix:/run/php/php$PHP-fpm.sock;
        fastcgi_param SCRIPT_FILENAME \$realpath_root\$fastcgi_script_name;
        fastcgi_param DOCUMENT_ROOT \$realpath_root;
        fastcgi_param HTTPS on;
        include fastcgi_params;
        fastcgi_read_timeout 60;
        fastcgi_hide_header X-Powered-By;
    }

    location ~ /\.(?!well-known).* { deny all; }
}
EOF
ln -sfn /etc/nginx/sites-available/cng /etc/nginx/sites-enabled/cng
rm -f /etc/nginx/sites-enabled/default
nginx -t
systemctl enable nginx >/dev/null 2>&1
systemctl restart nginx

echo "==> Queue workers (Horizon) and scheduler"
cat > /etc/supervisor/conf.d/cng-horizon.conf <<EOF
[program:cng-horizon]
process_name=%(program_name)s
command=/usr/bin/php $BASE/current/artisan horizon
user=deploy
autostart=true
autorestart=true
stopwaitsecs=3600
redirect_stderr=true
stdout_logfile=$BASE/shared/storage/logs/horizon.log
EOF
systemctl enable --now supervisor >/dev/null 2>&1 || true
supervisorctl reread >/dev/null && supervisorctl update >/dev/null || true
cat > /etc/cron.d/cng <<EOF
* * * * * deploy [ -f $BASE/current/artisan ] && /usr/bin/php $BASE/current/artisan schedule:run >> /dev/null 2>&1
30 6 * * * deploy [ -x $BASE/current/deploy/backup.sh ] && $BASE/current/deploy/backup.sh nightly >> $BASE/shared/storage/logs/backup.log 2>&1
EOF
chmod 644 /etc/cron.d/cng

echo "==> Firewall: web ports only from Cloudflare; SSH with keys"
if [ "${SKIP_FIREWALL:-0}" = 1 ]; then echo "(skipped on this test machine)"; else
ufw --force reset >/dev/null
ufw default deny incoming >/dev/null
ufw default allow outgoing >/dev/null
ufw allow OpenSSH >/dev/null
for ip in $(curl -fsS https://www.cloudflare.com/ips-v4) $(curl -fsS https://www.cloudflare.com/ips-v6); do
  ufw allow proto tcp from "$ip" to any port 80,443 >/dev/null
done
ufw --force enable >/dev/null
fi
systemctl enable --now fail2ban >/dev/null
dpkg-reconfigure -f noninteractive unattended-upgrades >/dev/null

rm -f "$SETTINGS"
echo "==> Server ready. Next: the workflow deploys the release."
