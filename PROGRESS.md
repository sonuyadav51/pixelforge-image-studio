# Progress

Last updated: 2026-12-13

## Done

- Laravel 13 + Vue + Inertia starter kit, Pest, Larastan, Laravel Boost.
- Claude Code setup: CLAUDE.md, hooks, settings, subagents, skills, MCP, CI and Claude PR review.
- Money core with unit tests (nanodollars, cost calculator, markup, estimator).
- Generations: data model, ledger (hold, release, charge), state machine, submit job with retries.
- Webhooks (signature, dedupe, out of order), polling fallback, refresh button.
- Generate page (live estimate), History page (live status), credits, admin report with reconciliation.
- Commands: pixelforge:poll, pixelforge:reconcile, pixelforge:chaos, pixelforge:replay, app:make-admin.
- README, HOW_IT_WORKS.md, docs/claude-code.md.
- 122 tests passing, PHPStan level 7 clean.

## Next

1. Push to GitHub (public repo `pixelforge-image-studio`), open PRs per milestone.
2. Sonu: Pixelforge account and two API keys (local, production); hosting account (Laravel Cloud).
3. Local end-to-end test with a tunnel and the local key (`pixelforge:chaos`).
4. Deploy: web, queue worker, scheduler, Postgres. Set production key, webhook URL, secret.
5. On production: a few generations including `[fail]` and `[duplicate]`, then `pixelforge:reconcile`
   must match `GET /v1/usage` for the production key.
6. Add the live URL to the README. Hand-in form: repo URL, app URL, Pixelforge account email.
