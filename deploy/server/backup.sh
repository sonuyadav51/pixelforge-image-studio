#!/usr/bin/env bash
# Nightly database backup, run by the "promptedit" user's crontab:
#   15 2 * * * /var/www/promptedit/current/deploy/server/backup.sh
# Credentials come from ~/.pgpass (mode 600). Keeps 14 days of compressed dumps.
set -euo pipefail

DIR=/var/www/promptedit/backups
mkdir -p "$DIR"
chmod 700 "$DIR"
cd "$DIR"

FILE="$DIR/promptedit-$(date -u +%Y-%m-%dT%H%M%SZ).dump"
pg_dump --host=127.0.0.1 --username=promptedit --format=custom --no-owner promptedit > "$FILE.partial"
mv "$FILE.partial" "$FILE"

# Prove the dump is readable before deleting older ones.
pg_restore --list "$FILE" > /dev/null

find "$DIR" -name 'promptedit-*.dump' -mtime +14 -delete
echo "Backup written: $FILE ($(du -h "$FILE" | cut -f1))"
