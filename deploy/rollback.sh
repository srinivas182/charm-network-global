#!/usr/bin/env bash
# Point `current` back to the previous release. Database migrations are not
# rolled back automatically: every migration ships with a tested down() and is
# reversed deliberately with `php artisan migrate:rollback --step=N` if needed.
set -euo pipefail
BASE=/var/www/cng
PREVIOUS=$(ls -1dt "$BASE"/releases/* | sed -n 2p)
[ -n "$PREVIOUS" ] || { echo "No previous release."; exit 1; }
ln -sfn "$PREVIOUS" "$BASE/current.tmp" && mv -Tf "$BASE/current.tmp" "$BASE/current"
php "$BASE/current/artisan" horizon:terminate
sudo systemctl reload php8.4-fpm
echo "Rolled back to $(basename "$PREVIOUS")."
