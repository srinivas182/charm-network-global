#!/usr/bin/env bash
# Activates a release built by the "Deploy" GitHub workflow (single-server setup from provision.sh).
# Runs on the server as the deploy user:  deploy/activate.sh /tmp/cng-release-<sha>.tar.gz <label>
#
#  1. unpack into releases/<time>-<label>, link the shared .env and storage
#  2. first time only: phone-notification keys and the platform install (Owner, root member 3333, plan v30)
#  3. back up the database, run pending migrations, cache config/routes/views
#  4. switch "current" atomically, reload PHP, restart the queue workers, check /health
#  5. keep the last 5 releases (deploy/rollback.sh goes back one)
set -euo pipefail

ARCHIVE="${1:?usage: activate.sh <archive.tar.gz> <label>}"
LABEL="${2:-manual}"
BASE=/var/www/cng
RELEASE="$BASE/releases/$(date +%Y%m%d%H%M%S)-${LABEL:0:12}"

mkdir -p "$RELEASE"
tar -xzf "$ARCHIVE" -C "$RELEASE"
rm -f "$ARCHIVE"
cd "$RELEASE"

ln -sfn "$BASE/shared/.env" .env
rm -rf storage && ln -sfn "$BASE/shared/storage" storage

env_value() { grep -E "^$1=" "$BASE/shared/.env" | tail -n1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'; }

# Phone (web push) notification keys: created once, then kept.
if [ -z "$(env_value VAPID_PUBLIC_KEY)" ]; then
  php artisan webpush:vapid --force >/dev/null && echo "Created phone notification keys."
fi

FIRST=0
if ! php artisan migrate:status >/dev/null 2>&1; then FIRST=1; fi

if [ "$FIRST" = 0 ]; then "$RELEASE/deploy/backup.sh" "before-$(basename "$RELEASE")"; fi
php artisan migrate --force

if [ "$FIRST" = 1 ] || ! php artisan tinker --execute='echo \App\Domain\Members\Member::query()->whereKey((int) config("cng.root_member_id"))->exists() ? "yes" : "no";' 2>/dev/null | grep -q yes; then
  echo "First install: creating the Owner, root member 3333 and comp plan v30."
  php artisan cng:install --print-link
fi

php artisan storage:link >/dev/null 2>&1 || true
php artisan optimize

ln -sfn "$RELEASE" "$BASE/current.tmp" && mv -Tf "$BASE/current.tmp" "$BASE/current"
sudo /usr/bin/systemctl reload php8.4-fpm
php "$BASE/current/artisan" horizon:terminate || true   # Supervisor starts workers on the new code
sudo /usr/bin/supervisorctl restart 'cng-horizon:*' >/dev/null 2>&1 || true

for _ in 1 2 3 4 5; do
  if curl -fsS -k --resolve "$(env_value APP_URL | sed 's#https://##'):443:127.0.0.1" "$(env_value APP_URL)/health" >/dev/null; then
    echo "Release $(basename "$RELEASE") is live and healthy."
    ls -1dt "$BASE"/releases/* | tail -n +6 | xargs -r rm -rf
    exit 0
  fi
  sleep 3
done

echo "Health check failed. Rolling back."
"$RELEASE/deploy/rollback.sh" || true
exit 1
