# Progress

Last updated: 2026-12-13

## Live

- https://promptedit.sonuyadav.in on my own VPS, isolated (see DEPLOY.md), continuous deployment from `main`
  (CI, build job, deploy job, health check, automatic rollback).
- Production checks: every Pixelforge test keyword, a high quality image with a reference URL, and a reference
  image uploaded to Cloudflare R2. `pixelforge:reconcile` matches `GET /v1/usage` to the nanodollar
  (6 billed images, 0.456437500 USD on 2026-12-13).
- Email through Amazon SES (verification, password reset), passkeys verified on the live domain.

## Done

- Required part and both stretch goals (admin report with reconciliation, balances with holds).
- Independent review by three reviewers (money and robustness, security and operations, product and code
  quality); every must-fix and should-fix item shipped in PRs #12 to #14.
- Reference image uploads to R2 with layered file security (PR #15).
- 193 tests, PHPStan level 7, audits, all green.

## After the assessment

Run `deploy/server/teardown.sh`, remove the DNS record and the R2 bucket, domain and token, revoke both
Pixelforge keys and the SES use.
