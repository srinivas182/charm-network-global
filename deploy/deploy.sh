#!/usr/bin/env bash
# Zero-downtime release on CNG's own servers (provider-neutral: AWS or DigitalOcean).
#
# Layout on each app server:
#   /var/www/cng/releases/<timestamp>   one folder per release
#   /var/www/cng/shared/.env            production settings (never in git)
#   /var/www/cng/shared/storage         persistent storage
#   /var/www/cng/current -> releases/…  what nginx serves
#
# Usage: deploy/deploy.sh <git-ref>     (run on the server as the deploy user)
set -euo pipefail

REF="${1:?usage: deploy.sh <git-ref>}"
BASE=/var/www/cng
REPO="${CNG_REPO:-git@github.com:srinivas182/charm-network-global.git}"
RELEASE="$BASE/releases/$(date +%Y%m%d%H%M%S)"

git clone --depth 1 --branch "$REF" "$REPO" "$RELEASE"
cd "$RELEASE"

ln -s "$BASE/shared/.env" .env
rm -rf storage && ln -s "$BASE/shared/storage" storage

composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader
npm ci --no-audit --no-fund && npm run build && rm -rf node_modules

"$RELEASE/deploy/backup.sh" "before-$(basename "$RELEASE")"   # quick undo point
php artisan migrate --force          # only pending migrations, never destructive
php artisan optimize                 # config, routes, views, events cache

ln -sfn "$RELEASE" "$BASE/current.tmp" && mv -Tf "$BASE/current.tmp" "$BASE/current"

php artisan horizon:terminate        # supervisor restarts workers on the new code
sudo systemctl reload php8.4-fpm

curl -fsS http://localhost/health >/dev/null && echo "Release $(basename "$RELEASE") is healthy."

# Keep the last 5 releases for instant rollback (deploy/rollback.sh).
ls -1dt "$BASE"/releases/* | tail -n +6 | xargs -r rm -rf
