---
name: replay-webhook
description: Re-send a stored Pixelforge webhook event to the app with a fresh signature, to prove duplicates and out-of-order events are handled. Use when debugging webhook handling or demonstrating idempotency.
---

# Replay a webhook

Every received event is stored in `webhook_events` (unique `event_id`, full payload).

## Find an event

```bash
php artisan tinker --execute 'App\Models\WebhookEvent::latest()->take(5)->get(["event_id","type","generation_id"])->each(fn ($e) => dump($e->toArray()));'
```

## Replay

```bash
# Same event id: must answer {"status":"duplicate"} and change nothing.
php artisan pixelforge:replay evt_123

# New event id, same generation state: applied, but statuses never move back and
# a succeeded generation is never charged twice.
php artisan pixelforge:replay evt_123 --new-id
```

Add `--url=https://<host>/webhooks/pixelforge` to target another environment (it must use the
same signing secret as this one).

## Verify

- The generation's `status`, `charged` and its `credit_ledger` rows did not change.
- Exactly one `charge` row exists for the generation.

The Pixelforge dashboard can also resend any event; the result should be the same.
