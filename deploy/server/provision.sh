#!/usr/bin/env bash
# One-time server setup for this app, as it was done (run by an admin with sudo).
# Kept in the repo so the setup is reviewable and repeatable. Not run by CI.
set -euo pipefail

# 1. A dedicated system user: owns the code, runs the PHP server and the workers.
sudo useradd --system --create-home --home-dir /home/promptedit --shell /bin/bash promptedit
sudo mkdir -p /var/www/promptedit/releases \
    /var/www/promptedit/shared/storage/{app/public,framework/{cache/data,sessions,views},logs}
sudo chown -R promptedit:promptedit /var/www/promptedit
sudo chmod 750 /var/www/promptedit

# 2. Its own Postgres role and database on the existing PostgreSQL 16 cluster.
DBPASS=$(openssl rand -hex 24)
sudo -u postgres psql -v ON_ERROR_STOP=1 \
    -c "CREATE ROLE promptedit LOGIN PASSWORD '$DBPASS'" \
    -c "CREATE DATABASE promptedit OWNER promptedit"
echo "$DBPASS" | sudo tee /root/promptedit-db-password >/dev/null
sudo chmod 600 /root/promptedit-db-password

# 3. Production .env in shared/ (mode 600, never in git). See .env.example for the keys:
#    APP_ENV=production, APP_DEBUG=false, APP_URL, DB_*, QUEUE/SESSION/CACHE=database,
#    PIXELFORGE_API_KEY and PIXELFORGE_WEBHOOK_SECRET of the production Pixelforge key.

# 4. Services: the app's PHP server (systemd) and its queue worker + scheduler (Supervisor).
sudo cp deploy/server/promptedit.service /etc/systemd/system/promptedit.service
sudo cp deploy/server/supervisor-promptedit.conf /etc/supervisor/conf.d/promptedit.conf
sudo systemctl daemon-reload && sudo systemctl enable promptedit
sudo supervisorctl reread && sudo supervisorctl update

# 5. The deploy user may restart only its own services.
sudo install -m 440 deploy/server/sudoers-promptedit /etc/sudoers.d/promptedit
sudo visudo -cf /etc/sudoers.d/promptedit

# 6. SSH: allow the user (key only) and add the GitHub Actions deploy public key.
#    AllowUsers in /etc/ssh/sshd_config.d/*.conf gets "promptedit"; then: sudo sshd -t && sudo systemctl reload ssh
#    sudo -u promptedit tee -a /home/promptedit/.ssh/authorized_keys < deploy-key.pub

# 7. Web: append deploy/server/Caddyfile.site to /etc/caddy/Caddyfile, then
#    sudo frankenphp validate --config /etc/caddy/Caddyfile && sudo systemctl reload frankenphp

# 8. Nightly backups: ~/.pgpass (mode 600) for the promptedit role, then the user's crontab:
#    15 2 * * * /var/www/promptedit/current/deploy/server/backup.sh >> /var/www/promptedit/shared/storage/logs/backup.log 2>&1

# 9. DNS: Cloudflare, zone sonuyadav.in, A record "promptedit" -> server IPv4, DNS only (grey cloud),
#    so Caddy can complete the Let's Encrypt HTTP challenge itself.
