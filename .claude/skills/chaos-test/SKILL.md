---
name: chaos-test
description: Run Pixelforge's test keywords ([succeed], [duplicate], [fail], [blocked], [slow]) end to end against this app and check every final state and cost. Use after changing submit, webhook or money code, after a deploy, or when asked to "chaos test" or "test the failure cases".
---

# Chaos test

Proves the app handles Pixelforge misbehaving: duplicate webhooks, failures after acceptance,
rejected prompts and slow generations, and that the money still adds up.

## Before you start

1. The queue worker must run (`composer run dev` locally, or the worker on the server).
2. Webhooks must reach the app: locally a tunnel URL set on the **local** API key in the Pixelforge
   dashboard. Without webhooks the poller (`pixelforge:poll`, every minute) still finishes them,
   just slower.
3. Pick a user with enough credit (5 low-quality images cost well under $0.10).

## Run

```bash
php artisan pixelforge:chaos asksonuaa+demo@gmail.com --wait=180
```

On the server, run the same command through the host's command runner.

## Check

- Every row has a final status matching "Expected".
- `[fail]` and `[blocked]` show `0.000000000` charged.
- `[duplicate]`: open the Pixelforge dashboard, confirm each event was delivered twice, and that
  our endpoint answered `{"status":"duplicate"}` to the second delivery.
- "Sum of charges" equals "Balance went down" (the command fails if not).
- Then run the `reconcile` skill: Pixelforge's `/v1/usage` must match our provider costs.

Report the table, anything unexpected, and the reconcile result.
