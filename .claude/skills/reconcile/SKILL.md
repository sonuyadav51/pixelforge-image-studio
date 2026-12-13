---
name: reconcile
description: Compare the provider costs this app recorded with Pixelforge's GET /v1/usage, day by day, and explain any difference. Use after a deploy, after test generations, or when asked whether our numbers match Pixelforge.
---

# Reconcile with Pixelforge

`GET /v1/usage` is the source of truth for what Pixelforge billed **the API key the app uses**.
Our `generations.provider_cost` must add up to the same number, to the nanodollar, for each UTC day.

## Run

```bash
php artisan pixelforge:reconcile --days=30
```

Or open **Admin report** in the app: the "Check against Pixelforge" table shows the same thing.

## If a day differs, check in this order

1. **Wrong key.** Each environment has its own key and its own usage. Local generations never
   show up in production's usage. Check `PIXELFORGE_API_KEY` is the key for this environment.
2. **Wrong day.** Pixelforge bills on the UTC day a generation **completed**. We group by
   `completed_at` from Pixelforge's object. Look for generations completed near midnight UTC.
3. **Not final yet.** A generation still `queued` or `processing` here but succeeded at Pixelforge
   (webhook lost and poller not run). Run `php artisan pixelforge:poll --after=0`.
4. **Created outside the app.** Generations made with the same key by curl or another app count
   in usage but not in our table.
5. **A money bug.** Compare one generation: `GET /v1/generations/{id}`, compute usage x rates by
   hand, compare with our `provider_cost`. Then ask the `money-reviewer` agent.

Report: the table, which days differ, and the cause you found.
