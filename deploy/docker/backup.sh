#!/usr/bin/env bash
# Database backup: before every release (release.sh) and nightly (cron). Keeps the last 14 dumps in
# /opt/cng/backups; DigitalOcean droplet backups are the off-server copy.
#   /opt/cng/backup.sh [label]
# Restore:  gunzip -c backups/<file>.sql.gz | ./dc exec -T mysql sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" mysql -u cng cng'
set -euo pipefail
cd "$(dirname "$(readlink -f "$0")")"

LABEL="${1:-manual}"
mkdir -p backups && chmod 700 backups
FILE="backups/$(date +%Y%m%d%H%M%S)-$LABEL.sql.gz"

# shellcheck disable=SC2016  # expanded inside the mysql container
./dc exec -T mysql sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" mysqldump --single-transaction --quick --routines --triggers --no-tablespaces -u "$MYSQL_USER" "$MYSQL_DATABASE"' \
  | gzip -9 > "$FILE"
chmod 600 "$FILE"
echo "Backup written: $FILE ($(du -h "$FILE" | cut -f1))"

ls -1t backups/*.sql.gz | tail -n +15 | xargs -r rm -f
