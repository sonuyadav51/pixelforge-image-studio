#!/usr/bin/env bash
# Runs ON THE SERVER as "promptedit": point "current" back at the previous release.
#   rollback.sh            -> the release before the current one
#   rollback.sh <release>  -> a specific release id
# Note: database migrations are not reversed; migrations are written to be backward compatible.
set -euo pipefail

APP=/var/www/promptedit
CURRENT=$(basename "$(readlink -f "$APP/current")")
TARGET="${1:-$(ls -1t "$APP/releases" | grep -vx "$CURRENT" | head -n 1)}"

[ -d "$APP/releases/$TARGET" ] || { echo "No release $TARGET" >&2; exit 1; }

ln -sfn "$APP/releases/$TARGET" "$APP/current.next"
mv -T "$APP/current.next" "$APP/current"
sudo -n /usr/bin/systemctl restart promptedit
sudo -n /usr/bin/supervisorctl restart promptedit-queue promptedit-scheduler >/dev/null
echo "Rolled back from $CURRENT to $TARGET"
