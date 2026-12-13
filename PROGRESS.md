# Progress

Last updated: 2026-12-13

## Live

- https://promptedit.sonuyadav.in, own VPS, isolated (see DEPLOY.md). Let's Encrypt certificate via Caddy.
- Pixelforge production key and webhook set; test event delivered and verified.
- Production chaos test passed ([succeed], [duplicate], [fail], [blocked], [slow]) plus a high quality
  1536x1024 image with a reference URL. `pixelforge:reconcile` matches `GET /v1/usage` to the nanodollar
  (4 billed images, 0.372165000 USD on 2026-12-13).
- Local chaos test against the real API also passed and reconciled (local key).

## Done

- Required part: auth, generate with estimate, exact pricing with 25% markup, history with live status,
  webhooks (signature, dedupe, out of order), failed = free, polling fallback.
- Stretch: admin report with reconciliation, balances with holds and fake credit packs.
- Claude Code setup: CLAUDE.md, hooks, skills, subagents, MCP, CI, Claude PR review (off until a key is added).
- Deploy: release/rollback scripts, server configs in `deploy/server/`, GitHub Actions CD with automatic rollback.
- Hardening: password policy, rate limits, usage caps, security headers, trusted hosts, encrypted sessions,
  dependency audits, nightly backups (format-checked), uptime workflow.
- 135 tests, PHPStan level 7 clean.

## Next

1. Merge PRs #1 to #7 in order ("Create a merge commit"); the merge to main deploys automatically.
2. Hand-in form: repo URL, app URL, Pixelforge account email.
3. After the assessment: run `deploy/server/teardown.sh`, delete the DNS record, revoke the Pixelforge keys.
