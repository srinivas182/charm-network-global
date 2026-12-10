#!/usr/bin/env bash
# Database backup taken by deploy.sh before every migration (and usable on its own).
# A managed database's own point-in-time recovery (AWS RDS / DigitalOcean) stays the main
# safety net; this dump is the quick "undo" for a single release.
#
# Usage: deploy/backup.sh [label]       (reads DB_* from /var/www/cng/shared/.env)
set -euo pipefail

BASE=/var/www/cng
LABEL="${1:-manual}"
DIR="$BASE/backups"
mkdir -p "$DIR" && chmod 700 "$DIR"

env_value() { grep -E "^$1=" "$BASE/shared/.env" | tail -n1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'; }

DB_HOST="$(env_value DB_HOST)"; DB_PORT="$(env_value DB_PORT)"; DB_DATABASE="$(env_value DB_DATABASE)"
DB_USERNAME="$(env_value DB_USERNAME)"; DB_PASSWORD="$(env_value DB_PASSWORD)"
FILE="$DIR/$(date +%Y%m%d%H%M%S)-$LABEL.sql.gz"

MYSQL_PWD="$DB_PASSWORD" mysqldump --single-transaction --quick --routines --triggers --no-tablespaces \
  -h "$DB_HOST" -P "${DB_PORT:-3306}" -u "$DB_USERNAME" "$DB_DATABASE" | gzip -9 > "$FILE"
chmod 600 "$FILE"
echo "Backup written: $FILE ($(du -h "$FILE" | cut -f1))"

# Keep the last 14 dumps on the server; older ones live in the provider's snapshots.
ls -1t "$DIR"/*.sql.gz | tail -n +15 | xargs -r rm -f
