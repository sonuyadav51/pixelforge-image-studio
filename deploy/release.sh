#!/usr/bin/env bash
# Runs ON THE SERVER as the "promptedit" user, called by .github/workflows/deploy.yml.
#
#   release.sh <release-id>
#
# The new release is already unpacked in /var/www/promptedit/releases/<release-id>.
# Steps: link shared files -> migrate -> cache config -> switch the "current" symlink
# atomically -> restart this app's own processes -> check workers and /health -> on ANY failure
# after the switch, switch back to the previous release. Nothing else on the server is touched.
set -euo pipefail

APP=/var/www/promptedit
RELEASE_ID="$1"
RELEASE="$APP/releases/$RELEASE_ID"
KEEP=5
HEALTH_URL="http://127.0.0.1:8091/health"
HOST_HEADER="Host: promptedit.sonuyadav.in"

log() { echo "[release $RELEASE_ID] $*"; }

[ -d "$RELEASE" ] || { echo "No release at $RELEASE" >&2; exit 1; }
PREVIOUS=$(readlink -f "$APP/current" 2>/dev/null || true)

restart() {
    sudo -n /usr/bin/systemctl restart promptedit
    sudo -n /usr/bin/supervisorctl restart promptedit-queue promptedit-scheduler >/dev/null
}

switch_to() {
    ln -sfn "$1" "$APP/current.next"
    mv -T "$APP/current.next" "$APP/current"
}

rollback() {
    local code=$?
    trap - ERR
    log "Failed after the switch (exit $code)"
    if [ -n "$PREVIOUS" ] && [ -d "$PREVIOUS" ] && [ "$PREVIOUS" != "$RELEASE" ]; then
        log "Rolling back to $(basename "$PREVIOUS")"
        switch_to "$PREVIOUS"
        restart || true
    fi
    exit 1
}

log "Linking shared .env and storage"
rm -rf "$RELEASE/storage"
ln -sfn "$APP/shared/storage" "$RELEASE/storage"
ln -sfn "$APP/shared/.env" "$RELEASE/.env"

cd "$RELEASE"

# Before the switch: a failure here leaves the old release serving. Migrations must therefore be
# backward compatible with the old code (add columns, do not rename or drop in the same release).
log "Running migrations"
php artisan migrate --force --no-interaction

log "Caching config, routes, views and events"
php artisan optimize --no-interaction

# From here on, any failing command rolls back.
trap rollback ERR

log "Switching current -> $RELEASE_ID"
switch_to "$RELEASE"

log "Restarting app server, queue worker and scheduler"
restart

log "Checking the workers"
sleep 3
sudo -n /usr/bin/supervisorctl status promptedit-queue promptedit-scheduler | awk '{ if ($2 != "RUNNING") exit 1 }'

log "Health check (database, cache, storage)"
healthy=false
for attempt in $(seq 1 15); do
    if curl -fsS -o /dev/null --max-time 5 -H "$HOST_HEADER" "$HEALTH_URL"; then
        healthy=true
        break
    fi
    sleep 2
done
[ "$healthy" = true ]

trap - ERR
log "Healthy"
echo "$RELEASE_ID" >> "$APP/releases.log"

log "Removing old releases (keeping $KEEP)"
ls -1dt "$APP"/releases/*/ | tail -n +$((KEEP + 1)) | xargs -r rm -rf

log "Done"
