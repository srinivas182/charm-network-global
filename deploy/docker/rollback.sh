#!/usr/bin/env bash
# Go back to the previous release's images:  /opt/cng/rollback.sh
# Database migrations are not reversed automatically; each has a tested down() for
# `./dc exec app php artisan migrate:rollback --step=N` when that is really needed.
set -euo pipefail
cd "$(dirname "$(readlink -f "$0")")"

CURRENT="$(grep -E '^CNG_TAG=' compose.env | cut -d= -f2-)"
PREVIOUS="$(awk -v cur="$CURRENT" '$2 != cur {p=$2} END {print p}' releases.log 2>/dev/null)"
[ -n "$PREVIOUS" ] || { echo "No previous release."; exit 1; }

sed -i "s/^CNG_TAG=.*/CNG_TAG=$PREVIOUS/" compose.env
./dc up -d --remove-orphans
echo "$(date -u +%FT%TZ) $PREVIOUS rollback" >> releases.log
echo "Rolled back to $PREVIOUS."
