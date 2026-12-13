#!/usr/bin/env bash
# Runs ON THE SERVER as "promptedit": point "current" back at an earlier healthy release.
#   rollback.sh            -> the healthy release deployed before the current one
#   rollback.sh <release>  -> a specific release id
# The order comes from releases.log (each line = a release that passed its health check), so
# rolling back twice keeps going back instead of forward. Migrations are not reversed.
set -euo pipefail

APP=/var/www/promptedit
CURRENT=$(basename "$(readlink -f "$APP/current")")

if [ -n "${1:-}" ]; then
    TARGET="$1"
else
    # The last healthy release before CURRENT that still exists on disk.
    TARGET=$(awk -v current="$CURRENT" '$0 == current { exit } { print }' "$APP/releases.log" 2>/dev/null \
        | tac | while read -r id; do [ -d "$APP/releases/$id" ] && { echo "$id"; break; }; done)
fi

[ -n "$TARGET" ] && [ -d "$APP/releases/$TARGET" ] || { echo "No earlier healthy release to roll back to" >&2; exit 1; }

ln -sfn "$APP/releases/$TARGET" "$APP/current.next"
mv -T "$APP/current.next" "$APP/current"
sudo -n /usr/bin/systemctl restart promptedit
sudo -n /usr/bin/supervisorctl restart promptedit-queue promptedit-scheduler >/dev/null
echo "Rolled back from $CURRENT to $TARGET"
