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
 |    shared/storage/         logs, cache, sessions, stored images (kept across releases)     |
 +-----------------------------------------------------------------------------+
                                   ^
                                   | Pixelforge webhooks: POST /webhooks/pixelforge (HMAC signed)
```

| Piece | Choice | Why |
|---|---|---|
| Domain | `promptedit.sonuyadav.in`, an A record created with the Cloudflare API, **DNS only** (grey cloud) | Caddy completes the Let's Encrypt challenge itself and renews automatically |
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
2. **Build** job (no secrets): `npm ci && npm run build`, then `composer install --no-dev --optimize-autoloader`,
   package a tarball (no tests, no `.git`, no `node_modules`, no `.env`, no storage) and upload it as an artifact.
3. **Deploy** job (a separate job: no checkout, no package installs, so no third-party install script ever runs
   next to the SSH key): download the artifact and upload it over SSH to `releases/<run number>-<commit sha>/`.
4. **Release** with `deploy/release.sh` on the server: link `shared/.env` and `shared/storage`, then
   `php artisan migrate --force` and `php artisan optimize` (a failure here leaves the old release serving), then
   switch `current` with an atomic `mv -T`, restart the app server, queue worker and scheduler, check that both
   workers are `RUNNING` and that `/health` (database, cache and storage) answers within 15 tries.
   **Any failure after the switch, including a failed restart, switches back to the previous release** (an `ERR`
   trap) and fails the workflow. Healthy releases are recorded in `releases.log`; old ones are pruned (5 kept).
5. **Smoke test** over the public internet: `https://promptedit.sonuyadav.in/health`. If it fails, the workflow
   runs `rollback.sh` too.

All actions are pinned to commit SHAs, secrets reach steps only through `env`, the key file is deleted at the end,
and the deploy key is `restrict`ed in `authorized_keys` (no port forwarding, no terminal).

Deploys never run in parallel (`concurrency: deploy-production`). GitHub shows each one under the
**production** environment with its URL.

Repository secrets used by the workflow: `DEPLOY_HOST`, `DEPLOY_USER`, `DEPLOY_SSH_KEY`, `DEPLOY_KNOWN_HOSTS`.

### Rollback

```bash
ssh promptedit@<server> 'bash /var/www/promptedit/current/deploy/rollback.sh'          # previous healthy release
ssh promptedit@<server> 'bash /var/www/promptedit/current/deploy/rollback.sh <release>' # a specific one
```

The order comes from `releases.log`, so rolling back twice keeps going back. Migrations are not reversed by a rollback, so migrations are written to be backward compatible (add columns,
don't rename or drop in the same release).

## Production configuration

`shared/.env` on the server (see `.env.example` for every key):

- `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://promptedit.sonuyadav.in`, `SESSION_SECURE_COOKIE=true`
- `DB_*` for the `promptedit` database
- `QUEUE_CONNECTION=database`, `CACHE_STORE=database`, `SESSION_DRIVER=database`
- `LOG_CHANNEL=daily` (14 days)
- `MAIL_MAILER=ses` with a send-only Amazon SES key (region us-east-2). Verification and password reset emails come from
  **`no-reply@mail.shopiagents.com`** ("Pixelforge Studio"), a sending domain that is already verified in SES with
  SPF and DKIM; this demo borrows it for now. The sign-up, verification and password reset pages say so, and tell
  people to check spam.
- `PASSKEYS_USER_HANDLE_SECRET`: its own secret, so rotating `APP_KEY` does not break passkeys
- `PIXELFORGE_API_KEY` and `PIXELFORGE_WEBHOOK_SECRET` of the **production** Pixelforge key. Local development
  uses a different key, so production's `GET /v1/usage` only contains production generations and the admin
  report can reconcile them exactly.
- The Pixelforge webhook URL for the production key: `https://promptedit.sonuyadav.in/webhooks/pixelforge`

Laravel trusts `X-Forwarded-*` only from `127.0.0.1` (the local Caddy), so URLs and secure cookies are correct
behind the proxy.

## Security and abuse protection

| Layer | What is in place |
|---|---|
| Passwords | 12 to 128 characters, upper and lower case and a number (symbols optional, so browser generated passwords work), and in production not found in known breaches (Have I Been Pwned, k-anonymity). A live checklist on sign up, reset and change password. Two-factor authentication and passkeys available in Settings |
| Login | 5 attempts per minute per email and IP, then locked out (Fortify) |
| Email | Sign up requires a verified email before generating; verification and reset links are signed and expire; resend limited to 6 per minute |
| Sign up and password reset | 5 sign ups and 5 reset emails per hour per IP (`ThrottleAuthForms`); "forgot password" gives the same answer for unknown emails, so it cannot reveal who has an account |
| App endpoints | Per user: 10 generations per minute and 60 per hour, 120 estimates per minute, 20 "Check now" per minute, 5 credit purchases per minute; 240 requests per minute overall; webhooks 600 per minute per IP |
| Provider quota | Pixelforge allows 60 requests a minute and 500 generations a day for the whole account. The app keeps its own budget for all users together: 50 requests a minute (background checks 25, so submits always have room), 400 generations a day, and 30 per user per day; "Check now" never calls Pixelforge for finished images; fake credit balances are capped at $50 |
| Webhooks | HMAC-SHA256 over the raw body, constant-time compare, 5 minute replay window, outside the session and CSRF stack |
| Headers | HSTS, `X-Frame-Options: DENY`, `nosniff`, `Referrer-Policy`, `Permissions-Policy`, `Cross-Origin-Opener-Policy`, CSP `frame-ancestors 'none'; base-uri 'self'; object-src 'none'; form-action 'self'` |
| Hosts and proxies | Only the exact `APP_URL` host is accepted, no subdomains (no Host header injection in reset links); `X-Forwarded-*` trusted from 127.0.0.1 only |
| Sessions | Encrypted (`SESSION_ENCRYPT=true`), `Secure` and `HttpOnly` cookies, stored in the database, CSRF on every form |
| Secrets | Only in `shared/.env` (mode 600) and GitHub encrypted secrets; never in git or logs; the access log drops auth and cookie headers |
| Dependencies | `composer audit` and `npm audit` in CI on every pull request and deploy; Dependabot for Composer, npm and GitHub Actions; actions pinned to commit SHAs |
| Server | Own user, database and processes; the web process (systemd) also has `MemoryMax`, `NoNewPrivileges`, `ProtectSystem` and `PrivateTmp` (the queue worker and scheduler run under Supervisor as the same unprivileged user, without those extra limits); sudo limited to restarting its own services; SSH keys only, deploy key restricted; firewall open on 22, 80 and 443 only |
| Uploads | PNG, JPEG or WebP only (extension and detected type), 5 MB, 64 to 4,096 px, header checked before decoding, re-encoded with GD (metadata and hidden content removed), random names, owner-only use, 10 a minute and 30 a day per user, unused ones deleted after a day; stored in a dedicated R2 bucket whose token can only write to it and only from this server's IPv4 and IPv6 addresses |
| Accounts | "Delete account" anonymises: personal data, passkeys, prompts and images go, money records stay (so reconciliation keeps matching) and the same email gets no second welcome credit |

## Uploaded images: Cloudflare R2

Reference images users upload are stored in a dedicated R2 bucket, **`pixelforge-studio-uploads`**, and served
from **`https://promptedit-uploads.sonuyadav.in`** (an R2 custom domain on the same Cloudflare zone, created with
Wrangler). The app writes through the S3 API (`league/flysystem-aws-s3-v3`, disk `r2` in `config/filesystems.php`)
with an R2 API token that has **Object Read & Write on this bucket only** and is **limited to the server's IPv4 and IPv6 addresses** (the server sends outgoing traffic over IPv6, so both are listed).
Settings in `shared/.env`: `REFERENCE_UPLOADS_DISK=r2`, `R2_ACCESS_KEY_ID`, `R2_SECRET_ACCESS_KEY`, `R2_ENDPOINT`,
`R2_BUCKET`, `R2_PUBLIC_URL`. How uploads are validated: `HOW_IT_WORKS.md` section 14.

## Backups and monitoring

- **Backups**: `deploy/server/backup.sh` runs nightly at 02:15 UTC (`pg_dump` custom format), checks that the dump
  can be read with `pg_restore --list` (a format check, not a full test restore), keeps 14 days, on the same server.
  Restore: `pg_restore --clean -d promptedit <file>`. X  "What I would do next".
- **Uptime**: `.github/workflows/uptime.yml` checks `/health` (database, cache, storage), the login page and the TLS certificate (at least 14 days
  left) every 30 minutes; GitHub emails on failure.
- **Self-healing**: systemd restarts the app server if it crashes, Supervisor restarts the workers, a deploy that
  fails after the switch (restart, workers, health check or public smoke test) rolls back by itself. The poller
  re-queues submit jobs that were lost and skips generations that keep failing to poll.
- **Logs**: a dedicated **Pixelforge log** (`storage/logs/pixelforge-YYYY-MM-DD.log`, JSON lines, 30 days) with one entry per
  API call (endpoint, status, duration, rate limit left, error code), submit retry, webhook (event id, type, result:
  applied, duplicate or unknown), status change and charge (tokens, provider cost, charge, hold), plus rejected
  webhook signatures. Every request gets an id (`X-Request-Id` header), which Laravel Context adds to every log
  line and carries into the queued jobs the request starts. Secrets are never logged. Also: Laravel daily logs
  (14 days), Caddy JSON access log (rotated), `journalctl -u promptedit`.
  Example: `jq -c 'select(.message=="generation.charged")' storage/logs/pixelforge-*.log`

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
