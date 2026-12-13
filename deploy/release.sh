#!/usr/bin/env bash
# Runs ON THE SERVER as the "promptedit" user, called by .github/workflows/deploy.yml.
#
#   release.sh <release-id>
#
# The new release is already unpacked in /var/www/promptedit/releases/<release-id>.
# Steps: link shared files -> migrate -> cache config -> switch the "current" symlink
# atomically -> restart this app's own processes -> health check -> roll back on failure.
# Only this app's processes are restarted; nothing else on the server is touched.
set -euo pipefail

APP=/var/www/promptedit
RELEASE_ID="$1"
RELEASE="$APP/releases/$RELEASE_ID"
KEEP=5
HEALTH_URL="http://127.0.0.1:8091/up"

log() { echo "[release $RELEASE_ID] $*"; }

[ -d "$RELEASE" ] || { echo "No release at $RELEASE" >&2; exit 1; }
PREVIOUS=$(readlink -f "$APP/current" 2>/dev/null || true)

log "Linking shared .env and storage"
rm -rf "$RELEASE/storage"
ln -sfn "$APP/shared/storage" "$RELEASE/storage"
ln -sfn "$APP/shared/.env" "$RELEASE/.env"

cd "$RELEASE"

log "Running migrations"
php artisan migrate --force --no-interaction

log "Caching config, routes, views and events"
php artisan optimize --no-interaction

log "Switching current -> $RELEASE_ID"
ln -sfn "$RELEASE" "$APP/current.next"
mv -T "$APP/current.next" "$APP/current"

restart() {
    sudo -n /usr/bin/systemctl restart promptedit
    sudo -n /usr/bin/supervisorctl restart promptedit-queue promptedit-scheduler >/dev/null
}

log "Restarting app server, queue worker and scheduler"
restart

log "Health check"
for attempt in $(seq 1 15); do
    if curl -fsS -o /dev/null --max-time 5 -H "Host: promptedit.sonuyadav.in" "$HEALTH_URL"; then
        log "Healthy"
        break
    fi
    if [ "$attempt" = 15 ]; then
        log "Health check failed"
        if [ -n "$PREVIOUS" ] && [ -d "$PREVIOUS" ]; then
            log "Rolling back to $(basename "$PREVIOUS")"
            ln -sfn "$PREVIOUS" "$APP/current.next"
            mv -T "$APP/current.next" "$APP/current"
            restart
        fi
        exit 1
    fi
    sleep 2
done

log "Removing old releases (keeping $KEEP)"
ls -1dt "$APP"/releases/*/ | tail -n +$((KEEP + 1)) | xargs -r rm -rf

log "Done"
