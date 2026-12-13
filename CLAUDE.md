# Pixelforge Studio

A Laravel 13 + Vue 3 + Inertia app. Signed-in users generate images through Pixelforge,
an asynchronous, token-priced image API (docs: https://pixelforge.promptedit.dev/docs).
We charge users Pixelforge's exact cost plus 25%. Correct money comes first, then
robustness, then UX, then polish.

## Money rules (never break these)

- All money is an integer number of **nanodollars** (1 USD = 1,000,000,000) in `bigint` columns.
  No floats anywhere in money code. Parse Pixelforge decimal strings with `App\Support\Nanodollars`.
- Provider cost = sum of `usage` tokens x the `rates` **stored on that generation** (fixed when
  Pixelforge created it). Never use today's `/v1/pricing` rates for a finished generation.
- User charge = provider cost x 125 / 100, **rounded up** to the next whole nanodollar (`App\Pricing\Markup`).
- Only a succeeded generation costs anything. Failed or rejected = free.
- Every status change goes through `App\Actions\ApplyGenerationUpdate` (webhooks, polling and
  manual refresh all use it). Statuses only move forward. Money is settled only on the move
  into `succeeded`, inside a transaction with a row lock.
- Each webhook event id is stored once (unique index). A duplicate event is acknowledged and ignored.
- Every create request sends the generation's `uuid` as `Idempotency-Key`, so a retry never
  creates a second generation.

## Where things live

- `app/Support/Nanodollars.php`: parse and format money.
- `app/Pricing/`: `CostCalculator` (usage x rates), `Estimator` (min/max before submit), `Markup`, `PricingTable`.
- `app/Pixelforge/`: HTTP client and typed exceptions for each API error.
- `app/Actions/ApplyGenerationUpdate.php`: the state machine and settlement.
- `app/Jobs/SubmitGeneration.php`: submit with retries (rate limits, overloads).
- `app/Http/Middleware/VerifyPixelforgeSignature.php` + `PixelforgeWebhookController`.
- `app/Console/Commands/`: `pixelforge:poll` (fallback when webhooks are lost), `pixelforge:reconcile`.
- `resources/js/pages/`: Vue pages (Generate, History, Admin report).

## Commands

- `composer run dev`: app, queue worker, Vite.
- `php artisan test --compact`: all tests. Filter with `--filter=Webhook`.
- `vendor/bin/pint --dirty`: format PHP. `npm run check:fix`: format and lint the frontend.
- `vendor/bin/phpstan`: static analysis (level 7).

## Conventions

- Small classes with one job. Pure pricing classes never touch the database.
- Every money or webhook change comes with a Pest test. Fake HTTP with `Http::fake()`.
- No native `<select>` in the UI; use choice cards or the app's own dropdown.
- Loading states use skeletons shaped like the page; spinners only on buttons.
- Errors shown to users say what happened, whether they were charged, and what to do next.
- No em or en dashes in any text people read (UI, docs, commits). A hook enforces it.
- Commit messages are plain, without AI attribution.

## Claude Code setup in this repo

Hooks, skills and agents are described in `docs/claude-code.md`.

@AGENTS.md
