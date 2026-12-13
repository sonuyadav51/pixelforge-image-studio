# Claude Code setup

This repo is set up so Claude Code works safely on it and every change gets checked twice: by hooks on the
developer's machine while Claude edits, and by GitHub Actions on every pull request.

## CLAUDE.md

The project brief for Claude: what the app does, the **money rules** (nanodollars, rates from the
generation, round up, charge only in `ApplyGenerationUpdate`), where things live, commands and conventions.
It imports `AGENTS.md`, the Laravel Boost guidelines for the exact package versions installed.

## Hooks (`.claude/settings.json`, scripts in `.claude/hooks/`)

They run on the developer's machine during a Claude Code session.

| Hook | When | What it does |
|---|---|---|
| `text-guard.sh` | Before every Edit or Write | Blocks em and en dashes (house style) and any edit to `.env` files |
| `money-guard.sh` | Before every Edit or Write in money code | Blocks `(float)`, `round()`, `floor()`, `ceil()`, `floatval()`, `number_format()` in `app/Pricing`, `app/Billing`, `Nanodollars` and `ApplyGenerationUpdate`, and tells Claude to use integers and `BigDecimal` |
| `format.sh` | After every Edit or Write | Formats the changed file (Pint for PHP, the Vite+ formatter for Vue and TypeScript) |
| `stop-tests.sh` | When Claude is about to finish | Runs the test suite if PHP changed; on failure Claude is sent back to fix it |
| `session-start.sh` | When a session starts | Shows the branch, uncommitted changes and the top of `PROGRESS.md` |

A blocking hook exits with code 2 and its message goes back to Claude, so it corrects itself.

## Permissions (`.claude/settings.json`)

Allowed without asking: tests, Pint, PHPStan, npm checks, `pixelforge:*` commands, read-only git.
Denied: reading `.env`, `migrate:fresh`, `migrate --force`, `db:wipe`, force pushes.
Commit and PR attribution lines are turned off.

## Skills (`.claude/skills/`)

Project skills, also usable as slash commands:

| Skill | Use |
|---|---|
| `/chaos-test` | Runs `pixelforge:chaos`: every test keyword end to end, checks final states and that the balance moved by exactly the charges |
| `/reconcile` | Runs `pixelforge:reconcile` and explains any difference with `GET /v1/usage` (wrong key, wrong day, unfinished generations, money bug) |
| `/replay-webhook` | Re-sends a stored event with a fresh signature to prove duplicates and repeated states change nothing |
| `/change-pricing` | Checklist before touching money code: where to edit, which tests, review and reconcile afterwards |

The other folders in `.claude/skills/` come from Laravel Boost (Laravel, Inertia, Pest, Tailwind, Wayfinder
and Laravel Cloud guidance for the installed versions).

## Subagents (`.claude/agents/`)

| Agent | Job |
|---|---|
| `money-reviewer` | Read-only review of a diff for money bugs: floats, wrong rates, double charges, failed generations that cost money, statuses moving back, missing locks or tests |
| `webhook-chaos-tester` | Writes and runs Pest tests for duplicates, out-of-order, concurrent and early webhooks, bad signatures and lost webhooks |
| `ux-reviewer` | Opens the running app with Playwright, visits every page in every state, and reports anything unclear about cost, progress or errors |

## MCP servers (`.mcp.json`)

- **Laravel Boost**: documentation search for the installed versions, database schema, read-only queries, logs.
- **Playwright**: a browser for the `ux-reviewer` agent.

## GitHub (`.github/`)

- **`ci.yml`** on every push to main and every pull request: Pint, PHPStan level 7, all Pest tests,
  frontend format, lint and type check, build, and a check that no file contains an em or en dash.
- **`claude-review.yml`**: Claude reviews every pull request against `CLAUDE.md` and the
  `money-reviewer` checklist and leaves inline comments. It also answers `@claude` in PR or issue comments,
  only from the owner or collaborators, so strangers cannot spend the API budget on a public repo.
  Needs the repository secret `ANTHROPIC_API_KEY` (or `CLAUDE_CODE_OAUTH_TOKEN`).
- **`pull_request_template.md`**: asks for money impact, robustness cases, tests and screenshots.

## How the work was done

Each milestone was its own branch and pull request, so the history shows CI on every step. Claude Code wrote
most of the code from a plan agreed up front; the decisions in the README (units, rounding, holds, state
machine, retry policy) were made before coding. How everything was tested (automated, end to end with
Playwright, and by hand) and reviewed is in [testing-and-review.md](testing-and-review.md).
