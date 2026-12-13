#!/usr/bin/env bash
# Removes this app from the server completely (after the assessment). Run by an admin with sudo.
set -euo pipefail

sudo supervisorctl stop promptedit-queue promptedit-scheduler || true
sudo rm -f /etc/supervisor/conf.d/promptedit.conf && sudo supervisorctl reread && sudo supervisorctl update
sudo systemctl disable --now promptedit || true
sudo rm -f /etc/systemd/system/promptedit.service && sudo systemctl daemon-reload
sudo rm -f /etc/sudoers.d/promptedit

# Remove the promptedit.sonuyadav.in block from /etc/caddy/Caddyfile by hand, then:
#   sudo frankenphp validate --config /etc/caddy/Caddyfile && sudo systemctl reload frankenphp
# Remove "promptedit" from AllowUsers in /etc/ssh/sshd_config.d/*.conf, then: sudo sshd -t && sudo systemctl reload ssh

sudo -u postgres psql -c "DROP DATABASE IF EXISTS promptedit" -c "DROP ROLE IF EXISTS promptedit"
sudo rm -f /root/promptedit-db-password
sudo rm -rf /var/www/promptedit /var/log/caddy/promptedit.access.log* /var/log/supervisor/promptedit-*.log
sudo userdel -r promptedit || true

# Cloudflare R2 (uploaded reference images), from a machine logged in with Wrangler:
#   remove the domain, empty the bucket, delete the bucket:
#   npx wrangler r2 bucket domain remove pixelforge-studio-uploads --domain promptedit-uploads.sonuyadav.in
#   (empty the bucket in the dashboard or with an S3 client), then: npx wrangler r2 bucket delete pixelforge-studio-uploads
#   and delete the R2 API token "pixelforge-studio-uploads" in the dashboard (R2, Manage API tokens).
# Finally: delete the Cloudflare DNS record "promptedit", the GitHub deploy secrets,
# and revoke the production Pixelforge API key.
echo "promptedit removed from this server."
