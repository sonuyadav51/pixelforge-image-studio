# How it works

A walk through the code in the order things happen. Each section names the file to open.

## 1. The life of one image

```
User clicks "Generate"
  GenerationController@store        validates (GenerationRequest), calls CreateGeneration
  CreateGeneration                  prices it, saves status "pending", holds the max, queues the job
  SubmitGeneration (queued job)     POST /v1/generations with Idempotency-Key = our uuid
     202 accepted                   ApplyGenerationUpdate -> "queued", stores pixelforge_id and rates
     429 / 503 / network error      wait (Retry-After + backoff + jitter), try again, same key
     400 / 422 / daily limit        ApplyGenerationUpdate::failBeforeAcceptance -> "failed", hold released
Pixelforge sends webhooks
  VerifyPixelforgeSignature         HMAC check, 5 minute replay window
  PixelforgeWebhookController       store event once (unique id), then ApplyGenerationUpdate
     generation.processing          -> "processing"
     generation.succeeded           -> "succeeded", exact cost computed, hold released, charge taken
     generation.failed              -> "failed", hold released, nothing charged
No webhook for 90 seconds?
  pixelforge:poll (every minute)    GET /v1/generations/{id} -> ApplyGenerationUpdate
History page                        reloads its list every 3 s while anything is in progress
```

## 2. Money (`app/Support`, `app/Pricing`)

- **`Nanodollars`**: all money is an `int` of nanodollars (1 USD = 1,000,000,000). `fromDollars("0.046125000")`
  gives `46125000`; `toDollars()` goes back to the 9-decimal string; `format()` is for display only.
  Why nanodollars: Pixelforge uses exactly 9 decimals, so we can match it to the last digit with integers.
- **`Rates`** and **`TokenUsage`**: small value objects for the `rates` and `usage` fields of a generation.
  Rates stay strings (`"12.50"`) so nothing is converted to a float.
- **`CostCalculator::providerCost()`**: tokens x rate for the 4 token types with `BigDecimal`, then x 1000
  (rates are per 1M tokens: dollars = sum / 1e6, nanodollars = dollars x 1e9). `RoundingMode::Unnecessary`
  throws if the result is not a whole nanodollar, so we can never round silently.
- **`Markup::userCharge()`**: `intdiv(cost x 125 + 99, 100)`, which is "x 1.25, rounded up". Rounding up means
  we never charge less than cost plus 25%.
- **`Estimator`**: min and max before sending. Text tokens `ceil(chars / 4)` minus or plus 15%, reference
  images 765 each, output exact from the table, reasoning min or max for the quality.
- **`PricingTable`**: the parsed `GET /v1/pricing` response. Fetched by `PixelforgeClient::pricing()`, cached 10 minutes.

Worked check (in `tests/Unit/Pricing/CostCalculatorTest.php`): 115 text, 1,530 image, 6,450 output, 8,000
reasoning tokens at 5 / 10 / 40 / 12.50 per 1M = 575 + 15,300 + 258,000 + 100,000 = 373,875 micro-dollars =
`373,875,000` nanodollars = `$0.373875000`, the docs' example.

## 3. Data (`database/migrations`, `app/Models`)

- **`generations`**: one row per request. `uuid` is ours (Idempotency-Key and `metadata.generation_uuid`).
  `pixelforge_id` is unique and filled when accepted. Estimates, token counts, `provider_cost`, `charged`,
  error, retry info, image link and Pixelforge's timestamps.
- **`webhook_events`**: every event we accepted, with a **unique `event_id`**. Duplicate deliveries stop here.
- **`credit_ledger`**: append-only money movements per user (`welcome`, `purchase`, `hold`, `release`,
  `charge`). Balance = sum of `amount`. **Unique (`generation_id`, `type`)**: one hold, one release, one
  charge per generation at most, enforced by the database.
- **`GenerationStatus` enum**: `rank()` and `canMoveTo()`. Statuses only move to a higher rank; rank 3
  (succeeded, failed) is final.

## 4. The state machine (`app/Actions/ApplyGenerationUpdate.php`)

The most important file. Everything that changes a generation calls `handle($generation, $pixelforgeObject)`:

1. Opens a transaction and re-reads the row with `lockForUpdate()`. A second request for the same generation
   waits here until the first commits, then sees the new status.
2. Fills in `pixelforge_id`, `rates` and timestamps if still empty (order of events does not matter).
3. If the object's status is **higher** than ours: move to it. Moving to `succeeded` computes the exact cost
   from the object's `usage` and `rates`, saves it, and asks the `Ledger` to settle (release hold, charge).
   Moving to `failed` saves the error and releases the hold.
4. If it is the same or lower: ignore it. (Exception: a newer `succeeded` object may carry a fresh image link,
   which we take without touching money.)

So: duplicate event = same status = ignored. Late `processing` after `succeeded` = lower = ignored. Two
`succeeded` events at the same moment = the lock makes them run one after the other, and the second sees
"already succeeded". And if all of that failed, the ledger's unique index would still reject the second charge.

`failBeforeAcceptance()` is the same idea for generations Pixelforge never accepted.

## 5. Submitting (`app/Jobs/SubmitGeneration.php`, `app/Pixelforge`)

- `PixelforgeClient` makes the HTTP calls and turns every error into a `PixelforgeError` with the API's
  `code`, HTTP status and `Retry-After`. It never retries by itself.
- The job skips anything no longer `pending` (a webhook may have arrived first).
- Retryable codes: `rate_limit_exceeded`, `concurrency_limit_exceeded`, `overloaded`, server errors, network
  errors. Delay = max(`Retry-After`, 2^attempt capped at 60) + 0 to 3 s of jitter, via `$this->release($delay)`.
- Limits: 6 attempts, except concurrency waits which may last 15 minutes (a slot frees up when any image finishes).
- Anything else fails the generation with a message that says what happened and that nothing was charged.
- Why it is safe to retry: the same `Idempotency-Key` returns the same generation, even if our first request
  actually reached Pixelforge and only the response was lost.

## 6. Webhooks (`app/Http/Middleware/VerifyPixelforgeSignature.php`, `app/Http/Controllers/Webhooks`)

- Route in `routes/webhooks.php`, outside the `web` group: no session, no CSRF.
- Signature: `hash_hmac('sha256', "{t}.{raw body}", secret)` compared with `hash_equals`; `t` older than 300 s
  is rejected. Raw body, because re-encoding JSON could change bytes.
- Controller: one transaction that does `insertOrIgnore` on `webhook_events` (0 rows = duplicate, answer
  `{"status":"duplicate"}`) and then `ApplyGenerationUpdate`. If applying throws, the insert rolls back too,
  we return 500, and Pixelforge retries later.
- `Generation::findForPixelforgeObject()` matches by `pixelforge_id`, or by `metadata.generation_uuid`.

## 7. Polling and refresh (`app/Console/Commands/PollStuckGenerations.php`, `app/Actions/RefreshGeneration.php`)

`routes/console.php` schedules `pixelforge:poll` every minute. It picks up to 30 generations that are queued
or processing and have not changed for 90 seconds, and refreshes them. The "Check now" button on a card calls
the same `RefreshGeneration`.

## 8. Pages (`resources/js/pages`)

- **`Generate.vue`**: one composer card (prompt, size and quality, reference images, live price, Generate
  button) and the latest images below. The price comes from `composables/useEstimate.ts`: a debounced
  `POST /estimate`, and when the input is invalid it clears the price and returns the field errors, so a stale
  price is never shown. `CostDetails.vue` shows tokens and Pixelforge cost per token type (priced on the server)
  and cheaper qualities; `TestKeywords.vue` adds Pixelforge's test keywords. Limits (4,000 characters, 4
  reference images, tokens per image) come from the server in the `pricing.limits` prop.
- **`History.vue`**: totals (spent this month, images, failed, in progress), filter tabs (`?status=`) and a
  compact row per image with a thumbnail that opens the preview.
- Both pages poll with `usePoll(3000)` (only their own props plus `balance` and `reserved`) and stop when
  nothing is in progress.
- **`lib/generationStatus.ts`**: the one place that defines each status on screen (word, colour, icon) and the
  sentence a card shows. `StatusBadge`, `GenerationCard`, `GeneratingPlaceholder` and History all use it.

Amounts come from the server as `{display: "$0.0707", exact: "$0.070700000"}`; `Amount.vue` shows the first
and puts the second in a tooltip. The browser never does money maths.

## 9. Reports (`app/Billing/SpendReport.php`)

Succeeded generations grouped by the UTC date of `completed_at` (Pixelforge's billing day): charged,
provider cost, profit. `reconcile()` lines each day up against `GET /v1/usage` and marks it as matching only
if both the count and the nanodollar cost are equal. `pixelforge:reconcile` prints that and exits 1 on a mismatch.

## 10. Likely interview questions

- **Why not floats or decimals in PHP?** Floats drift (`0.1 + 0.2`). Integers are exact, fast, and the database
  sums them exactly. `BigDecimal` is only used at the edges to parse strings.
- **Why round up and not to the nearest?** Rounding to nearest would sometimes charge less than cost x 1.25.
  The difference is under one nanodollar, and it is written down.
- **What if two webhooks hit at the same time?** Same event id: the unique index lets one insert win; the
  other gets 0 rows. Different event ids: the row lock serializes them; the second sees the final status.
- **What if our server is down when Pixelforge sends webhooks?** Pixelforge retries up to 6 times over about
  27 minutes, and the poller catches anything still missing.
- **What if the submit request times out?** The job retries with the same Idempotency-Key and gets the same
  generation back. If a webhook arrives first, it is matched by the uuid in metadata.
- **Why hold the maximum?** So a user cannot start ten images with credit for one. The difference is returned
  as soon as the image finishes.

## 11. Extending it live: where to start

| Task | Start here |
|---|---|
| Change the markup to 30% | `PIXELFORGE_MARKUP_PERCENT=30` (read by `Markup`); update tests |
| Add a fifth token type | `Rates::KEYS`, `TokenUsage`, `CostCalculator`, `Estimator`, migration, `GenerationResource`, Generate breakdown |
| Refund a succeeded image | New `LedgerType::Refund` + method on `Ledger`; unique index keeps it once per generation |
| Store images permanently | Queued job dispatched from `ApplyGenerationUpdate::succeed` after commit, save to `Storage`, add `stored_path` |
| Cancel a queued generation | New status rank rules in `GenerationStatus`, release the hold in `ApplyGenerationUpdate` |
| Per-user daily limit | Check in `CreateGeneration::handle` before the hold |
| Email when an image is ready | Event or notification from `ApplyGenerationUpdate` after the transaction commits |

## 12. Logging (`app/Support/PixelforgeLog.php`, `app/Http/Middleware/AssignRequestId.php`)

Everything that touches Pixelforge or money writes one JSON line to `storage/logs/pixelforge-*.log`:
`pixelforge.api` (every call with status and duration), `generation.retry_scheduled`, `generation.accepted`,
`generation.submit_failed`, `webhook.received` (result applied or duplicate), `webhook.rejected_signature`,
`generation.status`, `generation.charged` (tokens, provider cost, charge, hold) and `generation.failed_free`.
`AssignRequestId` puts a request id into Laravel Context, so it appears on every line, travels into the queued
submit job, and is returned to the browser as `X-Request-Id`. To follow one image: search its uuid.

## 13. Images (`app/Jobs/StoreGenerationImage.php`, `GenerationImageController`)

Pixelforge's image links expire 24 hours after completion. When a generation succeeds, `ApplyGenerationUpdate`
queues `StoreGenerationImage` after the transaction commits. The job downloads the PNG (only from the Pixelforge
host, only real PNGs up to 20 MB, retried with backoff, skipped if already stored) to
`storage/app/private/generations/{uuid}.png`. `GET /generations/{id}/image` serves it to the owner only (or
redirects to Pixelforge while its link works), `?download=1` saves it as a file. `pixelforge:store-images`
runs hourly as a safety net. Deleting an account deletes its files.

On screen: cards show `GeneratingPlaceholder` while waiting (real stages, elapsed time, no fake percentage),
reveal the image from blurred to sharp when it loads, and open `ImagePreview` (in-app viewer) on click.

## 14. Uploaded reference images (`app/Actions/StoreReferenceImage.php`, Cloudflare R2)

Most people do not have an image URL, so a reference image can be a pasted link or an upload. Uploads go
through our server to a dedicated **Cloudflare R2 bucket** (`pixelforge-studio-uploads`) and are served from
our own domain (`promptedit-uploads.sonuyadav.in`), which is the URL we send to Pixelforge.

Layers of protection:
1. `ReferenceImageRequest`: a real file, at most 5 MB, extension **and** detected content type PNG, JPEG or WebP
   (SVG, HTML, PDF and everything else refused). The browser checks type and size first for a fast answer.
2. `StoreReferenceImage` reads the image header itself (`getimagesize`) and refuses anything outside 64 to 4,096
   pixels per side **before decoding** (no decompression bombs).
3. It decodes and **re-encodes** the pixels with GD: EXIF and other metadata (GPS, camera, comments) are dropped,
   and anything hidden in the file (for example PHP code appended to a PNG) does not survive.
4. Random file names (`reference-images/YYYY/MM/{uuid}.png`), fixed content type, `Content-Disposition: inline`,
   long cache headers. The R2 key can only write to this bucket and only from the server's IPv4 and IPv6 addresses.
5. Each upload is recorded against its owner (`reference_uploads`). Using another user's uploaded URL in a
   generation is refused. 10 uploads a minute and 30 a day per user.
6. Uploads never used in a generation are deleted after a day (`pixelforge:prune-uploads`); deleting an account
   deletes its uploads. In the form, an uploaded image shows as a read-only link with a thumbnail.

Locally the files go to the `public` disk (`REFERENCE_UPLOADS_DISK=public`); production uses `r2`.
