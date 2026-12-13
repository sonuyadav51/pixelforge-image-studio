# Pixelforge Studio

A small image generation app built on **Pixelforge**, a simulated AI image API that behaves like a real
provider: asynchronous generations, per-token pricing that is only known when a generation finishes,
rate and concurrency limits, overloads, failures after acceptance, and webhooks that arrive twice or out
of order.

Users sign in, see what an image will cost before sending it, watch it go from queued to done, and pay
Pixelforge's exact cost plus 25%. Failed images are free. Every amount is recorded exactly and can be
checked against Pixelforge's own `GET /v1/usage`.

Built with **Laravel 13, Vue 3, Inertia 3**, Postgres, Pest.

- Live app: https://promptedit.sonuyadav.in
- Where and how it is deployed (own server, isolated, CI/CD with automatic rollback): [DEPLOY.md](DEPLOY.md)
- How each part works, in plain words: [HOW_IT_WORKS.md](HOW_IT_WORKS.md)
- How Claude Code is set up in this repo: [docs/claude-code.md](docs/claude-code.md)
- How it was tested and reviewed (automated tests, Claude Code with Playwright, my manual testing and code review): [docs/testing-and-review.md](docs/testing-and-review.md)

## What it does

| Feature | Where |
|---|---|
| Sign up with Terms of Service and Privacy Policy acceptance (pop-up, recorded), email verification, log in, password reset, two-factor authentication, passkeys (Laravel Fortify). Emails come from **no-reply@mail.shopiagents.com** (Amazon SES) | `/register`, `/login` |
| Generate: prompt, size, quality, up to 4 reference images (paste a link or **upload a file**, stored on Cloudflare R2 after validation and re-encoding), **live price range before you send**, a token breakdown and cheaper quality suggestions; repeated reference URLs are billed once | `/generate` |
| In-app image preview (large view, previous and next with arrow keys, download); images are copied to our own storage after success, so they never expire | `/generate`, `/history` |
| History: live status (sending, waiting to retry, queued, processing, succeeded, failed), estimated vs paid, image, token details | `/history` |
| Webhooks: signature check, dedupe by event id, out-of-order safe | `POST /webhooks/pixelforge` |
| Polling fallback when webhooks are lost | `pixelforge:poll`, every minute |
| Credit balance, fake "Buy credits", generating blocked when you cannot afford the maximum | sidebar |
| Admin report: charged, Pixelforge cost and profit per day and per user, **reconciled with `/v1/usage`** | `/admin/report` |

## Run it locally

Requirements: PHP 8.4+, Composer, Node 22+, Postgres (or SQLite).

```bash
composer setup                  # install, .env, key, migrate, build
php artisan db:seed             # demo user and admin, password "password"
composer run dev                # web server, queue worker, Vite
php artisan schedule:work       # polling fallback (separate terminal)
```

Set these in `.env` (use a **separate Pixelforge API key** for local and for production, as the
Pixelforge docs recommend: each key has its own webhook URL, secret and usage report):

```
PIXELFORGE_API_KEY=pf_...
PIXELFORGE_WEBHOOK_SECRET=whsec_...
```

Webhooks need a public URL. Start a tunnel (`cloudflared tunnel --url http://localhost:8000` or
`ngrok http 8000`) and set `https://<tunnel>/webhooks/pixelforge` as the local key's webhook URL in the
Pixelforge dashboard.

Seeded logins: `asksonuaa+demo@gmail.com` and `asksonuaa+admin@gmail.com` (admin), password `password`.
Make any registered user an admin with `php artisan app:make-admin you@example.com`.

## Tests

```bash
php artisan test --compact      # 158 tests
vendor/bin/phpstan              # static analysis, level 7
vendor/bin/pint --test          # code style
npm run check && npm run types:check
```

The tests that matter most:

- `tests/Unit/Pricing`: exact costs, including the docs' worked example (`$0.373875000`), the usage
  example (`0.169080000`), markup rounding, Unicode prompts, and a failure when a cost is not a whole
  nanodollar.
- `tests/Feature/Webhooks`: bad, missing, old and tampered signatures; the same event three times
  (charged once); two different "succeeded" events (charged once); processing after succeeded;
  failed then succeeded; failed is free and the hold is released; a webhook that beats the submit
  response; rates taken from the generation, not the price list; the database refusing a second
  charge even if the code tried.
- `tests/Feature/SubmitGenerationTest.php`: rate limits with `Retry-After`, overloads retried with the
  same Idempotency-Key, concurrency waits, content policy, daily limit, dropped connections, retry cap.
- `tests/Feature/PollStuckGenerationsTest.php`: a lost webhook still ends with the right cost.

Manual checks with Pixelforge's test keywords: `php artisan pixelforge:chaos <email>` sends `[succeed]`,
`[duplicate]`, `[fail]`, `[blocked]` and `[slow]` and checks every final state and that the balance moved
by exactly the sum of the charges. `php artisan pixelforge:reconcile` compares our costs with
`GET /v1/usage` day by day.

## Deployment

Runs on my own VPS at **https://promptedit.sonuyadav.in** (Cloudflare DNS, Caddy with automatic TLS), isolated from
the other services on the box: its own Linux user, FrankenPHP process, PostgreSQL database and Supervisor
workers. Every push to `main` runs the full CI and then deploys with GitHub Actions: build, upload a release,
migrate, switch the `current` symlink atomically, restart only this app, health check, and roll back by
itself if the check fails. Details, diagrams and the server config files: [DEPLOY.md](DEPLOY.md) and `deploy/`.

## Security

Production-level basics are in place: a strong password policy (12+ characters, mixed case and a number, symbols optional so browser
generated passwords work, breached passwords refused) with a live checklist, login lockout, rate limits on sign up, password reset and
every app endpoint, per-user daily caps that protect the shared Pixelforge quota, security headers,
trusted host and proxy settings, encrypted sessions, dependency audits in CI, nightly backups and an
uptime monitor, a shared Pixelforge request and daily budget for all users together, and anonymised
account deletion that keeps billing records. The full table is in [DEPLOY.md](DEPLOY.md#security-and-abuse-protection).

## Decisions

**Money is an integer number of nanodollars** (1 USD = 1,000,000,000) in `bigint` columns. Pixelforge
reports money with exactly 9 decimals, so a nanodollar is its smallest unit and our numbers can match
`/v1/usage` to the last digit. No floats anywhere: rate strings like `"12.50"` are parsed with
`brick/math`, and a cost that would not be a whole nanodollar throws instead of being rounded silently.
Cents would be badly wrong here: a typical image costs $0.01 to $0.37.

**Provider cost** = input text x rate + input image x rate + output x rate + reasoning x rate, using the
token `usage` of the finished generation and the **`rates` stored on that generation** (fixed when
Pixelforge created it). Today's price list is only used for estimates.

**User charge** = provider cost x 125 / 100, **rounded up to the next whole nanodollar**. That can leave a
quarter of a nanodollar; rounding up means we never undercharge, and the most a user overpays is
$0.000000001 per image. Display rounds to 4 decimals; hovering any amount shows the exact value.

**Estimates are a range.** Image and output tokens are exact up front. Text tokens are within 15% of
`ceil(characters / 4)` (Unicode characters, not bytes) and reasoning tokens are within a range per quality,
both known only at the end. The page shows "$min to $max, you pay the actual cost, never more than $max".
The estimate is computed on the server (one pricing implementation) and recomputed on submit.

**Balances work like a card payment.** On submit we **hold** the maximum estimate. On success we release
the hold and **charge** the actual cost; on failure we only release it. The ledger is append-only, and a
unique index on (generation, movement type) makes the database itself refuse a second charge. Generate is
blocked when the balance cannot cover the maximum. New users get $2 of free credit.

**One state machine** (`ApplyGenerationUpdate`) handles every update: webhooks, the submit response,
polling and the "Check now" button. Statuses have a rank (pending < queued < processing <
succeeded/failed) and only move forward; succeeded and failed are final. It trusts the status inside the
generation object, not the event name. It runs in a transaction with the generation row locked, and
money is settled only on the move into succeeded, so a duplicate or concurrent event cannot charge twice.

**Webhooks**: verify the HMAC over the raw body in constant time, reject timestamps older than 5 minutes,
then store the event (unique `event_id`, `INSERT ... ON CONFLICT DO NOTHING`) and apply it in **one
transaction**. A duplicate answers 200 and does nothing. If applying fails, the event is not marked as
seen, we answer 500 and Pixelforge retries. We create our own row **before** calling Pixelforge and send
our uuid in `metadata`, so a webhook that arrives before the create response still finds its generation.

**Submitting** happens in a queued job with our uuid as the **Idempotency-Key**, so a retry after a lost
response gets the same generation back instead of a second (billed) one. Rate limits and overloads are
retried after `Retry-After` plus exponential backoff and jitter, at most 6 attempts. Waiting for one of the
3 concurrency slots is normal, so it is limited by time (15 minutes) instead. Content policy, validation and
the daily limit are not retried. The user sees "Waiting for a free slot, next try in 5 seconds", never a
raw error, and every failure message says they were not charged.

**Polling fallback**: every minute, generations with no news for 90 seconds are fetched with
`GET /v1/generations/{id}` and go through the same state machine, at most 30 per run to stay inside the
60 requests per minute limit.

**Reconciliation**: Pixelforge bills on the UTC day a generation **completed**, so the report groups by
Pixelforge's `completed_at`, and compares each day with `GET /v1/usage` for this environment's key.

**Live status** on the History page uses Inertia polling (reload just the list every 3 seconds, only while
something is in progress). Simpler and sturdier than websockets at this size.

## Trade-offs

- **Images live on the server disk.** A queued job copies each PNG from Pixelforge (whose links expire after 24
  hours), only from the Pixelforge host and only if it is a real PNG. On a bigger setup they would go to object
  storage (S3 or R2) behind signed URLs.
- **Price changes between estimate and creation.** If Pixelforge raised rates in that window, the actual
  charge could exceed the hold. We still charge the exact actual cost (the balance can go slightly
  negative) rather than charge less than it cost us.
- **One Pixelforge account behind all users.** The 3-slot concurrency and 60 requests per minute limits
  are shared, so under load users wait in our queue. We show that wait instead of hiding it.
- **Polling the page instead of websockets.** A few extra requests per active user, no extra servers.

## What I would do next

1. Move stored images to object storage (S3 or R2) with signed URLs and a CDN.
2. A local concurrency limiter (Redis semaphore of 3) so we stop calling Pixelforge when every slot is
   busy, instead of learning it from a 429.
3. Run `pixelforge:reconcile` daily and alert on any mismatch.
4. Real payments (Stripe) on top of the same ledger, plus a per-user history of credit movements.
5. Websockets (Laravel Reverb) for instant status updates, and a "cancel" for queued generations.
6. Rate limit per user on generation creation tied to their plan.
7. Off-server backups (an R2 bucket with a lifecycle rule) and a weekly automatic test restore with an alert.
8. Run the queue worker and scheduler as hardened systemd units (same limits as the web process) and make
   releases read-only to the runtime user.
9. A strict script Content-Security-Policy with nonces.
