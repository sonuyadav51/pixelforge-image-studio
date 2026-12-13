# Deployment

**Live:** https://promptedit.sonuyadav.in

The app runs on my own server, under my own domain, with continuous deployment from GitHub. It shares a
VPS with other services, so everything is isolated: its own Linux user, its own PHP server process, its own
database and its own workers. Restarting or deploying it never touches anything else on the box, and it can
be removed completely with one script.

## Architecture

```
                       Cloudflare DNS (sonuyadav.in zone)
                       A  promptedit -> VPS, DNS only
                                   |
                                   v
 +---------------------------- VPS (Ubuntu 24.04) ----------------------------+
 |                                                                             |
 |  Caddy (inside the server's main FrankenPHP)   :443, TLS by Let's Encrypt  |
 |    promptedit.sonuyadav.in  -> reverse_proxy 127.0.0.1:8091                 |
 |    (other sites on the server: untouched)                                   |
 |                                   |                                         |
 |                                   v                                         |
 |  promptedit.service (systemd, user "promptedit")                            |
 |    FrankenPHP php-server, 127.0.0.1:8091, root = current/public             |
 |    MemoryMax=512M, NoNewPrivileges, ProtectSystem, PrivateTmp               |
 |                                                                             |
 |  Supervisor (user "promptedit")                                             |
 |    promptedit-queue      php artisan queue:work      submits to Pixelforge  |
 |    promptedit-scheduler  php artisan schedule:work   pixelforge:poll / min  |
 |                                                                             |
 |  PostgreSQL 16 (shared cluster)  database "promptedit", role "promptedit"   |
 |                                                                             |
 |  /var/www/promptedit                                                        |
 |    releases/<run>-<sha>/   one folder per deploy, last 5 kept               |
 |    current -> releases/... atomic symlink switch                            |
 |    shared/.env             production secrets, mode 600, never in git       |
 |    shared/storage/         logs, cache, sessions (kept across releases)     |
 +-----------------------------------------------------------------------------+
                                   ^
                                   | Pixelforge webhooks: POST /webhooks/pixelforge (HMAC signed)
```

| Piece | Choice | Why |
|---|---|---|
| Domain | `promptedit.sonuyadav.in`, Cloudflare DNS, **DNS only** (grey cloud) | Caddy completes the Let's Encrypt challenge itself and renews automatically |
| TLS and routing | The server's existing Caddy, one site block (`deploy/server/Caddyfile.site`) | Reuses the hardened setup (HSTS, nosniff, referrer policy, dotfiles blocked, rotated JSON access logs without auth or cookie headers) |
| PHP server | A **separate** FrankenPHP process for this app on localhost (`deploy/server/promptedit.service`) | Own user, own memory limit, restarted on every deploy without reloading the other sites |
| Queue and scheduler | Supervisor programs (`deploy/server/supervisor-promptedit.conf`) | Restarted automatically if they crash; the scheduler runs the lost-webhook poller every minute |
| Database | Own role and database on the shared PostgreSQL 16 | Separate credentials; dropping it cannot affect other databases |
| Queue, cache, sessions | Database drivers | No extra services needed for this size |
| Permissions | `deploy/server/sudoers-promptedit`: the deploy user may only restart its own service and workers | A leaked deploy key cannot touch the rest of the server |
| SSH | Key only, user added to `AllowUsers`, dedicated deploy key for GitHub Actions, host key pinned in the workflow | No passwords, no trust-on-first-use in CI |

## Continuous deployment

`.github/workflows/deploy.yml`, on every push to `main`:

1. **CI** (`ci.yml`, the same checks that run on every pull request): Pint, PHPStan level 7, all Pest tests,
   frontend format, lint and type check, build, no em or en dashes. Deploy only starts if all of it passes.
2. **Build** on the runner: `npm ci && npm run build`, then `composer install --no-dev --optimize-autoloader`.
3. **Package** a tarball (no tests, no `.git`, no `node_modules`, no `.env`, no storage).
4. **Upload** over SSH to `releases/<run number>-<commit sha>/`.
5. **Release** with `deploy/release.sh` on the server:
   link `shared/.env` and `shared/storage` → `php artisan migrate --force` → `php artisan optimize` →
   switch `current` with an atomic `mv -T` → restart the app server, queue worker and scheduler →
   health check `/up` (15 tries). **If the health check fails, it switches back to the previous release by itself**
   and the workflow fails. Old releases are pruned (5 kept).
6. **Smoke test** over the public internet: `https://promptedit.sonuyadav.in/up`.

Deploys never run in parallel (`concurrency: deploy-production`). GitHub shows each one under the
**production** environment with its URL.

Repository secrets used by the workflow: `DEPLOY_HOST`, `DEPLOY_USER`, `DEPLOY_SSH_KEY`, `DEPLOY_KNOWN_HOSTS`.

### Rollback

```bash
ssh promptedit@<server> 'bash /var/www/promptedit/current/deploy/rollback.sh'          # previous release
ssh promptedit@<server> 'bash /var/www/promptedit/current/deploy/rollback.sh <release>' # a specific one
```

Migrations are not reversed by a rollback, so migrations are written to be backward compatible (add columns,
don't rename or drop in the same release).

## Production configuration

`shared/.env` on the server (see `.env.example` for every key):

- `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://promptedit.sonuyadav.in`, `SESSION_SECURE_COOKIE=true`
- `DB_*` for the `promptedit` database
- `QUEUE_CONNECTION=database`, `CACHE_STORE=database`, `SESSION_DRIVER=database`
- `LOG_CHANNEL=daily` (14 days)
- `PIXELFORGE_API_KEY` and `PIXELFORGE_WEBHOOK_SECRET` of the **production** Pixelforge key. Local development
  uses a different key, so production's `GET /v1/usage` only contains production generations and the admin
  report can reconcile them exactly.
- The Pixelforge webhook URL for the production key: `https://promptedit.sonuyadav.in/webhooks/pixelforge`

Laravel trusts `X-Forwarded-*` only from `127.0.0.1` (the local Caddy), so URLs and secure cookies are correct
behind the proxy.

## Operating it

| Task | Command (on the server) |
|---|---|
| App server status and logs | `systemctl status promptedit`, `journalctl -u promptedit -f` |
| Workers | `sudo supervisorctl status promptedit-queue promptedit-scheduler` |
| Laravel log | `tail -f /var/www/promptedit/shared/storage/logs/laravel-$(date +%F).log` |
| Access log | `/var/log/caddy/promptedit.access.log` |
| Check costs against Pixelforge | `cd /var/www/promptedit/current && php artisan pixelforge:reconcile` |
| End-to-end check | `php artisan pixelforge:chaos <email>` |
| Make a user admin | `php artisan app:make-admin <email>` |

## Setup and removal

- `deploy/server/provision.sh`: the one-time setup, step by step, exactly as it was done.
- `deploy/server/teardown.sh`: removes everything (services, Supervisor programs, sudo rule, Caddy block,
  SSH access, database, files, user). This deployment is temporary and will be removed after the assessment.
