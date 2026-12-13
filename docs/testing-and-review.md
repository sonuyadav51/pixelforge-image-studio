# How this was tested and reviewed

Four layers, from fastest to most human. Every change went through all of them before it reached the live app.

## 1. Automated tests and checks (every pull request and every deploy)

- **158 Pest tests**: money maths to the nanodollar (including the Pixelforge docs' worked examples), webhooks
  (bad and old signatures, duplicates, out of order, early events), submit retries (429, 503, dropped
  connections, retry cap), polling, reconciliation, balances and holds, image copies, security (password
  policy, rate limits, caps, headers, terms), passkey configuration and logging.
- Tests can never reach the internet: any HTTP call without a fake fails the test.
- **Static checks**: PHPStan level 7, Pint, ESLint and Prettier (Vite+), `vue-tsc`, a dash check,
  `composer audit` and `npm audit`.
- **CI** runs all of it on every pull request; the deploy workflow runs it again and ships only if it passes.

## 2. End-to-end checks with Claude Code and Playwright

Claude Code drove a real browser (Playwright MCP) against the local app and then the live site:

- Sign up, log in, generate, watch History update live, failed images showing "not charged", credits.
- **Passkeys** with a virtual WebAuthn authenticator on the live domain: register a passkey, log out, sign in
  with it, confirm a sensitive action with it.
- **Every Pixelforge test keyword against the real API** (`pixelforge:chaos`): `[succeed]`, `[duplicate]`,
  `[fail]`, `[blocked]`, `[slow]`, locally (through a tunnel) and in production. Duplicate webhooks were
  answered `{"status":"duplicate"}` and charged once, failures cost nothing, and the balance moved by exactly
  the sum of the charges.
- **Reconciliation** with `GET /v1/usage` for each environment's own key: equal to the nanodollar.
- Server checks after each deploy: wrong Host header refused, security headers present, health endpoint,
  TLS certificate, other sites on the server unaffected.

## 3. Manual testing by me (Sonu)

I used the live app myself, on desktop, as a new user would, and turned what I found into changes:

| What I found | What changed |
|---|---|
| My browser's suggested strong password was refused (no symbol) | Symbols became optional (12+ characters, mixed case, a number, breach check), following NIST 800-63B |
| Some buttons did not show a pointer cursor | Pointer on every clickable control, not-allowed on disabled ones |
| The logo looked plain | New gradient mark for the sidebar, auth pages and favicon |
| Sign up felt incomplete without terms | Terms of Service and Privacy Policy pop-up, required and recorded |
| Password reset could not send email | Email through Amazon SES; I confirmed the test and reset emails arrived |
| Clicking an image left the app | In-app preview with download, and images copied to our storage so they never expire |
| Waiting for an image felt static | Generation animation with honest progress steps and a blur-to-sharp reveal |
| Passkeys had to work without issues | Verified end to end on the live domain; the passkey prompt now shows the app name |
| An image did not match my prompt | Explained: Pixelforge is simulated and returns captioned placeholders by design |

## 4. Code review by me (Sonu)

I reviewed the code and the pull requests: the plan first (data model, money units, rounding, state machine,
retry policy), then the diffs, with most attention on the money path (`app/Pricing`, `app/Billing`,
`ApplyGenerationUpdate`), the webhook handling, the deploy scripts and the server setup. `HOW_IT_WORKS.md`
is the walkthrough I used to check that I can explain and extend every part.

GitHub does not let an author approve their own pull request, so my review shows here and in PR comments
rather than as "Approved". The repo is also set up for a second reviewer: `claude-review.yml` adds an
automated review on every pull request once an API key is added, and the `money-reviewer` agent gives a
focused review of any money change.

## How the work was split

Claude Code wrote most of the code from a plan we agreed first. I made the product and engineering decisions,
tested the app, asked for the changes above, and reviewed the result. Decisions and trade-offs are in the
README; how each part works is in `HOW_IT_WORKS.md`; deployment and operations are in `DEPLOY.md`.
