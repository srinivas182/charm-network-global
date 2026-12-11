#!/usr/bin/env bash
# Switch the server to a new release (run by the "Deploy" workflow as the deploy user):
#   [REGISTRY_USER=<github user> (token on stdin)] [IMAGE=ghcr.io/<owner>/<repo>] /opt/cng/release.sh <tag>
#
#  1. pull the release's images (skipped with NO_PULL=1 when they were built on this machine)
#  2. start the database and Redis; first time only: phone-notification keys
#  3. back up the database (not on the first install), run pending migrations, create the Owner if missing
#  4. switch the app and web containers to the new images (a few seconds) and check /health;
#     if the check fails, go back to the previous images
#  5. then let Horizon finish its running jobs and switch Horizon and the scheduler
set -euo pipefail
cd "$(dirname "$(readlink -f "$0")")"

TAG="${1:?usage: release.sh <tag>}"
[[ "$TAG" =~ ^[A-Za-z0-9._-]+$ ]] || { echo "Unusual tag: $TAG"; exit 1; }

set_setting() { # set_setting FILE KEY VALUE
  if grep -qE "^$2=" "$1"; then sed -i "s#^$2=.*#$2=$3#" "$1"; else echo "$2=$3" >> "$1"; fi
}
app_value() { grep -E "^$1=" app.env | tail -n1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'; }

[ -n "${IMAGE:-}" ] && set_setting compose.env IMAGE "$IMAGE"
PREVIOUS="$(grep -E '^CNG_TAG=' compose.env | cut -d= -f2-)"
NEW=(env CNG_TAG="$TAG" ./dc)

echo "==> Images $TAG"
if [ "${NO_PULL:-0}" != 1 ]; then
  if [ -n "${REGISTRY_USER:-}" ]; then
    IFS= read -r TOKEN
    printf '%s' "$TOKEN" | docker login ghcr.io -u "$REGISTRY_USER" --password-stdin >/dev/null
    trap 'docker logout ghcr.io >/dev/null 2>&1 || true' EXIT
  fi
  "${NEW[@]}" pull --quiet app web
  "${NEW[@]}" pull --quiet mysql redis
fi

echo "==> Database and Redis"
./dc up -d --wait mysql redis

if [ -z "$(app_value VAPID_PUBLIC_KEY)" ]; then
  KEYS="$("${NEW[@]}" run --rm --no-deps -T app php artisan webpush:vapid --show)"
  PUB="$(printf '%s\n' "$KEYS" | sed -n 's/.*VAPID_PUBLIC_KEY=\([A-Za-z0-9_-]*\).*/\1/p')"
  PRIV="$(printf '%s\n' "$KEYS" | sed -n 's/.*VAPID_PRIVATE_KEY=\([A-Za-z0-9_-]*\).*/\1/p')"
  [ -n "$PUB" ] && [ -n "$PRIV" ] || { echo "Could not create phone notification keys."; exit 1; }
  set_setting app.env VAPID_PUBLIC_KEY "$PUB"
  set_setting app.env VAPID_PRIVATE_KEY "$PRIV"
  echo "Created phone notification keys."
fi

# Pre-launch test mode (every SMS code is 123456) while no Twilio keys are in the server settings.
if ! grep -qE '^CNG_TEST_SIGN_IN=' app.env; then
  if [ -z "$(app_value TWILIO_ACCOUNT_SID)" ]; then set_setting app.env CNG_TEST_SIGN_IN true; else set_setting app.env CNG_TEST_SIGN_IN false; fi
fi
if [ "$(app_value CNG_TEST_SIGN_IN)" = true ]; then
  echo "Test mode is on: every sign-in code is 123456 (add the Twilio secrets and run Deploy with provision to turn it off)."
fi

FIRST=0
"${NEW[@]}" run --rm --no-deps -T app php artisan migrate:status >/dev/null 2>&1 || FIRST=1
if [ "$FIRST" = 0 ]; then ./backup.sh "before-$TAG"; fi

echo "==> Migrations"
"${NEW[@]}" run --rm --no-deps -T app php artisan migrate --force
# First install only: the Owner, root member 3333 and comp plan v30 (prints the one-time password link).
"${NEW[@]}" run --rm --no-deps -T app php artisan cng:install --if-missing --print-link

echo "==> Switching to $TAG"
set_setting compose.env CNG_TAG "$TAG"
./dc up -d --no-deps app web

DOMAIN="$(grep -E '^DOMAIN=' compose.env | cut -d= -f2-)"
for _ in $(seq 1 20); do
  if curl -fsS -k --max-time 5 --resolve "$DOMAIN:443:127.0.0.1" "https://$DOMAIN/health" >/dev/null 2>&1; then
    echo "==> Queue workers and scheduler"
    ./dc exec -T horizon php artisan horizon:terminate >/dev/null 2>&1 || true
    ./dc up -d --no-deps horizon scheduler
    ./dc up -d --remove-orphans
    echo "$(date -u +%FT%TZ) $TAG live" >> releases.log
    echo "Release $TAG is live and healthy."
    docker image prune -af --filter "until=336h" >/dev/null 2>&1 || true   # unused images older than 14 days
    exit 0
  fi
  sleep 3
done

echo "Health check failed. Recent app log:"
./dc logs --tail 40 app web || true
if [ -n "$PREVIOUS" ] && [ "$PREVIOUS" != none ] && [ "$PREVIOUS" != "$TAG" ]; then
  echo "Going back to $PREVIOUS."
  set_setting compose.env CNG_TAG "$PREVIOUS"
  ./dc up -d --no-deps app web
fi
exit 1
